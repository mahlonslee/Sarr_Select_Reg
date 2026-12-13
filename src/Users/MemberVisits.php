<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

/**
 * When a member was last on the site, for the "new" tag on photos (D182,
 * Dan's answer to W3-15): a photo is new to a signed-in member when it was
 * added after their previous visit ended. A visitor has no visits, so a
 * visitor is shown no photo as new.
 *
 * A visit is a run of page openings with no gap longer than VISIT_GAP. Each
 * page a member opens is recorded (record(), called once a request by
 * Core\App::handle()); to keep most page openings from writing to the
 * database, the time is moved on only when it is WRITE_EVERY seconds old,
 * so the end of a visit is known to within that many seconds.
 *
 * The times are UTC, 'YYYY-MM-DD HH:MM:SS' (Core\Clock::now()), and so
 * compare correctly as text.
 */
final class MemberVisits
{
    /** Seconds without a page opened after which the next page starts a new visit. */
    public const VISIT_GAP = 3600;

    /** Seconds between writes of the time a member was last seen. */
    public const WRITE_EVERY = 300;

    public function __construct(private readonly MemberVisitRepository $visits)
    {
    }

    /** The member opened a page at $now. */
    public function record(int $userId, string $now): void
    {
        $row = $this->visits->find($userId);
        if ($row === null) {
            $this->visits->create($userId, $now);

            return;
        }

        $gap = self::seconds($now) - self::seconds($row['last_seen_at']);
        if ($gap > self::VISIT_GAP) {
            $this->visits->startVisit($userId, $now, $row['last_seen_at']);
        } elseif ($gap >= self::WRITE_EVERY) {
            $this->visits->touch($userId, $now);
        }
    }

    /**
     * The time after which a photo is new to the member: the end of their
     * previous visit. Null when they have had no previous visit, so nothing
     * is new to them yet. Only reads.
     */
    public function newSince(int $userId): ?string
    {
        return $this->visits->find($userId)['previous_visit_at'] ?? null;
    }

    private static function seconds(string $utc): int
    {
        return (int) strtotime($utc . ' UTC');
    }
}
