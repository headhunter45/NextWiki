<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// Unit tests run without a Nextcloud server: OCP comes from the nextcloud/ocp
// package, and only pure logic is tested here.
require_once __DIR__ . '/../vendor/autoload.php';

spl_autoload_register(function (string $class): void {
	if (str_starts_with($class, 'OCP\\')) {
		$file = __DIR__ . '/../vendor/nextcloud/ocp/' . str_replace('\\', '/', $class) . '.php';
		if (is_file($file)) {
			require_once $file;
		}
	}
});

// IRootFolder extends an interface from Nextcloud's private OC namespace.
require_once __DIR__ . '/stubs/oc_hooks_emitter.php';
