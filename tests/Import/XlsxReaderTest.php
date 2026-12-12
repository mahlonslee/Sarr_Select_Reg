<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Import;

use SarrSelectReg\Import\XlsxReader;
use SarrSelectReg\Import\ZipFile;
use SarrSelectReg\Tests\TestCase;

/**
 * Reading a workbook without the zip extension: ZipFile (the archive) and
 * XlsxReader (the cells). The workbooks are made by WorkbookBuilder.
 */
final class XlsxReaderTest extends TestCase
{
    /** @var list<string> files to delete after the test */
    private array $files = [];

    public function tearDown(): void
    {
        array_map('unlink', array_filter($this->files, 'is_file'));
    }

    public function testAZipGivesBackDeflatedAndStoredFiles(): void
    {
        $long = str_repeat('Sarracenia flava. ', 200);
        $zip = new ZipFile($this->keep(WorkbookBuilder::zip(['a/long.txt' => $long, 'plain.txt' => 'as it is'], ['plain.txt'])));

        $this->assertSame($long, $zip->read('a/long.txt'));
        $this->assertSame('as it is', $zip->read('plain.txt'));
        $this->assertTrue($zip->has('plain.txt'));
        $this->assertFalse($zip->has('missing.txt'));
        $this->assertThrows(\RuntimeException::class, static fn () => $zip->read('missing.txt'));
    }

    public function testAFileThatIsNotAZipIsRefused(): void
    {
        $path = $this->keep(sys_get_temp_dir() . '/sarrreg-import-test-' . bin2hex(random_bytes(6)) . '.xlsx');
        file_put_contents($path, 'name,type' . "\n" . 'A plant,Division');

        $error = $this->assertThrows(\RuntimeException::class, static fn () => new XlsxReader($path));
        $this->assertTrue(str_contains($error->getMessage(), 'not a zip'));
        $this->assertThrows(\RuntimeException::class, static fn () => new XlsxReader($path . '.missing'));
    }

    public function testAZipThatIsNotAWorkbookIsRefused(): void
    {
        $path = $this->keep(WorkbookBuilder::zip(['readme.txt' => 'hello']));

        $error = $this->assertThrows(\RuntimeException::class, static fn () => new XlsxReader($path));
        $this->assertTrue(str_contains($error->getMessage(), 'not an Excel workbook'));
    }

    public function testCellsAreReadAsTextByRowAndColumn(): void
    {
        $reader = new XlsxReader($this->keep(WorkbookBuilder::workbook(
            'Plants',
            '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="C1" t="s"><v>1</v></c></row>'
            . '<row r="2"><c r="A2"><v>3</v></c><c r="B2"><v>0.5</v></c><c r="AA2" t="inlineStr"><is><t>typed in</t></is></c></row>'
            . '<row r="3"><c r="A3"/><c r="B3" t="s"><v>2</v></c></row>'
            . '<row r="4"><c r="A4"/></row>'
            . '<row r="5"><c r="A5" t="b"><v>1</v></c><c r="B5" t="str"><f>A2&amp;"x"</f><v>3x</v></c></row>',
            [
                '<si><t>Name</t></si>',
                '<si><t xml:space="preserve"> Notes &amp; more </t></si>',
                // Text with two formats is stored in runs; a phonetic hint is not part of the text.
                '<si><r><t>Flava </t></r><r><rPr><b/></rPr><t>ornata</t></r><rPh sb="0" eb="1"><t>hint</t></rPh></si>',
            ]
        )));

        $this->assertSame(['Plants'], $reader->sheetNames());
        $this->assertSame([
            1 => ['A' => 'Name', 'C' => ' Notes & more '],
            2 => ['A' => '3', 'B' => '0.5', 'AA' => 'typed in'],
            3 => ['B' => 'Flava ornata'],   // the empty cell A3, and the empty row 4, are left out
            5 => ['A' => 'TRUE', 'B' => '3x'],
        ], $reader->rows('Plants'));
    }

    public function testANumberWithADateStyleIsADateAndTypedTextStaysText(): void
    {
        // Style 0: no format. Style 1: Excel's built-in date format. Style 2: a date format
        // written in the workbook. Style 3: a number format with quoted text that holds a "d".
        $styles = '<numFmts count="2"><numFmt numFmtId="164" formatCode="d\-mmm\-yy"/>'
            . '<numFmt numFmtId="165" formatCode="0.0&quot; divided&quot;"/></numFmts>'
            . '<cellXfs count="4"><xf numFmtId="0"/><xf numFmtId="14"/><xf numFmtId="164"/><xf numFmtId="165"/></cellXfs>';
        $reader = new XlsxReader($this->keep(WorkbookBuilder::workbook(
            'Dates',
            '<row r="1"><c r="A1" s="1"><v>45701</v></c><c r="B1" s="2"><v>45569.75</v></c>'
            . '<c r="C1" s="0"><v>45701</v></c><c r="D1" s="3"><v>2.5</v></c><c r="E1" s="1" t="s"><v>0</v></c></row>',
            ['<si><t>Transit</t></si>'],
            $styles
        )));

        $this->assertSame(
            [1 => ['A' => '2025-02-13', 'B' => '2024-10-04', 'C' => '45701', 'D' => '2.5', 'E' => 'Transit']],
            $reader->rows('Dates')
        );
    }

    public function testAnUnknownSheetIsRefused(): void
    {
        $reader = new XlsxReader($this->keep(WorkbookBuilder::workbook('Plants', '')));

        $this->assertSame([], $reader->rows('Plants'));
        $error = $this->assertThrows(\RuntimeException::class, static fn () => $reader->rows('Sarracenia'));
        $this->assertTrue(str_contains($error->getMessage(), 'no sheet named "Sarracenia"'));
    }

    private function keep(string $path): string
    {
        $this->files[] = $path;

        return $path;
    }
}
