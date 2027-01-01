<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\AppInfo\Application;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Util\PathUtil;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\Security\IHasher;
use OCP\Security\ISecureRandom;

/**
 * Private read-only links to the published pages of a wiki or one of its
 * folders, each with an optional password and expiry date. Like the public
 * site, a link only ever shows published revisions, never the working copy
 * or the files themselves, whether or not the wiki's public site is on.
 *
 * Links are kept in app config (no schema change): one JSON list per wiki,
 * and one key per token that points back to its wiki.
 *
 * @psalm-type ShareLink = array{token: string, folder: string, label: string, passwordHash: ?string, expiresAt: ?int, createdBy: string, createdAt: int}
 */
class ShareLinkService {
	private const TOKEN_LENGTH = 24;

	public function __construct(
		private IAppConfig $appConfig,
		private ISecureRandom $random,
		private IHasher $hasher,
		private ITimeFactory $time,
		private WikiService $wikis,
	) {
	}

	/**
	 * The wiki's links, without password hashes.
	 *
	 * @return list<array{token: string, folder: string, label: string, hasPassword: bool, expiresAt: ?int, expired: bool, createdBy: string, createdAt: int}>
	 */
	public function list(Wiki $wiki): array {
		$now = $this->time->getTime();
		return array_map(fn (array $link) => [
			'token' => $link['token'],
			'folder' => $link['folder'],
			'label' => $link['label'],
			'hasPassword' => $link['passwordHash'] !== null,
			'expiresAt' => $link['expiresAt'],
			'expired' => $link['expiresAt'] !== null && $link['expiresAt'] <= $now,
			'createdBy' => $link['createdBy'],
			'createdAt' => $link['createdAt'],
		], $this->load((int)$wiki->getId()));
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public function create(Wiki $wiki, string $folder, string $label, ?string $password, ?int $expiresAt, string $userId): string {
		$folder = trim(PathUtil::normalize($folder), '/');
		if ($folder !== '' && PathUtil::isIgnored($folder)) {
			throw new \InvalidArgumentException('That folder is hidden from the wiki');
		}
		if ($expiresAt !== null && $expiresAt <= $this->time->getTime()) {
			throw new \InvalidArgumentException('The expiry date has to be in the future');
		}
		$token = $this->random->generate(self::TOKEN_LENGTH, ISecureRandom::CHAR_ALPHANUMERIC);
		$links = $this->load((int)$wiki->getId());
		$links[] = [
			'token' => $token,
			'folder' => $folder,
			'label' => mb_substr(trim($label), 0, 100),
			'passwordHash' => $password === null || $password === '' ? null : $this->hasher->hash($password),
			'expiresAt' => $expiresAt,
			'createdBy' => $userId,
			'createdAt' => $this->time->getTime(),
		];
		$this->save((int)$wiki->getId(), $links);
		$this->appConfig->setValueInt(Application::APP_ID, self::tokenKey($token), (int)$wiki->getId(), true);
		return $token;
	}

	public function delete(Wiki $wiki, string $token): void {
		$links = array_values(array_filter($this->load((int)$wiki->getId()), fn (array $link) => $link['token'] !== $token));
		$this->save((int)$wiki->getId(), $links);
		$this->appConfig->deleteKey(Application::APP_ID, self::tokenKey($token));
	}

	/** Removes every link of a deleted wiki. */
	public function forget(int $wikiId): void {
		foreach ($this->load($wikiId) as $link) {
			$this->appConfig->deleteKey(Application::APP_ID, self::tokenKey($link['token']));
		}
		$this->appConfig->deleteKey(Application::APP_ID, self::listKey($wikiId));
	}

	/**
	 * A link that works right now, with its wiki.
	 *
	 * @return array{wiki: Wiki, link: ShareLink}
	 * @throws NotFoundException for unknown, revoked and expired links alike
	 */
	public function find(string $token): array {
		if (preg_match('/^[A-Za-z0-9]{' . self::TOKEN_LENGTH . '}$/', $token) !== 1) {
			throw new NotFoundException('Link not found');
		}
		$wikiId = $this->appConfig->getValueInt(Application::APP_ID, self::tokenKey($token), 0, true);
		if ($wikiId === 0) {
			throw new NotFoundException('Link not found');
		}
		foreach ($this->load($wikiId) as $link) {
			if (hash_equals($link['token'], $token)) {
				if ($link['expiresAt'] !== null && $link['expiresAt'] <= $this->time->getTime()) {
					throw new NotFoundException('Link not found');
				}
				return ['wiki' => $this->wikis->get($wikiId), 'link' => $link];
			}
		}
		throw new NotFoundException('Link not found');
	}

	/**
	 * @param ShareLink $link
	 */
	public function checkPassword(array $link, string $password): bool {
		return $link['passwordHash'] === null || $this->hasher->verify($password, $link['passwordHash']);
	}

	/**
	 * Whether a page path is inside the link's folder.
	 */
	public static function covers(string $folder, string $path): bool {
		return $folder === '' || str_starts_with($path, $folder . '/');
	}

	/**
	 * @return list<ShareLink>
	 */
	private function load(int $wikiId): array {
		$raw = $this->appConfig->getValueString(Application::APP_ID, self::listKey($wikiId), '[]', true);
		$decoded = json_decode($raw, true);
		if (!is_array($decoded)) {
			return [];
		}
		$links = [];
		foreach ($decoded as $link) {
			if (is_array($link) && isset($link['token']) && is_string($link['token'])) {
				$links[] = [
					'token' => $link['token'],
					'folder' => (string)($link['folder'] ?? ''),
					'label' => (string)($link['label'] ?? ''),
					'passwordHash' => isset($link['passwordHash']) && is_string($link['passwordHash']) ? $link['passwordHash'] : null,
					'expiresAt' => isset($link['expiresAt']) ? (int)$link['expiresAt'] : null,
					'createdBy' => (string)($link['createdBy'] ?? ''),
					'createdAt' => (int)($link['createdAt'] ?? 0),
				];
			}
		}
		return $links;
	}

	/**
	 * @param list<ShareLink> $links
	 */
	private function save(int $wikiId, array $links): void {
		if ($links === []) {
			$this->appConfig->deleteKey(Application::APP_ID, self::listKey($wikiId));
			return;
		}
		$this->appConfig->setValueString(Application::APP_ID, self::listKey($wikiId), json_encode($links) ?: '[]', true);
	}

	private static function listKey(int $wikiId): string {
		return 'share_links_' . $wikiId;
	}

	private static function tokenKey(string $token): string {
		return 'share_link_' . $token;
	}
}
