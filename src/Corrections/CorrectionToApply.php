<?php

declare(strict_types=1);

namespace SarrSelectReg\Corrections;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Users\User;

/**
 * A suggested correction that a record's edit form was opened for
 * ("Make this change", `?suggestion=<id>`; DECISIONS D162 (5a)).
 *
 * The edit controller makes one with CorrectionService::toApply() and hands
 * it to the record's own service, whose update() calls markApplied() inside
 * its transaction when the form changed something. So the record and the
 * suggestion change together or not at all.
 *
 * Why an object and not the service itself: CorrectionService asks
 * CorrectionReader, which asks the four record services who may edit, so the
 * record services cannot be given CorrectionService when they are made. This
 * object carries it to them for one save only.
 */
final class CorrectionToApply
{
    public function __construct(
        private readonly CorrectionService $corrections,
        public readonly int $suggestionId
    ) {
    }

    /**
     * Mark the suggestion accepted, as made through the record's edit form.
     * Call it inside the record's transaction, after the change is saved.
     *
     * @throws HttpException when the suggestion is for another record, has ended, or this person may not decide it
     */
    public function markApplied(User $actor, CorrectionTarget $target, int $recordId): void
    {
        $this->corrections->markApplied($actor, $this->suggestionId, $target, $recordId);
    }
}
