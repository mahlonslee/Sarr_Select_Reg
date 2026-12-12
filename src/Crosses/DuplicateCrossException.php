<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

/**
 * Thrown when someone tries to record a Directional Cross that is already
 * recorded. It carries the existing cross, so the form can link to it.
 */
final class DuplicateCrossException extends \RuntimeException
{
    public function __construct(public readonly DirectionalCross $existing)
    {
        parent::__construct("This cross is already recorded as {$existing->code()}.");
    }
}
