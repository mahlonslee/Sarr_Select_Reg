<?php

declare(strict_types=1);

namespace SarrSelectReg\Backups;

/**
 * A backup could not be made, found or read, for a reason the person asking
 * can act on. The message is written to be shown to them as it is.
 */
final class BackupException extends \RuntimeException
{
}
