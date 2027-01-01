<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Util\DataFileEditor;
use PHPUnit\Framework\TestCase;

/**
 * Plugins add and change rows of CSV and JSON files without disturbing the
 * rest of the file.
 */
class DataFileEditorTest extends TestCase {
	public function testAddsACsvRowAndLeavesOtherRowsAsWritten(): void {
		$csv = "id,name,status\n1,\"Sword\",todo\n2,Shield,done\n";
		$out = DataFileEditor::addRow('a.csv', $csv, '', ['id' => 3, 'name' => 'Bow, long', 'status' => 'todo']);
		$this->assertSame("id,name,status\n1,\"Sword\",todo\n2,Shield,done\n3,\"Bow, long\",todo\n", $out);
	}

	public function testAddsNewCsvColumnsAtTheEnd(): void {
		$out = DataFileEditor::addRow('a.csv', "id,name\n1,Sword\n", '', ['id' => 2, 'image' => 'b.png']);
		$this->assertSame("id,name,image\n1,Sword,\n2,,b.png\n", $out);
	}

	public function testKeepsSemicolonsAndWindowsLineEnds(): void {
		$out = DataFileEditor::addRow('a.csv', "id;name\r\n1;Sword\r\n", '', ['id' => 2, 'name' => 'Shield']);
		$this->assertSame("id;name\r\n1;Sword\r\n2;Shield\r\n", $out);
	}

	public function testUpdatesOnlyTheMatchingCsvRows(): void {
		$csv = "id,name,status\n1,\"Sword\",todo\n2,Shield,todo\n";
		$out = DataFileEditor::updateRows('a.csv', $csv, '', 'id', 2, ['status' => 'approved']);
		$this->assertSame(1, $out['count']);
		$this->assertSame("id,name,status\n1,\"Sword\",todo\n2,Shield,approved\n", $out['content']);
	}

	public function testHandlesQuotedLineBreaksInCsv(): void {
		$csv = "id,notes\n1,\"two\nlines\"\n2,plain\n";
		$out = DataFileEditor::updateRows('a.csv', $csv, '', 'id', '2', ['notes' => 'changed']);
		$this->assertSame("id,notes\n1,\"two\nlines\"\n2,changed\n", $out['content']);
	}

	public function testAddsAJsonRowKeepingItsIndentation(): void {
		$json = "{\n\t\"items\": [\n\t\t{\n\t\t\t\"id\": 1\n\t\t}\n\t]\n}\n";
		$out = DataFileEditor::addRow('a.json', $json, 'items', ['id' => 2, 'path' => 'a/b.png']);
		$this->assertSame("{\n\t\"items\": [\n\t\t{\n\t\t\t\"id\": 1\n\t\t},\n\t\t{\n\t\t\t\"id\": 2,\n\t\t\t\"path\": \"a/b.png\"\n\t\t}\n\t]\n}\n", $out);
	}

	public function testKeepsOneLineJsonOnOneLine(): void {
		$out = DataFileEditor::addRow('a.json', '[{"id":1}]', '', ['id' => 2]);
		$this->assertSame('[{"id":1},{"id":2}]', $out);
	}

	public function testUpdatesAndRemovesJsonFields(): void {
		$json = "[\n  {\"id\": 1, \"status\": \"todo\", \"note\": \"x\"}\n]\n";
		$out = DataFileEditor::updateRows('a.json', $json, '', 'id', '1', ['status' => 'done', 'note' => null]);
		$this->assertSame(1, $out['count']);
		$this->assertSame("[\n  {\n    \"id\": 1,\n    \"status\": \"done\"\n  }\n]\n", $out['content']);
	}

	public function testLeavesTheFileAloneWhenNothingMatches(): void {
		$json = "[{\"id\": 1}]";
		$out = DataFileEditor::updateRows('a.json', $json, '', 'id', 9, ['x' => 1]);
		$this->assertSame(['content' => $json, 'count' => 0], $out);
	}

	public function testRefusesAPointerThatIsNotAList(): void {
		$this->expectException(\InvalidArgumentException::class);
		DataFileEditor::addRow('a.json', '{"items": {"a": 1}}', 'items', ['id' => 1]);
	}
}
