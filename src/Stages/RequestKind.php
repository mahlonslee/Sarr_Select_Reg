<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

/**
 * What a request asks for. The values are stored in stage_requests.kind.
 *
 * - Stage: move the plant up a stage (DECISIONS D82).
 * - Icps: a Moderator's suggestion to set, change or clear the plant's ICPS
 *   designation, which an Admin decides (D100).
 *
 * A plant has at most one open request of each kind.
 */
enum RequestKind: string
{
    case Stage = 'stage';
    case Icps = 'icps';
}
