<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Service\PluginStore;
use PHPUnit\Framework\TestCase;

class PluginStoreTest extends TestCase {
	public function testIntegrityMatchesTheBrowserFormat(): void {
		// openssl dgst -sha384 -binary | base64 of "alert(1)"
		$this->assertSame('sha384-' . base64_encode(hash('sha384', 'alert(1)', true)), PluginStore::integrity('alert(1)'));
		$this->assertStringStartsWith('sha384-', PluginStore::integrity(''));
	}

	public function testPluginIds(): void {
		foreach (['plan-b-extensions', 'planb', 'a.b_c-1'] as $id) {
			$this->assertSame(1, preg_match(PluginStore::ID_PATTERN, $id), $id);
		}
		foreach (['', '../x', 'Plan B', '-x', 'a/b'] as $id) {
			$this->assertSame(0, preg_match(PluginStore::ID_PATTERN, $id), $id);
		}
	}

	public function testManifests(): void {
		$manifest = PluginStore::parseManifest('{"id":"plan-b-extensions","name":"Plan B","version":"0.1.0","sha256":"ab","integrity":"sha384-x","hasStyle":true,"installedAt":5}');
		$this->assertSame('plan-b-extensions', $manifest['id'] ?? null);
		$this->assertTrue($manifest['hasStyle'] ?? false);
		$this->assertNull(PluginStore::parseManifest('{"id":"../evil","integrity":"sha384-x"}'));
		$this->assertNull(PluginStore::parseManifest('not json'));
	}
}
