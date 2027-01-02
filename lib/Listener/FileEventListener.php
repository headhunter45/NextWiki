<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Listener;

use OCA\NextWiki\Service\AutoPublisher;
use OCA\NextWiki\Service\IndexService;
use OCA\NextWiki\Service\WikiService;
use OCA\NextWiki\Service\WriteContext;
use OCA\NextWiki\Util\PathUtil;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Events\Node\NodeDeletedEvent;
use OCP\Files\Events\Node\NodeRenamedEvent;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Catches every change to files inside a registered wiki, whatever made it:
 * the wiki editor, the Files app, WebDAV, the desktop client or a sync
 * plugin in Obsidian. Failures are logged and never break the file operation.
 *
 * @template-implements IEventListener<Event>
 */
class FileEventListener implements IEventListener {
	public function __construct(
		private WikiService $wikis,
		private IndexService $index,
		private AutoPublisher $autoPublisher,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		try {
			if ($event instanceof NodeRenamedEvent) {
				$this->renamed($event->getSource(), $event->getTarget());
			} elseif ($event instanceof NodeDeletedEvent) {
				$this->deleted($event->getNode());
			} elseif ($event instanceof NodeCreatedEvent || $event instanceof NodeWrittenEvent) {
				$this->written($event->getNode());
			}
		} catch (\Throwable $e) {
			$this->logger->error('NextWiki failed to handle a file event: ' . $e->getMessage(), ['exception' => $e]);
		}
	}

	private function written(Node $node): void {
		if (!$node instanceof File) {
			return;
		}
		foreach ($this->wikis->wikisForNode($node) as $match) {
			$relative = $match['relative'];
			if ($relative === '' || PathUtil::isIgnored($relative)) {
				continue;
			}
			$wiki = $this->wikis->get($match['wiki']);
			if (PathUtil::isMarkdown($relative)) {
				$page = $this->index->upsert($wiki, $node, $relative, $this->userSession->getUser()?->getUID(), WriteContext::source(), WriteContext::message());
				$this->autoPublisher->changed($wiki, $page, $this->userSession->getUser()?->getUID());
			} else {
				$this->index->invalidateFiles($wiki);
			}
		}
	}

	private function deleted(Node $node): void {
		foreach ($this->wikis->wikisForNode($node) as $match) {
			$wiki = $this->wikis->get($match['wiki']);
			$relative = $match['relative'];
			if ($relative === '') {
				// The wiki folder itself is gone; keep the wiki so history survives
				// a restore from the trash bin.
				$this->index->markFolderDeleted($wiki, '');
				continue;
			}
			if (PathUtil::isMarkdown($relative)) {
				$this->index->markDeletedByPath($wiki, $relative);
			} else {
				// Could be a folder (no reliable type on a deleted node).
				$this->index->markFolderDeleted($wiki, $relative);
			}
			$this->autoPublisher->changedUnder($wiki, $relative, $this->userSession->getUser()?->getUID());
		}
	}

	private function renamed(Node $source, Node $target): void {
		$fromMatches = [];
		foreach ($this->wikis->wikisForNode($source) as $match) {
			$fromMatches[$match['wiki']] = $match['relative'];
		}
		$toMatches = [];
		foreach ($this->wikis->wikisForNode($target) as $match) {
			$toMatches[$match['wiki']] = $match['relative'];
		}

		foreach ($fromMatches as $wikiId => $relativeFrom) {
			$wiki = $this->wikis->get($wikiId);
			if ($relativeFrom === '') {
				continue; // The wiki folder itself moved; it is found by ID.
			}
			if (isset($toMatches[$wikiId])) {
				$this->index->moved($wiki, $relativeFrom, $toMatches[$wikiId]);
				$this->autoPublisher->changedUnder($wiki, $toMatches[$wikiId], $this->userSession->getUser()?->getUID());
			} elseif ($source instanceof Folder || $target instanceof Folder) {
				$this->index->markFolderDeleted($wiki, $relativeFrom);
			} else {
				$this->index->markDeletedByPath($wiki, $relativeFrom);
			}
		}

		// Moved into a wiki from outside, or renamed from an ignored name.
		foreach ($toMatches as $wikiId => $relativeTo) {
			if ($relativeTo === '' || PathUtil::isIgnored($relativeTo)) {
				continue;
			}
			$wasIndexed = isset($fromMatches[$wikiId]) && !PathUtil::isIgnored($fromMatches[$wikiId]);
			if ($wasIndexed) {
				continue;
			}
			$wiki = $this->wikis->get($wikiId);
			if ($target instanceof File && PathUtil::isMarkdown($relativeTo)) {
				$page = $this->index->upsert($wiki, $target, $relativeTo, $this->userSession->getUser()?->getUID(), WriteContext::source(), null);
				$this->autoPublisher->changed($wiki, $page, $this->userSession->getUser()?->getUID());
			} elseif ($target instanceof Folder) {
				$this->index->reindex($wiki);
			} else {
				$this->index->invalidateFiles($wiki);
			}
		}
	}
}
