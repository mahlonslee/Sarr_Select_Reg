<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Tests\TestCase;

/**
 * Every text file of the site ends its lines with LF only (the project rule;
 * see also .editorconfig). A file saved with Windows line endings (CRLF) or a
 * stray carriage return fails this test, which names the file.
 *
 * What is checked and what is left out is written in the constants below and
 * nowhere else.
 */
final class LineEndingsTest extends TestCase
{
    /** The folders that are searched, below the site folder; its own top-level files are searched too. */
    private const FOLDERS = ['config', 'database', 'docs', 'public', 'src', 'templates', 'tests', 'tools'];

    /** Text files, by extension (".htaccess" counts as "htaccess", ".user.ini" as "ini"). */
    private const TEXT_EXTENSIONS = [
        'php', 'sql', 'css', 'js', 'md', 'html', 'json', 'txt', 'htaccess', 'ini',
        'editorconfig', 'xml', 'svg', 'csv', 'yml', 'yaml',
    ];

    /**
     * Left out, by path below the site folder (forward slashes), with the reason:
     * - storage/: data, not code (databases, backups, logs, import reports,
     *   uploaded photos); it is not searched at all (not in FOLDERS).
     * - public/assets/vendor/: third-party code, kept exactly as its makers
     *   ship it.
     * - tests/Browser/node_modules/: third-party tools of the browser tests,
     *   fetched by npm and not in Git.
     * - config/*.local.php (matched by LOCAL_CONFIG_SUFFIX): settings for one
     *   machine, written by the owner or by tools\test-env.php, not part of
     *   the code.
     * Binary files (images, fonts, databases, spreadsheets) are left out because
     * their extensions are not in TEXT_EXTENSIONS.
     */
    private const EXCLUDED_FOLDERS = ['public/assets/vendor/', 'tests/Browser/node_modules/'];

    private const LOCAL_CONFIG_SUFFIX = '.local.php';

    public function testNoTextFileHoldsACarriageReturn(): void
    {
        $offenders = [];
        foreach ($this->textFiles() as $relative => $path) {
            if (str_contains((string) file_get_contents($path), "\r")) {
                $offenders[] = $relative;
            }
        }

        $this->assertSame([], $offenders, 'These files hold a carriage return (CRLF or CR); save them with LF line endings: ' . implode(', ', $offenders));
    }

    public function testTheSearchFindsTheCode(): void
    {
        // Guards against a search that finds nothing and so passes by itself.
        $files = $this->textFiles();

        $this->assertTrue(count($files) > 400, 'Only ' . count($files) . ' text files were found.');
        $this->assertTrue(isset($files['bootstrap.php']), 'The top-level bootstrap.php was not searched.');
        $this->assertTrue(isset($files['tests/Core/LineEndingsTest.php']), 'This test file was not searched.');
        $this->assertFalse(isset($files['public/assets/vendor/heic-to/heic-to.js']), 'The third-party folder was searched.');
    }

    /**
     * The text files to check.
     *
     * @return array<string, string> the full path by path below the site folder (forward slashes)
     */
    private function textFiles(): array
    {
        $root = dirname(__DIR__, 2);
        $files = [];

        foreach (new \FilesystemIterator($root) as $entry) {
            if ($entry->isFile() && $this->isTextFile($entry->getFilename())) {
                $files[$entry->getFilename()] = $entry->getPathname();
            }
        }

        foreach (self::FOLDERS as $folder) {
            $entries = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $folder, \FilesystemIterator::SKIP_DOTS));
            foreach ($entries as $entry) {
                $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($root) + 1));
                if ($entry->isFile() && $this->isTextFile($entry->getFilename()) && !$this->isExcluded($relative)) {
                    $files[$relative] = $entry->getPathname();
                }
            }
        }

        ksort($files);

        return $files;
    }

    private function isTextFile(string $fileName): bool
    {
        return in_array(strtolower(pathinfo($fileName, PATHINFO_EXTENSION)), self::TEXT_EXTENSIONS, true);
    }

    private function isExcluded(string $relative): bool
    {
        foreach (self::EXCLUDED_FOLDERS as $folder) {
            if (str_starts_with($relative, $folder)) {
                return true;
            }
        }

        return str_starts_with($relative, 'config/') && str_ends_with($relative, self::LOCAL_CONFIG_SUFFIX);
    }
}
