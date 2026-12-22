<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * The ICPS designation of a plant (D100–D103, D115).
 *
 *   /plants/{code}/icps           the designation as it is; for an Admin the forms that set, change
 *                                 and clear it; for a Moderator the form that suggests a change
 *   /plants/{code}/icps           set, change or clear it (POST, Admins)
 *   /plants/{code}/icps/suggest   suggest a change, for an Admin to decide (POST, Moderators)
 *
 * The rules live in IcpsService, Stages\IcpsSuggestionService and Stages\StageRules.
 */
final class IcpsController extends Controller
{
    /** What the forms send, when nothing has been typed yet. */
    private const EMPTY_INPUT = ['action' => '', 'icps_name' => '', 'icps_note' => '', 'stage' => '', 'reason' => ''];

    /** @param array<string, string> $params */
    public function form(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $plant = $this->plantFrom($params);

        // What is set now is offered for changing.
        return $this->page($user, $plant, ['icps_name' => (string) $plant->icpsName, 'icps_note' => (string) $plant->icpsNote] + self::EMPTY_INPUT, []);
    }

    /**
     * An Admin sets or changes the designation (action "set") or clears it
     * (action "clear").
     *
     * @param array<string, string> $params
     */
    public function save(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $plant = $this->plantFrom($params);
        $input = self::input($request);
        $service = $this->app->icpsService();

        try {
            if ($input['action'] === IcpsService::CLEAR) {
                $changed = $service->clear($user, $plant->id, $input['stage'], $input['reason']);
                $this->flash()->success("The ICPS designation of {$changed->code()} is cleared. It is now: {$changed->stage->label()}.");
            } else {
                $changed = $service->set($user, $plant->id, $input['icps_name'], $input['icps_note']);
                $this->flash()->success("{$changed->code()} has the ICPS designation and is a {$changed->stage->label()}.");
            }
        } catch (ValidationException $error) {
            return $this->page($user, $plant, $input, $error->errors(), 422);
        }

        return $this->redirect($plant->path());
    }

    /** @param array<string, string> $params */
    public function suggest(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $plant = $this->plantFrom($params);
        $input = self::input($request);

        try {
            $made = $this->app->icpsSuggestionService()->suggest(
                $user,
                $plant->id,
                $input['action'],
                $input['icps_name'],
                $input['icps_note'],
                $input['reason']
            );
        } catch (ValidationException $error) {
            return $this->page($user, $plant, $input, $error->errors(), 422);
        }
        $this->flash()->success("Your suggestion for {$plant->code()} is open for an Admin to decide.");

        return $this->redirect($made->path());
    }

    /**
     * The page: an Admin's forms, or a Moderator's. Anyone else has no
     * business here; the designation itself is shown on the plant's page.
     *
     * @param array{action: string, icps_name: string, icps_note: string, stage: string, reason: string} $input
     * @param array<string, string>                                                                         $errors
     */
    private function page(User $user, Plant $plant, array $input, array $errors, int $status = 200): Response
    {
        $canSet = $this->app->icpsService()->canSet($user);
        $suggestions = $this->app->icpsSuggestionService();
        if (!$canSet && !$suggestions->canSuggest($user)) {
            throw HttpException::forbidden('Only an Admin changes the ICPS designation, and only a Moderator suggests a change.')
                ->withBackLink($plant->path(), $plant->code());
        }

        return $this->render('plants/icps', [
            'plant'          => $plant,
            'canSet'         => $canSet,
            // For a Moderator: why no suggestion can be made now, or null.
            'blocker'        => $canSet ? null : $suggestions->blocker($plant),
            'openSuggestion' => $suggestions->open($plant),
            'old'            => $input,
            'errors'         => $errors,
        ], "ICPS designation: {$plant->code()}", $status);
    }

    /** @return array{action: string, icps_name: string, icps_note: string, stage: string, reason: string} */
    private static function input(Request $request): array
    {
        $input = [];
        foreach (array_keys(self::EMPTY_INPUT) as $field) {
            $input[$field] = $request->post($field);
        }

        return $input;
    }
}
