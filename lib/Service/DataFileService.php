<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\Db\Revision;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Util\DataFileEditor;
use OCA\NextWiki\Util\PathUtil;
use OCP\Files\File;
use OCP\Files\NotFoundException as FilesNotFoundException;
use OCP\Files\NotPermittedException;

/**
 * Lets plugins add and change rows of the wiki's CSV and JSON data files,
 * for example one row per attempt in an asset's data file. The file's own
 * format is kept (see DataFileEditor), and Nextcloud keeps its versions.
 */
class DataFileService {
	/** Same limit the browser uses for data files. */
	public const MAX_BYTES = 5 * 1024 * 1024;

	public function __construct(
		private WikiService $wikis,
	) {
	}

	/**
	 * @param array<string, mixed> $row
	 */
	public function addRow(Wiki $wiki, string $path, string $pointer, array $row, string $userId, ?string $message = null): void {
		$file = $this->file($wiki, $path, $userId);
		$updated = DataFileEditor::addRow($file->getName(), $file->getContent(), $pointer, $row);
		$this->write($file, $updated, $message ?? 'Added a row');
	}

	/**
	 * @param array<string, mixed> $patch
	 * @return int how many rows changed
	 */
	public function updateRows(Wiki $wiki, string $path, string $pointer, string $key, mixed $value, array $patch, string $userId, ?string $message = null): int {
		$file = $this->file($wiki, $path, $userId);
		$result = DataFileEditor::updateRows($file->getName(), $file->getContent(), $pointer, $key, $value, $patch);
		if ($result['count'] > 0) {
			$this->write($file, $result['content'], $message ?? 'Changed rows');
		}
		return $result['count'];
	}

	/**
	 * @throws NotFoundException
	 * @throws NotPermittedException
	 */
	private function file(Wiki $wiki, string $path, string $userId): File {
		$relative = PathUtil::normalize($path);
		if ($relative === '' || PathUtil::isIgnored($relative) || preg_match('/\.(csv|json)$/i', $relative) !== 1) {
			throw new \InvalidArgumentException('Only CSV and JSON files in the wiki can be changed this way');
		}
		try {
			$node = $this->wikis->rootFolder($wiki, $userId)->get($relative);
		} catch (FilesNotFoundException) {
			throw new NotFoundException($relative . ' does not exist');
		}
		if (!$node instanceof File) {
			throw new NotFoundException($relative . ' is not a file');
		}
		if (!$node->isUpdateable()) {
			throw new NotPermittedException('You cannot change ' . $relative);
		}
		if ($node->getSize() > self::MAX_BYTES) {
			throw new \InvalidArgumentException($relative . ' is larger than 5 MB');
		}
		return $node;
	}

	private function write(File $file, string $content, string $message): void {
		WriteContext::run(Revision::SOURCE_PLUGIN, $message, function () use ($file, $content) {
			$file->putContent($content);
		});
	}
}
