<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Service\PluginStore;
use PHPUnit\Framework\TestCase;

/**
 * Obsidian community plugins are recognised and wrapped at install time so
 * they run through the compatibility layer, without eval.
 */
class ObsidianPluginWrapTest extends TestCase {
	public function testRecognisesObsidianPlugins(): void {
		$this->assertTrue(PluginStore::isObsidianPlugin(['minAppVersion' => '1.4.0'], ''));
		$this->assertTrue(PluginStore::isObsidianPlugin([], 'var o=require("obsidian");'));
		$this->assertTrue(PluginStore::isObsidianPlugin([], "const o = require( 'obsidian' )"));
		$this->assertFalse(PluginStore::isObsidianPlugin(['id' => 'plan-b'], 'window.NextWiki.register({})'));
	}

	public function testWrapsTheBundleAndHandsItToTheHost(): void {
		$wrapped = PluginStore::wrapObsidianPlugin('module.exports = require("obsidian").Plugin;', ['id' => 'x', 'name' => '</script>', 'version' => '1']);
		$this->assertStringContainsString('module.exports = require("obsidian").Plugin;', $wrapped);
		$this->assertStringContainsString('host.start({"id":"x"', $wrapped);
		$this->assertStringNotContainsString('</script>', $wrapped);
		$this->assertStringNotContainsString('eval', $wrapped);
		$this->assertStringContainsString("addEventListener('nextwiki:obsidian-ready'", $wrapped);
	}
}
