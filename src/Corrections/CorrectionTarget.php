<?php

declare(strict_types=1);

namespace SarrSelectReg\Corrections;

use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\SeedCross;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\Plant;

/**
 * The kinds of record a correction can be suggested for: Plants and the
 * three cross levels, not collection records, reports or photos
 * (DECISIONS D162 (2a)).
 *
 * The values are stored in correction_suggestions.record_kind (migration
 * 0045) and are the same words as Audit\LoggedKind and Fields\RecordType use.
 */
enum CorrectionTarget: string
{
    case Plant = 'plant';
    case DirectionalCross = 'directional_cross';
    case SeedCross = 'seed_cross';
    case Growout = 'growout';

    public function label(): string
    {
        return match ($this) {
            self::Plant            => 'Plant',
            self::DirectionalCross => 'Directional Cross',
            self::SeedCross        => 'Seed Cross',
            self::Growout          => 'Growout',
        };
    }

    /** The kind of record whose custom fields this record has. */
    public function recordType(): RecordType
    {
        return RecordType::from($this->value);
    }

    /** The record's public ID: 'SARR-000017', 'DC-000003'. */
    public function codeOf(int $id): string
    {
        return RecordCode::format($this->codePrefix(), $id);
    }

    /** The address of the record's own page. */
    public function pathOf(int $id): string
    {
        return '/' . $this->pathPrefix() . '/' . $this->codeOf($id);
    }

    /** The address of the record's normal edit form. */
    public function editPathOf(int $id): string
    {
        return $this->pathOf($id) . '/edit';
    }

    /** The form used in web addresses: 'directional-cross'. */
    public function slug(): string
    {
        return str_replace('_', '-', $this->value);
    }

    /** The kind for a web-address slug, or null if there is none. */
    public static function fromSlug(string $slug): ?self
    {
        return self::tryFrom(str_replace('-', '_', $slug));
    }

    private function codePrefix(): string
    {
        return match ($this) {
            self::Plant            => Plant::CODE_PREFIX,
            self::DirectionalCross => DirectionalCross::CODE_PREFIX,
            self::SeedCross        => SeedCross::CODE_PREFIX,
            self::Growout          => Growout::CODE_PREFIX,
        };
    }

    /** The first part of the record pages' addresses (config/routes.php). */
    private function pathPrefix(): string
    {
        return match ($this) {
            self::Plant            => 'plants',
            self::DirectionalCross => 'crosses',
            self::SeedCross        => 'seed-crosses',
            self::Growout          => 'growouts',
        };
    }
}
