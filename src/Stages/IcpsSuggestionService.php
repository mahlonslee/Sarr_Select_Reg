<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\CultivarNameRule;
use SarrSelectReg\Plants\IcpsService;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Users\User;

/**
 * A Moderator's suggestion to set, change or clear a plant's ICPS
 * designation (DECISIONS D100). Only an Admin makes the change, so the
 * suggestion is a request of kind Icps: it waits in the review queue, has
 * its page at /requests/{id}, and an Admin approves or declines it with a
 * note like any request (StageRequestService::decide(), which then calls
 * Plants\IcpsService::applySuggestion()). The Moderator can withdraw it.
 *
 * - Who may suggest is StageRules::canSuggestIcps().
 * - A reason is required. To set or change the designation the registered
 *   name is required too; where it is published is optional.
 * - A plant has one open suggestion at a time. It may have an open request
 *   for a stage beside it.
 */
final class IcpsSuggestionService
{
    private const ENTITY = 'stage_request';

    public function __construct(
        private readonly Database $db,
        private readonly PlantRepository $plants,
        private readonly StageRequestRepository $requests,
        private readonly EvidenceService $evidence,
        private readonly CultivarNameRule $nameRule,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Make a suggestion. The plant and its requests are read inside the
     * transaction, so two Moderators cannot both open one.
     *
     * @param string $action IcpsService::SET or IcpsService::CLEAR, as submitted
     * @param string $name   the registered name, for SET
     * @param string $note   where the registration is published, for SET; may be empty
     * @throws ValidationException|HttpException
     */
    public function suggest(User $actor, int $plantId, string $action, string $name, string $note, string $reason): StageRequest
    {
        if (!StageRules::canSuggestIcps($actor)) {
            throw HttpException::forbidden('Only a Moderator suggests a change to the ICPS designation; an Admin makes it.');
        }
        $reason = Text::manyLines($reason);
        $errors = [];
        if (!in_array($action, [IcpsService::SET, IcpsService::CLEAR], true)) {
            $errors['action'] = 'Choose what you suggest.';
        }
        if ($reason === '') {
            $errors['reason'] = 'Say why, and where an Admin can check it.';
        } elseif (mb_strlen($reason) > StageRequestService::REASON_MAX) {
            $errors['reason'] = 'This can be at most ' . StageRequestService::REASON_MAX . ' characters.';
        }
        $registered = [null, null];
        if ($action === IcpsService::SET) {
            try {
                $registered = IcpsService::validated($name, $note);
            } catch (ValidationException $error) {
                $errors += $error->errors();
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $id = $this->db->transaction(function () use ($actor, $plantId, $action, $registered, $reason): int {
            $plant = $this->plants->find($plantId) ?? throw HttpException::notFound('That plant does not exist.');
            $blocker = $this->blocker($plant);
            if ($blocker === null && $action === IcpsService::CLEAR && !$plant->icpsRegistered) {
                $blocker = "{$plant->code()} has no ICPS designation to clear.";
            }
            if ($blocker !== null) {
                throw new ValidationException(['form' => $blocker]);
            }

            $id = $this->requests->addIcps(
                $plant->id,
                $plant->stage,
                $action,
                $registered[0],
                $registered[1],
                $reason,
                $this->evidence->summary($plant),
                $actor->id
            );
            $this->changeLog->record($actor->id, 'create', self::ENTITY, $id, 'icps_action', null, $action, $plant->code());

            return $id;
        });

        return $this->requests->find($id) ?? throw HttpException::notFound('That request does not exist.');
    }

    /** May this person suggest a change? (StageRules::canSuggestIcps().) */
    public function canSuggest(?User $user): bool
    {
        return $user !== null && StageRules::canSuggestIcps($user);
    }

    /** Why nobody can make a suggestion for this plant right now, as a sentence for the page; null when one can be made. */
    public function blocker(Plant $plant): ?string
    {
        if ($plant->isRemoved()) {
            return "{$plant->code()} has been removed, so nothing can be suggested for it.";
        }
        if ($this->open($plant) !== null) {
            return "{$plant->code()} already has an open suggestion about its ICPS designation. A plant has one at a time.";
        }
        // The designation would make this plant a Registered Cultivar, which needs a name of its own (D105).
        // Said here, so a suggestion an Admin could only decline is never opened.
        if (!$plant->icpsRegistered && $plant->stage !== Stage::RegisteredCultivar) {
            $nameProblem = $this->nameRule->problemFor($plant, Stage::RegisteredCultivar);
            if ($nameProblem !== null) {
                return $nameProblem . ' The ICPS designation would make it a ' . Stage::RegisteredCultivar->label() . '.';
            }
        }

        return null;
    }

    /** The plant's open suggestion, if it has one. */
    public function open(Plant $plant): ?StageRequest
    {
        return $this->requests->openForPlant($plant->id, RequestKind::Icps);
    }
}
