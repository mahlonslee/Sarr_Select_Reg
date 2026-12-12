<?php

declare(strict_types=1);

namespace SarrSelectReg\Backups;

/**
 * One backup as a list shows it: its name, what its manifest says, and the
 * result of the last time it was verified. Read-only; made by BackupService.
 */
final class Backup
{
    /** The three states a backup can be in, as statusWord() gives them. */
    public const VERIFIED = 'verified';
    public const FAILED = 'failed';
    public const NOT_CHECKED = 'not checked';

    /** How a backup's folder is named: the UTC date and time, to the second. */
    public const NAME_FORMAT = 'Y-m-d_His';

    /**
     * @param string              $name      the folder's name: the UTC time it was made, '2026-12-08_170512'
     * @param BackupManifest|null $manifest  null when the manifest is missing or cannot be read
     * @param string|null         $checkedAt when it was last verified (UTC), or null when it never was
     * @param list<string>        $problems  what the last verify found wrong; empty when it passed
     */
    public function __construct(
        public readonly string $name,
        public readonly ?BackupManifest $manifest,
        public readonly ?string $checkedAt,
        public readonly array $problems
    ) {
    }

    /**
     * When the backup was made (UTC, as every stored time). Read from the
     * manifest, and from the folder's name when the manifest cannot be read:
     * the name is that same time.
     */
    public function madeAt(): string
    {
        return $this->manifest?->madeAt ?? gmdate('Y-m-d H:i:s', self::numberOf($this->name));
    }

    /**
     * The number a backup has in the change log, which needs one for every
     * record: the time in its name, as seconds since 1970 (UTC). It turns
     * back into the name with nameOfNumber().
     */
    public static function numberOf(string $name): int
    {
        $time = \DateTimeImmutable::createFromFormat('!' . self::NAME_FORMAT, $name, new \DateTimeZone('UTC'));

        return $time === false ? 0 : $time->getTimestamp();
    }

    /** The backup name that numberOf() gave this number for. */
    public static function nameOfNumber(int $number): string
    {
        return gmdate(self::NAME_FORMAT, $number);
    }

    /** True only when the backup was checked and nothing was wrong. */
    public function isVerified(): bool
    {
        return $this->checkedAt !== null && $this->problems === [];
    }

    /** One of VERIFIED, FAILED or NOT_CHECKED. */
    public function statusWord(): string
    {
        if ($this->checkedAt === null) {
            return self::NOT_CHECKED;
        }

        return $this->problems === [] ? self::VERIFIED : self::FAILED;
    }
}
