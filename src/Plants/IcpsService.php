<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\NameMarks;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\ParentName;
use SarrSelectReg\Cultivars\CultivarRepository;
use SarrSelectReg\Stages\RequestCloser;
use SarrSelectReg\Stages\StageRequest;
use SarrSelectReg\Stages\StageRules;
use SarrSelectReg\Users\User;

/**
 * The ICPS designation of a plant: registered as a cultivar with the
 * International Carnivorous Plant Society.
 *
 * - It is a designation beside the stage, not a stage (DECISIONS D101).
 * - It is kept on the plant's cultivar (D246), which every plant at Cultivar
 *   or above has. The designation of a cultivar that has no plant here is set
 *   on the cultivar's own page (Cultivars\CultivarService).
 * - Only an Admin sets, changes or clears it (StageRules::canSetIcps(),
 *   D100). A Moderator's suggestion is a request an Admin decides
 *   (Stages\IcpsSuggestionService); approving it ends in applySuggestion().
 * - Setting it makes the plant a Registered Cultivar at once, whatever its
 *   stage (D102). The plant needs a name no other plant at Cultivar or
 *   above has, as for every Registered Cultivar (CultivarNameRule, D105).
 * - While it is set nobody moves the plant from Registered Cultivar
 *   (StageRules::allows(), D115). The Admin who clears it chooses the stage.
 * - Setting or clearing it closes the plant's open requests: they were made
 *   for the plant as it was (RequestCloser).
 *
 * The registered name is kept beside the plant's own name and may equal it.
 */
final class IcpsService
{
    private const ENTITY = 'plant';
    private const CULTIVAR = 'cultivar';

    /** What a suggestion asks for, as the form sends it and stage_requests.icps_action keeps it. */
    public const SET = 'set';
    public const CLEAR = 'clear';

    /** The longest note saying where the registration is published, and the longest reason for clearing. */
    public const NOTE_MAX = 500;

    public function __construct(
        private readonly Database $db,
        private readonly PlantRepository $plants,
        private readonly PlantStageService $stages,
        private readonly CultivarNameRule $nameRule,
        private readonly RequestCloser $requestCloser,
        private readonly CultivarRepository $cultivars,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Set the designation, or change the name or publication of one that is
     * set. The plant becomes a Registered Cultivar if it is not one.
     *
     * @param string $name the name it is registered under
     * @param string $note where the registration is published; may be empty
     * @throws ValidationException|HttpException
     */
    public function set(User $actor, int $plantId, string $name, string $note): Plant
    {
        $this->guardAdmin($actor);
        [$name, $note] = self::validated($name, $note);

        $this->db->transaction(function () use ($actor, $plantId, $name, $note): void {
            $this->designate($actor, $this->usable($plantId), $name, $note, null);
        });

        return $this->existing($plantId);
    }

    /**
     * Clear the designation. The Admin chooses the stage the plant has
     * afterwards (D115) and says why.
     *
     * @param string $toStage a Stage value as submitted; Registered Cultivar leaves the stage as it is
     * @throws ValidationException|HttpException
     */
    public function clear(User $actor, int $plantId, string $toStage, string $reason): Plant
    {
        $this->guardAdmin($actor);
        $to = Stage::tryFrom($toStage);
        $reason = Text::oneLine($reason);
        $errors = [];
        if ($to === null) {
            $errors['stage'] = 'Choose the stage the plant has without the designation.';
        }
        if ($reason === '') {
            $errors['reason'] = 'Say why the designation is being cleared.';
        } elseif (mb_strlen($reason) > self::NOTE_MAX) {
            $errors['reason'] = 'The reason can be at most ' . self::NOTE_MAX . ' characters.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->db->transaction(function () use ($actor, $plantId, $to, $reason): void {
            $this->undesignate($actor, $this->usable($plantId), $to, $reason);
        });

        return $this->existing($plantId);
    }

    /**
     * Carry out a Moderator's suggestion an Admin has just approved. Only
     * Stages\StageRequestService calls this, inside its transaction, after
     * checking who may decide. A suggestion to clear leaves the plant a
     * Registered Cultivar; the Admin can move it afterwards.
     *
     * @throws ValidationException when the suggestion no longer fits the plant
     */
    public function applySuggestion(User $admin, Plant $plant, StageRequest $suggestion): void
    {
        if ($suggestion->icpsAction === self::CLEAR) {
            $this->undesignate($admin, $plant, Stage::RegisteredCultivar, "Request {$suggestion->id} approved");

            return;
        }
        [$name, $note] = self::validated((string) $suggestion->icpsName, (string) $suggestion->icpsNote);
        $this->designate($admin, $plant, $name, $note, $suggestion);
    }

    /** May this person set, change or clear the designation? (StageRules::canSetIcps().) */
    public function canSet(?User $user): bool
    {
        return $user !== null && StageRules::canSetIcps($user);
    }

