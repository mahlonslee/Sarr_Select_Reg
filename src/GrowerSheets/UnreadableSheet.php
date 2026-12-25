<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

/**
 * An uploaded file that cannot be used, with the reason in words for the
 * member. Shown beside the file box.
 */
final class UnreadableSheet extends \RuntimeException
{
}
