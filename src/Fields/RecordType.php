<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

/**
 * The kinds of record the owner can add custom fields to, in workflow order.
 *
 * Each kind also has BUILT-IN fields that are part of the site's structure
 * (IDs, links up the hierarchy, parents, stage, ...). Those come from
 * CLAUDE.md and the owner's decisions; they are listed by builtInFields()
 * so the Field Builder can show them, but they are not editable there.
 *
 * The values are stored in field_definitions.record_type.
 */
enum RecordType: string
{
    case DirectionalCross = 'directional_cross';
    case SeedCross = 'seed_cross';
    case Growout = 'growout';
    case Plant = 'plant';
    case GrowerCopy = 'grower_copy';
    case Report = 'report';

    public function label(): string
    {
        return match ($this) {
            self::DirectionalCross => 'Directional Cross',
            self::SeedCross        => 'Seed Cross',
            self::Growout          => 'Growout',
            self::Plant            => 'Individual Plant Record',
            self::GrowerCopy       => 'Collection record',
            self::Report           => 'Grow report / note',
        };
    }

    /** One sentence saying what this kind of record is. */
    public function description(): string
    {
        return match ($this) {
            self::DirectionalCross => 'The same pod parent clone crossed with the same pollen parent clone, in that direction, by anyone.',
            self::SeedCross        => "One person's specific cross. The same cross made again in another year is a new Seed Cross.",
            self::Growout          => 'One grower\'s stratification and germination of seed from a Seed Cross.',
            self::Plant            => 'One unique plant with a permanent SARR- ID, which moves through the stages.',
            self::GrowerCopy       => 'A grower holding a plant in their collection, including backup copies.',
            self::Report           => 'A dated note or seasonal grow report about a plant or a growout.',
        };
    }

    /** The form used in web addresses: 'directional-cross'. */
    public function slug(): string
    {
        return str_replace('_', '-', $this->value);
    }

    /** The record type for a web-address slug, or null if there is none. */
    public static function fromSlug(string $slug): ?self
    {
        return self::tryFrom(str_replace('-', '_', $slug));
    }

    /**
     * Fields the site itself provides for this kind of record.
     *
     * @return list<string>
     */
    public function builtInFields(): array
    {
        return match ($this) {
            self::DirectionalCross => [
                'ID (DC-000001)',
                'Pod parent: a plant record, or a typed name',
                'Pollen parent: a plant record, or a typed name',
                'Reciprocal cross (the B × A record, linked)',
                'Added by, and when',
            ],
            self::SeedCross => [
                'ID (SC-000001)',
                'Directional Cross it belongs to',
                'Made by (the person who made the cross)',
                'Cross date (year only is fine; can be approximate)',
                'Added by, and when',
            ],
            self::Growout => [
                'ID (GO-000001)',
                'Seed Cross it belongs to',
                'Grower (the person who stratified and germinated the seed)',
                'Added by, and when',
            ],
            self::Plant => [
                'ID (SARR-000001)',
                'Name (optional)',
                'Growout it was picked from (if any)',
                'Pod parent and pollen parent: from the cross, or typed for a direct entry',
                'Date picked out or acquired (optional; year only is fine)',
                'Stage: Individual Plant Record, Candidate, Select, Cultivar, Registered Cultivar',
                'Added by, and when',
            ],
            self::GrowerCopy => [
                'Plant',
                'Grower (the member who holds it)',
                'Date acquired (optional; year only is fine)',
                'Received from: a member, or a typed name (optional)',
                'Whether the holder\'s name is shown on the plant\'s page',
                'Growing, or no longer held (date and a short note)',
                'Clones listed in it, each with a label',
                'Added, and when',
            ],
            self::Report => [
                'What it is about (a collection record or a Growout)',
                'Label: Note or Grow report (custom fields show on grow reports only)',
                'Written by',
                'Date (year only is fine; can be approximate)',
                'Text',
                'Public, or private to the writer, Moderators and Admins',
            ],
        };
    }
}
