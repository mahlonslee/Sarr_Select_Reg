<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

/**
 * Which workbook and sheet an import reads: the file's fingerprint (its
 * SHA-256 checksum), its name and the sheet's name. The fingerprint is what
 * the import ledger and the rehearsal record go by: the same bytes are the
 * same file, whatever it is called or wherever it is kept.
 */
final class SheetSource
{
    public function __construct(
        public readonly string $fingerprint,
        public readonly string $fileName,
        public readonly string $sheetName
    ) {
        if (preg_match('/\A[0-9a-f]{64}\z/', $fingerprint) !== 1) {
            throw new \InvalidArgumentException('A fingerprint is 64 hexadecimal digits (SHA-256).');
        }
    }

    /**
     * The source for a workbook on disk.
     *
     * @throws \RuntimeException when the file cannot be read
     */
    public static function ofFile(string $path, string $sheetName): self
    {
        $fingerprint = is_file($path) ? hash_file('sha256', $path) : false;
        if ($fingerprint === false) {
            throw new \RuntimeException('Cannot read the workbook ' . $path . '.');
        }

        return new self($fingerprint, basename($path), $sheetName);
    }

    /** The first twelve digits, enough for people to compare two runs by eye. */
    public function shortFingerprint(): string
    {
        return substr($this->fingerprint, 0, 12);
    }
}
