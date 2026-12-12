<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

/**
 * Where a request for a higher stage stands. The values are stored in
 * stage_requests.status. Only an open request can change; the other four
 * are final.
 */
enum RequestStatus: string
{
    case Open = 'open';
    case Approved = 'approved';
    case Declined = 'declined';
    /** Taken back by the member who asked (DECISIONS D92). */
    case Withdrawn = 'withdrawn';
    /** Ended by the site because it could no longer be decided, for example the plant was placed by hand (D106). */
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open      => 'Open',
            self::Approved  => 'Approved',
            self::Declined  => 'Declined',
            self::Withdrawn => 'Withdrawn',
            self::Closed    => 'Closed',
        };
    }
}
