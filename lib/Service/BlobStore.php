<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;

/**
 * Content-addressed storage for revision contents and published attachments,
 * kept in the app's own data folder outside the vault. Each blob is stored
 * once under its SHA-256 and compressed with gzip.
 */
class BlobStore {
	private const ROOT = 'blobs';

	public function __construct(
		private IAppData $appData,
	) {
	}

	public static function hash(string $content): string {
		return hash('sha256', $content);
	}

	/**
	 * Stores the content if it isn't stored yet and returns its hash.
	 */
	public function put(string $content): string {
		$hash = self::hash($content);
		$folder = $this->folder($hash, true);
		if (!$folder->fileExists($hash)) {
			$compressed = gzencode($content, 6);
			$folder->newFile($hash, $compressed === false ? $content : $compressed);
		}
		return $hash;
	}

	/**
	 * @throws NotFoundException
	 */
	public function get(string $hash): string {
		if (!preg_match('/^[0-9a-f]{64}$/', $hash)) {
			throw new NotFoundException('Invalid blob hash');
		}
		$data = $this->folder($hash, false)->getFile($hash)->getContent();
		$decoded = @gzdecode($data);
		return $decoded === false ? $data : $decoded;
	}

	/**
	 * Removes stored content. Only for content nothing refers to any more.
	 */
	public function delete(string $hash): void {
		if (!preg_match('/^[0-9a-f]{64}$/', $hash)) {
			return;
		}
		try {
			$folder = $this->folder($hash, false);
			if ($folder->fileExists($hash)) {
				$folder->getFile($hash)->delete();
			}
		} catch (NotFoundException) {
			// Already gone.
		}
	}

	public function has(string $hash): bool {
		if (!preg_match('/^[0-9a-f]{64}$/', $hash)) {
			return false;
		}
		try {
			return $this->folder($hash, false)->fileExists($hash);
		} catch (NotFoundException) {
			return false;
		}
	}

	/**
	 * @throws NotFoundException
	 */
	private function folder(string $hash, bool $create): ISimpleFolder {
		$name = substr($hash, 0, 2);
		try {
			$root = $this->appData->getFolder(self::ROOT);
		} catch (NotFoundException $e) {
			if (!$create) {
				throw $e;
			}
			$root = $this->appData->newFolder(self::ROOT);
		}
		try {
			return $root->getFolder($name);
		} catch (NotFoundException $e) {
			if (!$create) {
				throw $e;
			}
			return $root->newFolder($name);
		}
	}
}
