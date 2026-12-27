<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

/**
 * The page changed since the editor loaded it. Carries the current content so
 * the editor can offer a three-way merge.
 */
class ConflictException extends \Exception {
	public function __construct(
		public readonly string $currentContent,
		public readonly string $currentEtag,
		public readonly ?int $currentRevisionId,
	) {
		parent::__construct('The page changed since you started editing');
	}
}
