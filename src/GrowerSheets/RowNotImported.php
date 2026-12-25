<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

/**
 * A row the site's own rules refused while the import was being made. The
 * whole import is undone; the message names the row and says why.
 */
final class RowNotImported extends \RuntimeException
{
}
