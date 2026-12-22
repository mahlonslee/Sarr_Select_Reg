<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\GrowerSheets;

use SarrSelectReg\GrowerSheets\SheetFileReader;
use SarrSelectReg\GrowerSheets\SheetTable;
use SarrSelectReg\GrowerSheets\UnreadableSheet;
use SarrSelectReg\Tests\Import\WorkbookBuilder;
use SarrSelectReg\Tests\TestCase;

/** Files a member may upload: CSV as programs write it, workbooks, and everything that is neither. */
final class SheetFileReaderTest extends TestCase
{
    private const CELLS = '<row r="1"><c r="A1" t="inlineStr"><is><t>Name</t></is></c><c r="B1" t="inlineStr"><is><t>Qty</t></is></c></row>'
        . '<row r="2"><c r="A2" t="inlineStr"><is><t>Bog Star</t></is></c><c r="B2"><v>3</v></c></row>';

    /** @var list<string> */
    private array $files = [];

    public function tearDown(): void
    {
        array_map(unlink(...), $this->files);
        parent::tearDown();
    }

    public function testCsvWithEachSeparatorAndAlphabet(): void
    {
        $expected = [2 => ['A' => 'Bog Star', 'B' => '3'], 3 => ['A' => 'Rosé, tall', 'B' => '1']];
        $comma = "Name,Qty\r\nBog Star,3\r\n\"Rosé, tall\",1\r\n";
        $files = [
            'comma'        => $comma,
            'semicolon'    => "Name;Qty\nBog Star;3\nRosé, tall;1\n",
            'tab'          => "Name\tQty\nBog Star\t3\nRosé, tall\t1\n",
            'UTF-8 mark'   => "\xEF\xBB\xBF" . $comma,
            'UTF-16'       => "\xFF\xFE" . mb_convert_encoding($comma, 'UTF-16LE', 'UTF-8'),
            'Windows-1252' => mb_convert_encoding($comma, 'Windows-1252', 'UTF-8'),
        ];
        foreach ($files as $kind => $bytes) {
            [$table] = SheetFileReader::read($this->file($bytes));
            $this->assertSame(['A' => 'Name', 'B' => 'Qty'], $table->headings, $kind);
            $this->assertSame($expected, $table->rows, $kind);
        }
    }

    public function testATitleAboveTheTableAndColumnsWithoutAHeading(): void
    {
        [$table] = SheetFileReader::read($this->file("My plants 2026\n\nName,Qty\nBog Star,3,from the bog\n"));
        $this->assertSame(3, $table->headingRow);
        $this->assertSame(['A' => 'Name', 'B' => 'Qty', 'C' => 'Column C'], $table->headings);
        $this->assertSame([4], array_keys($table->rows), 'rows keep the numbers the spreadsheet program shows');
    }

    public function testAWorkbook(): void
    {
        $this->files[] = $path = WorkbookBuilder::workbook('Plants', self::CELLS);
        $tables = SheetFileReader::read($path);
        $this->assertSame(['Plants'], array_map(static fn (SheetTable $table): string => $table->name, $tables));
        $this->assertSame([2 => ['A' => 'Bog Star', 'B' => '3']], $tables[0]->rows);
    }

    public function testWhatCannotBeReadIsRefusedInWords(): void
    {
        $row = "Bog Star,3\n";
        $refused = [
            'The file is empty'              => '',
            'No table was found'             => "Name,Qty\n",
            'older Excel file'               => "\xD0\xCF\x11\xE0" . str_repeat("\0", 100),
            'not a spreadsheet'              => "\x89PNG\r\n\0\0\0",
            'could not be read as an Excel'  => "PK\x03\x04 not really a zip",
            'Up to 500 can be imported'      => "Name,Qty\n" . str_repeat($row, SheetFileReader::MAX_ROWS + 1),
            'more than 100 columns'          => implode(',', range(1, 101)) . "\n" . $row,
            'at most 2 MB'                   => str_repeat('x', SheetFileReader::MAX_BYTES + 1),
        ];
        foreach ($refused as $words => $bytes) {
            $this->assertRefused($words, $this->file($bytes));
        }
    }

    /** A workbook comes from outside: no text of its own making that grows as it is read, and none that unpacks without end. */
    public function testAHostileWorkbookIsRefused(): void
    {
        $this->files[] = $entities = WorkbookBuilder::zip([
            'xl/workbook.xml' => '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "aaaa">]><workbook>&a;</workbook>',
        ]);
        $this->assertRefused('could not be read as an Excel', $entities);

        $this->files[] = $bomb = WorkbookBuilder::workbook('Plants', self::CELLS . str_repeat(' ', 17 * 1024 * 1024));
        $this->assertTrue(filesize($bomb) < SheetFileReader::MAX_BYTES, 'small until it is unpacked');
        $this->assertRefused('could not be read as an Excel', $bomb);
    }

    private function assertRefused(string $words, string $path): void
    {
        $problem = $this->assertThrows(UnreadableSheet::class, static fn () => SheetFileReader::read($path), $words);
        $this->assertTrue(str_contains($problem->getMessage(), $words), $problem->getMessage());
    }

    private function file(string $bytes): string
    {
        $this->files[] = $path = sys_get_temp_dir() . '/sarrreg-sheet-file-' . bin2hex(random_bytes(6));
        file_put_contents($path, $bytes);

        return $path;
    }
}
