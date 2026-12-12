<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

/**
 * The kinds of record a photo can be attached to (DECISIONS D47). Directional
 * Crosses and Seed Crosses are not among them, on purpose.
 *
 * The values are stored in photos.entity_type.
 */
enum PhotoSubject: string
{
    case GrowerCopy = 'grower_copy';
    case Report = 'report';
    case Growout = 'growout';
}
