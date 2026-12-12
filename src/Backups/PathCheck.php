<?php

declare(strict_types=1);

namespace SarrSelectReg\Backups;

/**
 * Turns a folder path typed by a person into one full path that can be
 * compared with another, so BackupRestorer can tell whether a target lies
 * inside the site's folder. The folder need not exist yet.
 *
 * - A relative path is taken from the current folder.
 * - '\' becomes '/', and '.' and '..' are worked out.
 * - The part of the path that exists is passed through realpath(), so a
 *   link or a different spelling of the same folder is seen for what it is.
 * - On Windows, where 'C:\Xampp' and 'c:\xampp' are the same folder, the
 *   comparison ignores case.
 */
final class PathCheck
{
    /** The full form of $path, with '/' and no trailing '/'. */
    public static function resolve(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        if (!self::isAbsolute($path)) {
            $path = str_replace('\\', '/', (string) getcwd()) . '/' . $path;
        }

        // Work out '.' and '..' by the words alone; the folders may not exist yet.
        $prefix = preg_match('#\A([A-Za-z]:)?/#', $path, $match) === 1 ? $match[0] : '/';
        $parts = [];
        foreach (explode('/', substr($path, strlen($prefix))) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }

        // Let the operating system resolve the longest part that exists.
        $missing = [];
        while (true) {
            $existing = $prefix . implode('/', $parts);
            $real = realpath($existing);
            if ($real !== false || $parts === []) {
                $base = rtrim(str_replace('\\', '/', $real === false ? $existing : $real), '/');

                return implode('/', array_merge([$base], array_reverse($missing)));
            }
            $missing[] = array_pop($parts);
        }
    }

    /** True when $path is $folder itself or lies anywhere inside it. Both from resolve(). */
    public static function isSameOrInside(string $path, string $folder): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $path = strtolower($path);
            $folder = strtolower($folder);
        }

        return $path === $folder || str_starts_with($path, rtrim($folder, '/') . '/');
    }

    private static function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/') || preg_match('#\A[A-Za-z]:/#', $path) === 1;
    }
}
