<?php

declare(strict_types=1);

namespace SarrSelectReg\Settings;

/**
 * The settings an Admin can change on Admin > Settings: the whole list, and
 * for each one its name, its help text, its kind and its limits.
 *
 * The value of a case is the setting's key, which is also where its default
 * lives in config/config.php ('app.name' is ['app']['name']). Every other
 * setting of the site stays in the config files only.
 *
 * To add a setting: add a case with the next free number, describe it in
 * each method below, give it a default in config/config.php, and read it
 * through Settings (App::settings()), never from the config.
 */
enum Setting: string
{
    case SiteName = 'app.name';
    case EvidenceCollections = 'evidence.cultivar.collections';
    case EvidenceReportGrowers = 'evidence.cultivar.report_growers';
    case EvidencePhotos = 'evidence.cultivar.photos';
    case ModeratorApprovals = 'review.registered_cultivar.moderator_approvals';
    case AdminAlone = 'review.registered_cultivar.admin_alone';
    case ApproveNewAccounts = 'accounts.approve_new';
    case RegisteredCollections = 'evidence.registered_cultivar.collections';
    case RegisteredReportGrowers = 'evidence.registered_cultivar.report_growers';
    case RegisteredPhotos = 'evidence.registered_cultivar.photos';
    case AdminContact = 'app.admin_contact';
    case MembersMayImport = 'import.open_to_members';

    /** The longest site name, in characters: it has to fit the page header and a browser tab. */
    public const SITE_NAME_MAX_LENGTH = 80;

    /** The longest "How to reach an Admin" text, in characters: a sentence or two (D192). */
    public const ADMIN_CONTACT_MAX_LENGTH = 300;

    /** The highest number a guideline, for Cultivar or Registered Cultivar, can ask for. */
    public const GUIDELINE_MAX = 999;

    /**
     * The number this setting is logged under: the change log needs a number
     * for every record, and the settings table has none. A number is never
     * changed or given to another setting, or old log entries would be shown
     * under the wrong name.
     */
    public function number(): int
    {
        return match ($this) {
            self::SiteName              => 1,
            self::EvidenceCollections   => 2,
            self::EvidenceReportGrowers => 3,
            self::EvidencePhotos        => 4,
            self::ModeratorApprovals    => 5,
            self::AdminAlone            => 6,
            self::ApproveNewAccounts    => 7,
            self::RegisteredCollections   => 8,
            self::RegisteredReportGrowers => 9,
            self::RegisteredPhotos        => 10,
            self::AdminContact            => 11,
            self::MembersMayImport        => 12,
        };
    }

    /** The setting logged under this number, or null when there is none. */
    public static function fromNumber(int $number): ?self
    {
        foreach (self::cases() as $setting) {
            if ($setting->number() === $number) {
                return $setting;
            }
        }

        return null;
    }

    public function label(): string
    {
        return match ($this) {
            self::SiteName              => 'Site name',
            self::EvidenceCollections   => 'Collections that hold the plant',
            self::EvidenceReportGrowers => 'Growers with a public grow report',
            self::EvidencePhotos        => 'Public photos',
            self::ModeratorApprovals    => 'Moderators who must approve',
            self::AdminAlone            => 'An Admin can approve alone',
            self::ApproveNewAccounts    => 'New accounts wait for an Admin\'s approval',
            // The same three as for a Cultivar, named apart: the change log shows a setting by its label alone.
            self::RegisteredCollections   => 'Collections that hold the plant, for Registered Cultivar',
            self::RegisteredReportGrowers => 'Growers with a public grow report, for Registered Cultivar',
            self::RegisteredPhotos        => 'Public photos, for Registered Cultivar',
            self::AdminContact            => 'How to reach an Admin',
            self::MembersMayImport        => 'Members may import a spreadsheet',
        };
    }

    /** One or two sentences under the label, saying what the setting does. */
    public function help(): string
    {
        return match ($this) {
            self::SiteName => 'Shown in the header and the footer of every page, on the Home page and in the browser tab.',
            self::EvidenceCollections, self::RegisteredCollections => 'The guideline reads "Held in at least this many collections".',
            self::EvidenceReportGrowers, self::RegisteredReportGrowers => 'The guideline reads "Public grow reports from at least this many growers".',
            self::EvidencePhotos, self::RegisteredPhotos => 'The guideline reads "At least this many public photos".',
            self::ModeratorApprovals => 'With two, the first Moderator approves and a second, different Moderator confirms.',
            self::AdminAlone => 'When not, an Admin\'s approval counts as one Moderator\'s.',
            self::ApproveNewAccounts => 'With Yes, someone who registers cannot sign in until an Admin approves the account on Admin > Users. With No, they are signed in at once.',
            self::AdminContact => 'Shown to everyone on the Privacy page, for questions and for asking to close an account. Plain text, no links; '
                . 'anything you write here is public, so put an email address only if it may be seen by anyone.',
            self::MembersMayImport => 'With Yes, every member sees "Import a spreadsheet" on My collection and can add their own plants from a file. With No, only Admins can.',
        };
    }

    public function kind(): SettingKind
    {
        return match ($this) {
            self::SiteName, self::AdminContact => SettingKind::Text,
            self::AdminAlone, self::ApproveNewAccounts, self::MembersMayImport => SettingKind::YesNo,
            default => SettingKind::WholeNumber,
        };
    }

