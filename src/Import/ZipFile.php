<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

/**
 * Reads the files inside a .zip archive, for XlsxReader (an .xlsx workbook is
 * a zip of XML files).
 *
 * PHP's own zip extension is not switched on in this XAMPP, and the project
 * uses no dependency manager, so this small reader does the job with zlib
 * (gzinflate), which is always there. It reads only what a workbook needs:
 *   - entries that are stored as they are (method 0) or deflated (method 8)
 *   - archives under 4 GB (no "zip64"), not encrypted, in one piece
 * Anything else is refused with a message rather than read wrongly.
 *
 * How a zip is laid out: the files come first, each behind a "local header";
 * a "central directory" at the end lists every file and where it starts; the
 * very last record ("end of central directory") says where that list is.
 * So the archive is read from the end: last record, then the list, then a file.
 */
final class ZipFile
{
    private const END_RECORD = "PK\x05\x06";
    private const DIRECTORY_ENTRY = "PK\x01\x02";
    private const LOCAL_HEADER = "PK\x03\x04";

    private const END_RECORD_LENGTH = 22;
    private const DIRECTORY_ENTRY_LENGTH = 46;
    private const LOCAL_HEADER_LENGTH = 30;

    private const METHOD_STORED = 0;
    private const METHOD_DEFLATED = 8;

    /** A size or position of 0xFFFFFFFF means "see the zip64 record", which is not read here. */
    private const ZIP64_MARKER = 0xFFFFFFFF;

    /** The whole archive, as bytes. A workbook is small, so it is read in one go. */
    private readonly string $bytes;

    /** @var array<string, array{method: int, compressed: int, size: int, offset: int}> by file name */
    private readonly array $entries;

    /**
     * @param int|null $maxUnpacked the largest file in the archive that is unpacked, in bytes; null for no limit.
     *                              A small archive can hold a file that unpacks to gigabytes, so an
     *                              archive from someone else is read with a limit.
     * @throws \RuntimeException when the file cannot be read or is not a zip this class reads
     */
    public function __construct(string $path, private readonly ?int $maxUnpacked = null)
    {
        $bytes = is_file($path) ? file_get_contents($path) : false;
        if ($bytes === false) {
            throw new \RuntimeException('The file could not be read: ' . $path);
        }
        $this->bytes = $bytes;
        $this->entries = $this->readDirectory();
    }

    public function has(string $name): bool
    {
        return isset($this->entries[$name]);
    }

    /**
     * The contents of one file in the archive.
     *
     * @throws \RuntimeException when there is no such file or it cannot be unpacked
     */
    public function read(string $name): string
    {
        $entry = $this->entries[$name] ?? throw new \RuntimeException('The archive has no file named ' . $name);

        if ($this->maxUnpacked !== null && $entry['size'] > $this->maxUnpacked) {
            throw new \RuntimeException("The archive holds a file that is too large: $name");
        }
        $header = substr($this->bytes, $entry['offset'], self::LOCAL_HEADER_LENGTH);
        if (strlen($header) < self::LOCAL_HEADER_LENGTH || !str_starts_with($header, self::LOCAL_HEADER)) {
            throw new \RuntimeException('The archive is damaged at ' . $name);
        }
        // The local header repeats the name and may carry extra bytes; the data follows them.
        $lengths = unpack('vname/vextra', $header, 26);
        $start = $entry['offset'] + self::LOCAL_HEADER_LENGTH + $lengths['name'] + $lengths['extra'];
        $data = substr($this->bytes, $start, $entry['compressed']);

        $contents = match ($entry['method']) {
            self::METHOD_STORED   => $data,
            // Never more than the size the archive gives, which was checked above.
            self::METHOD_DEFLATED => @gzinflate($data, max(1, $entry['size'])),
            default               => throw new \RuntimeException("The archive packs $name in a way this reader does not know."),
        };
        if ($contents === false || strlen($contents) !== $entry['size']) {
            throw new \RuntimeException('The archive is damaged at ' . $name);
        }

        return $contents;
    }

    /**
     * Read the list of files at the end of the archive.
     *
     * @return array<string, array{method: int, compressed: int, size: int, offset: int}>
     */
    private function readDirectory(): array
    {
        // The last record is at the very end, unless a comment follows it; search backwards.
        $end = strrpos($this->bytes, self::END_RECORD);
        if ($end === false || strlen($this->bytes) - $end < self::END_RECORD_LENGTH) {
            throw new \RuntimeException('This is not a zip archive (and so not an .xlsx workbook).');
        }
        $last = unpack('vcount/Vsize/Voffset', $this->bytes, $end + 10);
        if ($last['offset'] === self::ZIP64_MARKER) {
            throw new \RuntimeException('The archive is too large for this reader (zip64).');
        }

        $entries = [];
        $position = $last['offset'];
        for ($i = 0; $i < $last['count']; $i++) {
            $fixed = substr($this->bytes, $position, self::DIRECTORY_ENTRY_LENGTH);
            if (strlen($fixed) < self::DIRECTORY_ENTRY_LENGTH || !str_starts_with($fixed, self::DIRECTORY_ENTRY)) {
                throw new \RuntimeException('The list of files in the archive is damaged.');
            }
            $entry = unpack('vflags/vmethod', $fixed, 8)
                + unpack('Vcompressed/Vsize/vname/vextra/vcomment', $fixed, 20)
                + unpack('Voffset', $fixed, 42);
            if (($entry['flags'] & 1) === 1) {
                throw new \RuntimeException('The archive is protected with a password.');
            }

            $name = substr($this->bytes, $position + self::DIRECTORY_ENTRY_LENGTH, $entry['name']);
            $entries[$name] = [
                'method'     => $entry['method'],
                'compressed' => $entry['compressed'],
                'size'       => $entry['size'],
                'offset'     => $entry['offset'],
            ];
            $position += self::DIRECTORY_ENTRY_LENGTH + $entry['name'] + $entry['extra'] + $entry['comment'];
        }

        return $entries;
    }
}
