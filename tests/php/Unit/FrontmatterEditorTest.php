<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Util\FrontmatterEditor;
use PHPUnit\Framework\TestCase;

class FrontmatterEditorTest extends TestCase {
	public function testChangesOnlyTheTouchedKey(): void {
		$in = "---\n# keep me\ntitle: 'Quoted  title'\nstatus: draft\ntags:\n- a\n- b\n---\nBody\n";
		$out = FrontmatterEditor::apply($in, ['status' => 'approved']);
		$this->assertSame("---\n# keep me\ntitle: 'Quoted  title'\nstatus: approved\ntags:\n- a\n- b\n---\nBody\n", $out);
	}

	public function testReplacesANestedBlockAndKeepsOrder(): void {
		$in = "---\na: 1\nstate:\n  data:\n    x: 1\n  variables: {}\nz: last\n---\n";
		$state = json_decode('{"data":{},"variables":{"flag":true,"name":"Big Legal","arrays":{"seen":["Lobby","Court"]}}}');
		$out = FrontmatterEditor::apply($in, ['state' => $state]);
		$expected = "---\na: 1\nstate:\n  data: {}\n  variables:\n    flag: true\n    name: Big Legal\n    arrays:\n      seen:\n        - Lobby\n        - Court\nz: last\n---\n";
		$this->assertSame($expected, $out);
	}

	public function testAddsAndRemovesKeys(): void {
		$in = "---\ntitle: T\nold: x\n---\ntext";
		$out = FrontmatterEditor::apply($in, ['old' => null, 'approved_attempt_id' => 'att-2']);
		$this->assertSame("---\ntitle: T\napproved_attempt_id: att-2\n---\ntext", $out);
	}

	public function testCreatesFrontmatterWhenMissing(): void {
		$this->assertSame("---\nstatus: unreviewed\n---\n# Hi\n", FrontmatterEditor::apply("# Hi\n", ['status' => 'unreviewed']));
		$this->assertSame("# Hi\n", FrontmatterEditor::apply("# Hi\n", ['status' => null]));
	}

	public function testQuotesValuesThatWouldChangeType(): void {
		$out = FrontmatterEditor::apply("---\n---\n", ['a' => 'true', 'b' => '42', 'c' => '2026-12-27', 'd' => 'x: y', 'e' => '']);
		$this->assertSame("---\na: \"true\"\nb: \"42\"\nc: \"2026-12-27\"\nd: \"x: y\"\ne: \"\"\n---\n", $out);
	}

	public function testKeepsWindowsLineEndings(): void {
		$out = FrontmatterEditor::apply("---\r\na: 1\r\n---\r\nbody\r\n", ['a' => 2]);
		$this->assertSame("---\r\na: 2\r\n---\r\nbody\r\n", $out);
	}

	public function testFindsQuotedKeys(): void {
		$out = FrontmatterEditor::apply("---\n\"my key\": 1\n---\n", ['my key' => 3]);
		$this->assertSame("---\nmy key: 3\n---\n", $out);
	}
}