    /** The lowest whole number allowed. Only for a WholeNumber setting. */
    public function lowest(): int
    {
        return 1;
    }

    /**
     * The highest whole number allowed. Only for a WholeNumber setting. Two
     * Moderators is the most: a request keeps one first approval (D86).
     */
    public function highest(): int
    {
        return $this === self::ModeratorApprovals ? 2 : self::GUIDELINE_MAX;
    }

    /**
     * The guideline this one may not be set below, or null when there is
     * none: a Registered Cultivar never needs less than a Cultivar does.
     * SettingsAdminService checks it.
     */
    public function notBelow(): ?self
    {
        return match ($this) {
            self::RegisteredCollections   => self::EvidenceCollections,
            self::RegisteredReportGrowers => self::EvidenceReportGrowers,
            self::RegisteredPhotos        => self::EvidencePhotos,
            default                       => null,
        };
    }

    /**
     * The answers offered as a dropdown, by the text the form sends; empty
     * for a setting that is typed into a box.
     *
     * @return array<int|string, string> PHP turns the key '1' into the number 1, so compare a key as text
     */
    public function choices(): array
    {
        return match ($this) {
            self::ModeratorApprovals => ['1' => 'One Moderator', '2' => 'Two different Moderators'],
            self::AdminAlone, self::ApproveNewAccounts, self::MembersMayImport => ['1' => 'Yes', '0' => 'No'],
            default => [],
        };
    }

    /**
     * The value used when the config files name none: the same as in
     * config/config.php (D84, D86, D147, D184, D235).
     */
    public function builtIn(): int|bool|string
    {
        return match ($this) {
            self::SiteName              => 'Sarracenia Selection & Registry',
            self::EvidenceCollections   => 3,
            self::EvidenceReportGrowers => 2,
            self::EvidencePhotos        => 3,
            self::ModeratorApprovals    => 2,
            self::AdminAlone            => true,
            // On since the security review (D202); D147 had it off.
            self::ApproveNewAccounts    => true,
            self::RegisteredCollections   => 10,
            self::RegisteredReportGrowers => 5,
            self::RegisteredPhotos        => 10,
            // No address: the owner gives none (D192); the Admins put the real way here.
            self::AdminContact            => 'Ask any Moderator or Admin of the registry.',
            // Off until the owner opens it (D235).
            self::MembersMayImport        => false,
        };
    }

    /** The most characters a Text setting may hold. Only for a Text setting. */
    public function maxLength(): int
    {
        return $this === self::AdminContact ? self::ADMIN_CONTACT_MAX_LENGTH : self::SITE_NAME_MAX_LENGTH;
    }

    /**
     * Read a value as typed into the form, or as kept in the settings table.
     *
     * @throws InvalidSetting when it is not an allowed value; the message can be shown beside the field
     */
    public function read(string $text): int|bool|string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return match ($this->kind()) {
            SettingKind::WholeNumber => $this->readWholeNumber($text),
            SettingKind::YesNo       => match ($text) {
                '1'     => true,
                '0'     => false,
                default => throw new InvalidSetting('Choose Yes or No.'),
            },
            SettingKind::Text        => $this->readText($text),
        };
    }

    /**
     * A value from the config files, brought to this setting's kind. A number
     * outside the limits is brought inside them and an empty text takes the
     * built-in value, so a mistake in a file cannot give the site a value the
     * page itself would refuse.
     */
    public function fromConfig(mixed $value): int|bool|string
    {
        if ($value === null || is_array($value)) {
            return $this->builtIn();
        }

        return match ($this->kind()) {
            SettingKind::WholeNumber => max($this->lowest(), min($this->highest(), (int) $value)),
            SettingKind::YesNo       => (bool) $value,
            SettingKind::Text        => trim((string) $value) === '' ? $this->builtIn() : trim((string) $value),
        };
    }

    /** The value as the settings table and a form field hold it: '3', '1' or '0', or the text. */
    public function toText(int|bool|string $value): string
    {
        return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }

    /** The value as a person reads it, for the page and the change log: '3', 'Yes', 'Two different Moderators'. */
    public function inWords(int|bool|string $value): string
    {
        return $this->choices()[$this->toText($value)] ?? $this->toText($value);
    }

    private function readWholeNumber(string $text): int
    {
        $range = "from {$this->lowest()} to {$this->highest()}";
        // Digits only, and few enough to be a number PHP can hold.
        if (preg_match('/\A\d{1,9}\z/', $text) !== 1) {
            throw new InvalidSetting("Enter a whole number $range.");
        }
        $number = (int) $text;
        if ($number < $this->lowest() || $number > $this->highest()) {
            throw new InvalidSetting("Enter a whole number $range.");
        }

        return $number;
    }

    private function readText(string $text): string
    {
        if ($text === '') {
            throw new InvalidSetting($this === self::SiteName
                ? 'Enter a name; it cannot be empty.'
                : 'Enter some text; it cannot be empty. "Back to the default" restores the built-in text.');
        }
        if (mb_strlen($text) > $this->maxLength()) {
            throw new InvalidSetting('Use at most ' . $this->maxLength() . ' characters.');
        }

        return $text;
    }
}
