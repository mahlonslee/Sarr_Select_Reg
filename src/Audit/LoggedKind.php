<?php

declare(strict_types=1);

namespace SarrSelectReg\Audit;

use SarrSelectReg\Backups\Backup;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\SeedCross;
use SarrSelectReg\Cultivars\Cultivar;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Settings\Setting;
use SarrSelectReg\Users\User;

/**
 * The kinds of record the change log has entries about.
 *
 * The values are the words the services write to change_log.entity_type. A
 * service that starts logging a new kind adds a case here, so the change-log
 * pages can name it, link to it and say who may read its history
 * (tests/Audit/LoggedKindTest.php fails until it does).
 */
enum LoggedKind: string
{
    case DirectionalCross = 'directional_cross';
    case SeedCross = 'seed_cross';
    case Growout = 'growout';
    case Plant = 'plant';
    case Cultivar = 'cultivar';
    case GrowerCopy = 'grower_copy';
    case GrowerCopyClone = 'grower_copy_clone';
    case Report = 'report';
    case Photo = 'photo';
    case StageRequest = 'stage_request';
    case CorrectionSuggestion = 'correction_suggestion';
    case User = 'user';
    case FieldDefinition = 'field_definition';
    case OptionList = 'option_list';
    case OptionItem = 'option_item';
    case ClassificationName = 'classification_name';
    case Backup = 'backup';
    case Setting = 'setting';

    public function label(): string
    {
        return match ($this) {
            self::DirectionalCross => 'Directional Cross',
            self::SeedCross        => 'Seed Cross',
            self::Growout          => 'Growout',
            self::Plant            => 'Plant',
            self::Cultivar         => 'Cultivar',
            self::GrowerCopy       => 'Collection record',
            self::GrowerCopyClone  => 'Division of a collection record',
            self::Report           => 'Grow report or note',
            self::Photo            => 'Photo',
            self::StageRequest     => 'Request',
            self::CorrectionSuggestion => 'Suggested correction',
            self::User             => 'Member account',
            self::FieldDefinition  => 'Custom field',
            self::OptionList       => 'Dropdown list',
            self::OptionItem       => 'Choice in a dropdown list',
            self::ClassificationName => 'Other name of a species or hybrid',
            self::Backup           => 'Backup',
            self::Setting          => 'Setting',
        };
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

    /**
     * Is the history of this kind for Admins only? Member accounts are (their
     * entries hold email addresses), and so are the settings only Admins can
     * open: custom fields, dropdown lists and their choices, the
     * other names of species and hybrids, backups, and the
     * settings of the settings page.
     */
    public function isAdminOnly(): bool
    {
        return match ($this) {
            self::User, self::FieldDefinition, self::OptionList, self::OptionItem,
            self::ClassificationName, self::Backup, self::Setting => true,
            default => false,
        };
    }

    /**
     * May this person read the history of a record of this kind? Moderators
     * and Admins may; the Admin-only kinds are for Admins (D141).
     */
    public function historyIsOpenTo(?User $viewer): bool
    {
        if ($viewer === null) {
            return false;
        }

        return $viewer->isAdmin() || ($viewer->canModerate() && !$this->isAdminOnly());
    }

    /**
     * What to call one record of this kind when nothing better is known: its
     * public ID where it has one ('SARR-000017'), else the kind and its number.
     * A backup's number in the log is the time in its name, so it is named by
     * that name ('Backup 2026-12-08_151341'). A setting's number is the one
     * Setting::number() gives it, so it is named by its label ('Setting: Site name').
     */
    public function nameOf(int $id): string
    {
        return match ($this) {
            self::DirectionalCross => RecordCode::format(DirectionalCross::CODE_PREFIX, $id),
            self::SeedCross        => RecordCode::format(SeedCross::CODE_PREFIX, $id),
            self::Growout          => RecordCode::format(Growout::CODE_PREFIX, $id),
            self::Plant            => RecordCode::format(Plant::CODE_PREFIX, $id),
            self::Cultivar         => RecordCode::format(Cultivar::CODE_PREFIX, $id),
            self::Backup           => $this->label() . ' ' . Backup::nameOfNumber($id),
            self::Setting          => Setting::fromNumber($id) === null
                ? $this->label() . ' ' . $id
                : $this->label() . ': ' . Setting::fromNumber($id)->label(),
            default                => $this->label() . ' ' . $id,
        };
    }

    /**
     * The address of the record's own page, or null for a kind that has none
     * (a report and a division are shown on their grower copy's page, a
     * choice on its list's page, and a member account has no page). Every
     * backup is on the one Backups page, and every setting on the settings page.
     */
    public function pathOf(int $id): ?string
    {
        return match ($this) {
            self::DirectionalCross => '/crosses/' . $this->nameOf($id),
            self::SeedCross        => '/seed-crosses/' . $this->nameOf($id),
            self::Growout          => '/growouts/' . $this->nameOf($id),
            self::Plant            => '/plants/' . $this->nameOf($id),
            self::Cultivar         => '/cultivars/' . $this->nameOf($id),
            self::GrowerCopy       => '/copies/' . $id,
            self::Photo            => '/photos/' . $id . '/view',
            self::StageRequest     => '/requests/' . $id,
            self::CorrectionSuggestion => '/corrections/' . $id,
            self::FieldDefinition  => '/admin/field/' . $id,
            self::OptionList       => '/admin/lists/' . $id,
            // One page lists them all, and a removed one has no page of its own.
            self::ClassificationName => '/admin/classification-names',
            self::Backup           => '/admin/backups',
            self::Setting          => '/admin/settings',
            default                => null,
        };
    }

    /** The address of the page that lists every change to one record. */
    public function historyPathOf(int $id): string
    {
        return '/history/' . $this->slug() . '/' . $id;
    }
}
