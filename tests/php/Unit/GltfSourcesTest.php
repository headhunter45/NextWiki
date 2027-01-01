<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Service\PublishService;
use PHPUnit\Framework\TestCase;

/**
 * A published .gltf model takes its buffers and textures along, so it
 * shows on published and public pages.
 */
class GltfSourcesTest extends TestCase {
	public function testListsRelativeBuffersAndImages(): void {
		$json = json_encode([
			'buffers' => [['uri' => 'ship.bin'], ['uri' => 'data:application/octet-stream;base64,AAAA']],
			'images' => [['uri' => '../textures/hull%20base.png'], ['uri' => 'https://example.com/sky.png'], ['bufferView' => 1]],
		]);
		$this->assertSame(
			['Assets/Ships/ship.bin', 'Assets/textures/hull base.png'],
			PublishService::gltfSources('Assets/Ships/ship.gltf', (string)$json),
		);
	}

	public function testSkipsPathsThatLeaveTheWikiAndBrokenFiles(): void {
		$this->assertSame([], PublishService::gltfSources('ship.gltf', '{"buffers":[{"uri":"../../secret.bin"}]}'));
		$this->assertSame([], PublishService::gltfSources('ship.gltf', 'not json'));
	}
}