    /**
     * The registered name and the note as they will be stored: one line
     * each, outer spaces removed.
     *
     * @return array{0: string, 1: ?string} the name, and the note or null when none was given
     * @throws ValidationException
     */
    public static function validated(string $name, string $note): array
    {
        // Typed quotation marks are taken out, as in every name (D166): the page shows the name after "registered as".
        $name = NameMarks::strip($name);
        $note = Text::oneLine($note);
        $errors = [];
        if ($name === '') {
            $errors['icps_name'] = 'Enter the name the plant is registered under with the ICPS.';
        } elseif (mb_strlen($name) > ParentName::MAX_LENGTH) {
            $errors['icps_name'] = 'The registered name can be at most ' . ParentName::MAX_LENGTH . ' characters.';
        }
        if (mb_strlen($note) > self::NOTE_MAX) {
            $errors['icps_note'] = 'This can be at most ' . self::NOTE_MAX . ' characters.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [$name, $note === '' ? null : $note];
    }

    /**
     * Inside a transaction: give the plant the designation, moving it to
     * Registered Cultivar when it is not there yet.
     *
     * @param StageRequest|null $suggestion the approved suggestion this comes from; null when the Admin does it by hand
     */
    private function designate(User $admin, Plant $plant, string $name, ?string $note, ?StageRequest $suggestion): void
    {
        $to = Stage::RegisteredCultivar;
        // One already a Registered Cultivar but without a cultivar is a record older than the name rule.
        if ($plant->stage !== $to || !$plant->isConfirmed()) {
            $nameProblem = $this->nameRule->problemFor($plant, $to);
            if ($nameProblem !== null) {
                throw new ValidationException(['form' => $nameProblem . ' The ICPS designation makes it a ' . $to->label() . '.']);
            }
            // The stage first: the database refuses the designation on a plant below Registered Cultivar.
            // Moving it also confirms it as the plant of its cultivar.
            if ($plant->stage === $to) {
                $this->stages->settleCultivar($admin, $plant->id);
            } elseif ($suggestion !== null) {
                $this->stages->moveByRequest($admin, $plant, $suggestion);
            } else {
                $this->stages->moveForIcps($admin, $plant, $to, 'ICPS designation set');
            }
        }

        $before = $this->write($admin, $plant, self::columns($name, $note));
        $this->changeLog->record($admin->id, 'icps_set', self::ENTITY, $plant->id, 'icps_name', $before, $name, $note);
        $this->requestCloser->forPlant($plant->id, $admin->id, RequestCloser::ICPS_SET);
    }

    /** Inside a transaction: take the designation away and move the plant to the stage chosen. */
    private function undesignate(User $admin, Plant $plant, Stage $to, string $reason): void
    {
        if (!$plant->icpsRegistered) {
            throw new ValidationException(['form' => "{$plant->code()} has no ICPS designation to clear."]);
        }

        // The designation first: while it is set the database keeps the plant a Registered Cultivar.
        $before = $this->write($admin, $plant, self::columns(null, null));
        $this->changeLog->record($admin->id, 'icps_clear', self::ENTITY, $plant->id, 'icps_name', $before, null, $reason);
        if ($to !== $plant->stage) {
            $this->stages->moveForIcps($admin, $plant, $to, 'ICPS designation cleared: ' . $reason);
        }
        $this->requestCloser->forPlant($plant->id, $admin->id, RequestCloser::ICPS_CLEARED);
    }

    /**
     * The columns of the cultivars table for a designation with this name, or
     * for none (a null name).
     *
     * @return array<string, int|string|null>
     */
    public static function columns(?string $name, ?string $note): array
    {
        return [
            'icps_registered' => $name === null ? 0 : 1,
            'icps_name'       => $name,
            'icps_name_key'   => $name === null ? null : ParentName::key($name),
            'icps_note'       => $note,
        ];
    }

    /**
     * Inside a transaction: write the designation on the cultivar of this
     * plant, and log it there too.
     *
     * @param array<string, int|string|null> $columns
     * @return string|null the registered name it had before
     */
    private function write(User $admin, Plant $plant, array $columns): ?string
    {
        $cultivarId = $this->existing($plant->id)->cultivarId ?? throw new \LogicException("{$plant->code()} has no cultivar.");
        $before = $this->cultivars->find($cultivarId)?->icpsName;
        $this->cultivars->update($cultivarId, $columns, $admin->id);
        $this->plants->update($plant->id, [], $admin->id); // the page's "last changed"
        $this->changeLog->record(
            $admin->id,
            $columns['icps_name'] === null ? 'icps_clear' : 'icps_set',
            self::CULTIVAR,
            $cultivarId,
            'icps_name',
            $before,
            $columns['icps_name'] === null ? null : (string) $columns['icps_name'],
            'with ' . $plant->code()
        );

        return $before;
    }

    private function guardAdmin(User $actor): void
    {
        if (!StageRules::canSetIcps($actor)) {
            throw HttpException::forbidden('Only an Admin sets, changes or clears the ICPS designation.');
        }
    }

    /** The plant, read inside the transaction; a removed record takes no designation. */
    private function usable(int $plantId): Plant
    {
        $plant = $this->existing($plantId);
        if ($plant->isRemoved()) {
            throw new ValidationException(['form' => "{$plant->code()} has been removed, so its ICPS designation cannot be changed."]);
        }

        return $plant;
    }

    private function existing(int $id): Plant
    {
        return $this->plants->find($id) ?? throw HttpException::notFound('That plant does not exist.');
    }
}
