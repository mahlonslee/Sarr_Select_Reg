<?php

declare(strict_types=1);

namespace SarrSelectReg\Settings;

/**
 * What kind of value a setting holds, which decides how it is checked,
 * stored and drawn on the settings page.
 */
enum SettingKind
{
    /** A whole number between the setting's lowest() and highest(). */
    case WholeNumber;

    /** Yes or no; stored as 1 or 0. */
    case YesNo;

    /** One line of text. */
    case Text;
}
