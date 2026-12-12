<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Import;

/**
 * Makes small .xlsx workbooks and .zip archives for the import tests, so the
 * tests need no file from outside and no zip extension. Not a general
 * workbook writer: only the parts XlsxReader reads.
 */
final class WorkbookBuilder
{
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const RELATIONSHIPS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * Write a workbook with one sheet and return its path (in the temp folder; the test deletes it).
     *
     * @param string       $sheetName
     * @param string       $sheetData     the XML inside <sheetData>: the <row> elements
     * @param list<string> $sharedStrings the <si> elements, each as XML
     * @param string       $styles        the XML inside <styleSheet>
     */
    public static function workbook(string $sheetName, string $sheetData, array $sharedStrings = [], string $styles = ''): string
    {
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

        return self::zip([
            'xl/workbook.xml' => $head . '<workbook xmlns="' . self::MAIN . '" xmlns:r="' . self::RELATIONSHIPS . '">'
                . '<sheets><sheet name="' . htmlspecialchars($sheetName) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="' . self::RELATIONSHIPS . '/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/sharedStrings.xml' => $head . '<sst xmlns="' . self::MAIN . '">' . implode('', $sharedStrings) . '</sst>',
            'xl/styles.xml' => $head . '<styleSheet xmlns="' . self::MAIN . '">' . $styles . '</styleSheet>',
            'xl/worksheets/sheet1.xml' => $head . '<worksheet xmlns="' . self::MAIN . '"><sheetData>' . $sheetData . '</sheetData></worksheet>',
        ]);
    }

    /**
     * Write a zip archive and return its path. Files are deflated, except
     * those named in $stored, which are kept as they are.
     *
     * @param array<string, string> $files  name => contents
     * @param list<string>          $stored
     */
    public static function zip(array $files, array $stored = []): string
    {
        $body = '';
        $directory = '';
        foreach ($files as $name => $contents) {
            $deflate = !in_array($name, $stored, true);
            $data = $deflate ? gzdeflate($contents) : $contents;
            // version, flags, method, time, date, crc, packed size, size, name length, extra length
            $fields = pack('vvvvvVVVvv', 20, 0, $deflate ? 8 : 0, 0, 0, crc32($contents), strlen($data), strlen($contents), strlen($name), 0);

            $directory .= "PK\x01\x02" . pack('v', 20) . $fields . pack('vvvVV', 0, 0, 0, 0, strlen($body)) . $name;
            $body .= "PK\x03\x04" . $fields . $name . $data;
        }
        $end = "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($directory), strlen($body), 0);

        $path = sys_get_temp_dir() . '/sarrreg-import-test-' . bin2hex(random_bytes(6)) . '.xlsx';
        file_put_contents($path, $body . $directory . $end);

        return $path;
    }
}
