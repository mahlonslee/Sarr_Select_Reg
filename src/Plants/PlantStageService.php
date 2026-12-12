<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Stages\RequestCloser;
use SarrSelectReg\Stages\StageRequest;
use SarrSelectReg\Stages\StageRules;
use SarrSelectReg\Users\User;

/**
 * Moves a plant between stages by hand (DECISIONS D26, D79, D80, D89):
 *
 * - Who may move it where is decided by Stages\StageRules, for a person who
 *   may change the plant at all (PlantService::canEdit()).
 * - A note saying why is always required. For a Moderator or Admin it is
 *   the reason they must give on someone else's record (D61).
 * - From Cultivar upward the plant needs a name no other plant at Cultivar
 *   or above has, holding its clone name (CultivarNameRule, D105, D117, D166).
 * - The name follows the stage: every stage written here rewrites it, with
 *   the clone name in quotation marks from Cultivar upward (writeStage()).
 * - A move by hand closes the plant's open request, which could no longer be
 *   decided: "Placed directly by <name>" (D106).
 * - Every change is kept in the stage history and in the change log. A change
 *   that came from an approved request keeps the request's id (D113).
 */
final class PlantStageService
{
    private const ENTITY = 'plant';

    public const NOTE_MAX = 500;

    public function __construct(
        private readonly Database $db,
        private readonly PlantRepository $plants,
        private readonly StageHistoryRepository $history,
        private readonly PlantService $plantService,
        private readonly CultivarNameRule $nameRule,
        private readonly RequestCloser $requestCloser,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Move a plant to another stage by hand. The plant is read again inside the
     * transaction, so two people changing it at the same moment cannot both
     * succeed from the same starting stage.
     *
     * @param string $toStage a Stage value as submitted, e.g. 'select'
     * @throws ValidationException|HttpException
     */
    public function change(User $actor, int $plantId, string $toStage, string $note): Plant
    {
        $this->plantService->guardEditable($actor, $this->existing($plantId));

        $to = Stage::tryFrom($toStage);
        if ($to === null) {
            throw new ValidationException(['stage' => 'Choose the stage to move the plant to.']);
        }

        // One line of text: runs of spaces and line breaks become a single space.
        $note = Text::oneLine($note);
        if ($note === '') {
            throw new ValidationException(['note' => 'Add a note saying why the stage is changing.']);
        }
        if (mb_strlen($note) > self::NOTE_MAX) {
            throw new ValidationException(['note' => 'The note can be at most ' . self::NOTE_MAX . ' characters.']);
        }

        $this->db->transaction(function () use ($actor, $plantId, $to, $note): void {
            $plant = $this->existing($plantId);
            // Again, on the row as it is now: it may have been removed a moment ago.
            $this->plantService->guardEditable($actor, $plant);
            $from = $plant->stage;
            if ($from === $to) {
                throw new ValidationException(['stage' => "{$plant->code()} is already {$to->label()}."]);
            }
            if (!StageRules::allows($actor, $plant, $to)) {
                throw new ValidationException(['stage' => self::refusal($actor, $plant, $to)]);
            }
            $nameProblem = $this->nameRule->problemFor($plant, $to);
            if ($nameProblem !== null) {
                throw new ValidationException(['stage' => $nameProblem]);
            }

            $this->writeStage($actor, $plant, $to);
            $this->history->add($plant->id, $from, $to, $note, $actor->id);
            $this->changeLog->record($actor->id, 'stage', self::ENTITY, $plant->id, 'stage', $from->value, $to->value, $note);
            // A request starts from one stage (D104), so an open one cannot be decided any more.
            $this->requestCloser->stageRequestOf($plant->id, $actor->id, 'Placed directly by ' . $actor->displayName);
        });

        return $this->existing($plantId);
    }

    /**
     * Move a plant because its request was approved. Only
     * Stages\StageRequestService calls this, inside its transaction, after
     * checking who may decide, that the plant still has the stage the request
     * started from, and the name rule. The stage history entry keeps the
     * request's id; the reviewer's note is on the request itself.
     */
    public function moveByRequest(User $reviewer, Plant $plant, StageRequest $request): void
    {
        $note = "Request {$request->id} approved";
        $this->writeStage($reviewer, $plant, $request->to);
        $this->history->add($plant->id, $plant->stage, $request->to, $note, $reviewer->id, $request->id);
        $this->changeLog->record($reviewer->id, 'stage', self::ENTITY, $plant->id, 'stage', $plant->stage->value, $request->to->value, $note);
    }

    /**
     * Move a plant because its ICPS designation was set or cleared by hand
     * (D102, D115). Only IcpsService calls this, inside its transaction,
     * after checking who may and the name rule. StageRules is not asked:
     * the designation decides the stage here, not the ladder.
     */
    public function moveForIcps(User $admin, Plant $plant, Stage $to, string $note): void
    {
        $this->writeStage($admin, $plant, $to);
        $this->history->add($plant->id, $plant->stage, $to, $note, $admin->id);
        $this->changeLog->record($admin->id, 'stage', self::ENTITY, $plant->id, 'stage', $plant->stage->value, $to->value, $note);
    }

    /**
     * The stage change to mention on the plant page because the plant's
     * present stage, Cultivar or above, was reached without a request (D113):
     * its latest change, when that was made by hand. Null below Cultivar,
     * where every stage is set by hand, and when a request was approved.
     *
     * @param list<StageChange> $history the plant's stage changes, newest first
     */
    public function placedDirectly(Plant $plant, array $history): ?StageChange
    {
        $latest = $history[0] ?? null;
        $needsRequest = $plant->stage->rank() > StageRules::GROWER_TOP->rank();

        return $needsRequest && $latest !== null && $latest->requestId === null ? $latest : null;
    }

    /**
     * The stages this person may move the plant to by hand, lowest first;
     * empty for a visitor, for someone who may not change the plant, and
     * when the rules leave them no move.
     *
     * @return list<Stage>
     */
    public function targets(?User $user, Plant $plant): array
    {
        return $user !== null && $this->plantService->canEdit($user, $plant) ? StageRules::targets($user, $plant) : [];
    }

    /**
     * Give the plant its new stage, and the name that stage gives it
     * (PlantName::forStage(), D166): the clone name in single quotation marks
     * at Cultivar, double at Registered Cultivar, none below. Runs inside the
     * caller's transaction, so stage and name never disagree. The name is not
     * logged as a change of its own: nobody changed it, the stage line says why.
     */
    private function writeStage(User $actor, Plant $plant, Stage $to): void
    {
        $name = PlantName::forStage(PlantName::plain($plant->name), $plant->cloneName, $to, $plant->nameIsFromParts);
        $this->plants->update($plant->id, ['stage' => $to->value, 'name' => $name], $actor->id);
    }

    /** Why the rules refuse this move, in words for the person who tried it. */
    private static function refusal(User $actor, Plant $plant, Stage $to): string
    {
        if ($plant->icpsRegistered) {
            return "{$plant->code()} has the ICPS designation, so it stays a {$plant->stage->label()}. An Admin clears the designation first.";
        }
        $move = "{$plant->code()} cannot be moved from {$plant->stage->label()} to {$to->label()} here.";
        if ($actor->canModerate()) {
            return $move . ' A Moderator places someone else\'s plant at any stage up to '
                . StageRules::MODERATOR_TOP->label() . '; beyond that, and for a plant you added yourself, an Admin decides.';
        }

        return $move . ' The person who added a plant moves it one stage at a time, as far as '
            . StageRules::GROWER_TOP->label() . '. The stages above that need review.';
    }

    /**
     * A plant's stage changes, newest first.
     *
     * @return list<StageChange>
     */
    public function history(Plant $plant): array
    {
        return $this->history->forPlant($plant->id);
    }

    private function existing(int $id): Plant
    {
        return $this->plants->find($id) ?? throw HttpException::notFound('That plant does not exist.');
    }
}
