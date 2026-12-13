<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Request;
use SarrSelectReg\Tests\TestCase;

final class RequestTest extends TestCase
{
    public function testBaseUrlIsRemovedFromThePath(): void
    {
        $this->assertSame('/plants/SARR-000001', Request::normalisePath('/Sarr_Select_Reg/plants/SARR-000001', '/Sarr_Select_Reg'));
    }

    public function testBaseUrlMatchIgnoresLetterCase(): void
    {
        $this->assertSame('/about', Request::normalisePath('/sarr_select_reg/about', '/Sarr_Select_Reg'));
    }

    public function testSiteRootAndIndexPhpAreHome(): void
    {
        $this->assertSame('/', Request::normalisePath('/Sarr_Select_Reg/', '/Sarr_Select_Reg'));
        $this->assertSame('/', Request::normalisePath('/Sarr_Select_Reg', '/Sarr_Select_Reg'));
        $this->assertSame('/', Request::normalisePath('/Sarr_Select_Reg/index.php', '/Sarr_Select_Reg'));
    }

    public function testTrailingSlashIsRemoved(): void
    {
        $this->assertSame('/about', Request::normalisePath('/about/', ''));
    }

    public function testPostValuesAreTrimmedAndArraysIgnored(): void
    {
        $request = new Request('POST', '/', [], ['name' => '  Flava  ', 'list' => ['a', ' b ']]);

        $this->assertSame('Flava', $request->post('name'));
        $this->assertSame('', $request->post('list'));
        $this->assertSame(['a', 'b'], $request->postArray('list'));
    }

    /**
     * The folder in the 'several' name is written with '/' so the test means the
     * same on Windows and Linux: basename() reads '\' as a folder mark only on
     * Windows. (PHP itself already strips a browser's folder, '/' or '\', from
     * an uploaded file's name on every system before Request sees it.)
     */
    public function testUploadsAreListedTheSameForOneFileAndForSeveral(): void
    {
        $request = new Request('POST', '/', [], [], [
            'one'     => ['name' => 'a.jpg', 'tmp_name' => '/tmp/1', 'error' => UPLOAD_ERR_OK, 'size' => 10],
            'several' => [
                'name' => ['photos/b.jpg', '', 'c.png'], 'tmp_name' => ['/tmp/2', '', '/tmp/3'],
                'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_INI_SIZE], 'size' => [20, 0, 0],
            ],
        ]);

        $this->assertSame([['name' => 'a.jpg', 'path' => '/tmp/1', 'error' => UPLOAD_ERR_OK, 'size' => 10]], $request->uploads('one'));
        $this->assertSame([
            ['name' => 'b.jpg', 'path' => '/tmp/2', 'error' => UPLOAD_ERR_OK, 'size' => 20],
            ['name' => 'c.png', 'path' => '/tmp/3', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0],
        ], $request->uploads('several'), 'An empty box is left out; only the file name is kept, not a folder.');
        $this->assertSame([], $request->uploads('missing'));
        $this->assertFalse($request->wasTooLarge());
    }

    public function testCheckedReadsCheckboxes(): void
    {
        $request = new Request('POST', '/', [], ['yes' => '1', 'no' => '0']);

        $this->assertTrue($request->checked('yes'));
        $this->assertFalse($request->checked('no'));
        $this->assertFalse($request->checked('missing'));
    }
}
