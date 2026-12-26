<?php

declare(strict_types=1);

namespace SarrSelectReg\Cultivars;

use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Crosses\ParentName;

/**
 * One cultivar record, as read from the database: a cultivar name with a
 * permanent CV- ID, what is published about it, and its ICPS registration.
 *
 * The plant that is the cultivar, and those only labelled as it, point here
 * from their own records (CultivarLink); CultivarRepository finds them.
 *
 * Read-only. Changes go through CultivarService and CultivarLinkService.
 */
final class Cultivar
{
    public const CODE_PREFIX = 'CV';

    public function __construct(
        public readonly int $id,
        /** The clone name, without quotation marks. */
        public readonly string $name,
        public readonly string $nameKey,
        public readonly bool $icpsRegistered,
        /** The name it is registered under with the ICPS, and where that is published. */
        public readonly ?string $icpsName,
        public readonly ?string $icpsNote,
        public readonly ?string $originator,
        public readonly ?string $publishedIn,
        public readonly ?PartialDate $publishedDate,
        public readonly ?string $note,
        public readonly int $createdBy,
        public readonly string $createdByName,
        public readonly string $createdAt,
        public readonly ?string $updatedByName,
        public readonly ?string $updatedAt
    ) {
    }

    /** @param array<string, mixed> $row from CultivarRepository (with the user names joined in) */
    public static function fromRow(array $row): self
    {
        $text = static fn (string $column): ?string => $row[$column] !== null ? (string) $row[$column] : null;

        return new self(
            (int) $row['id'],
            (string) $row['name'],
            (string) $row['name_key'],
            (bool) $row['icps_registered'],
            $text('icps_name'),
            $text('icps_note'),
            $text('originator'),
            $text('published_in'),
            $row['published_date'] === null ? null : PartialDate::fromStored((string) $row['published_date'], false),
            $text('note'),
            (int) $row['created_by'],
            (string) $row['created_by_name'],
            (string) $row['created_at'],
            $text('updated_by_name'),
            $text('updated_at')
        );
    }

    /** The permanent public ID, e.g. CV-000012. */
    public function code(): string
    {
        return RecordCode::format(self::CODE_PREFIX, $this->id);
    }

    /** The web address of this cultivar's page. */
    public function path(): string
    {
        return '/cultivars/' . $this->code();
    }

    /** The name as cultivar names are written: 'Adrian Slack' (D207). */
    public function quotedName(): string
    {
        return self::quoted($this->name);
    }

    public static function quoted(string $name): string
    {
        return "'" . $name . "'";
    }

    /** True when the ICPS has it under another name than its name here; marks and capitals do not count. */
    public function icpsNameDiffers(): bool
    {
        return $this->icpsName !== null && ParentName::key($this->icpsName) !== $this->nameKey;
    }

    /** Where and when the name was published, on one line; null when neither is recorded. */
    public function publication(): ?string
    {
        $parts = array_filter([$this->publishedIn, $this->publishedDate?->format()]);

        return $parts === [] ? null : implode(', ', $parts);
    }
}
