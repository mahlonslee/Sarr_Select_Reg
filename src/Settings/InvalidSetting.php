<?php

declare(strict_types=1);

namespace SarrSelectReg\Settings;

/**
 * A value that a setting does not allow. The message is written for the
 * person who typed it and is shown beside the field.
 */
final class InvalidSetting extends \InvalidArgumentException
{
}
