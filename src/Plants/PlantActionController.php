<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;

/**
 * The one-button actions on a plant's page (POST only). Each one comes back
 * to a plant page, with what happened, or the problem, as a message there.
 *
 *   /plants/{code}/stage           move to another stage by hand (who and where: Stages\StageRules)
 *   /plants/{code}/parents         link a parent to its plant record (whoever added it, Moderators, Admins)
 *   /plants/{code}/remove          remove the record (Moderators and Admins)
 *   /plants/{code}/restore         bring a removed record back (Moderators and Admins)
 *   /plants/{code}/merge           merge it into another record of the same plant (Moderators and Admins)
 *
 * The rules live in PlantStageService, ParentLinkService and PlantRemovalService.
 */
final class PlantActionController extends Controller
{
    /**
     * Move a plant to another stage by hand. A problem (most often a missing
     * note) is shown as a message on the plant page.
     *
     * @param array<string, string> $params
     */
    public function changeStage(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $plant = $this->plantFrom($params);

        try {
            $changed = $this->app->plantStageService()->change($user, $plant->id, $request->post('stage'), $request->post('note'));
            $this->flash()->success("{$changed->code()} is now: {$changed->stage->label()}.");
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($plant->path());
    }

    /**
     * Link one parent of a plant entered directly to that parent's plant
     * record, or remove the link (an empty box).
     *
     * @param array<string, string> $params
     */
    public function linkParent(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $plant = $this->plantFrom($params);

        try {
            $parent = $this->app->parentLinkService()->setPlantParent($user, $plant->id, $request->post('side'), $request->post('plant_code'), $request->post('reason'));
            $this->flash()->success($parent === null ? 'Saved: that parent has no plant record linked.' : "Linked the parent to {$parent->code()}.");
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($plant->path());
    }

    /** @param array<string, string> $params */
    public function remove(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $plant = $this->plantFrom($params);

        try {
            $this->app->plantRemovalService()->remove($user, $plant->id, $request->post('reason'));
            $this->flash()->success("Removed {$plant->code()}. It is hidden from the lists; this page lets a Moderator restore it.");
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($plant->path());
    }

    /** @param array<string, string> $params */
    public function restore(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $plant = $this->plantFrom($params);

        try {
            $this->app->plantRemovalService()->restore($user, $plant->id);
            $this->flash()->success("Restored {$plant->code()}.");
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($plant->path());
    }

    /** @param array<string, string> $params */
    public function merge(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $plant = $this->plantFrom($params);

        try {
            $kept = $this->app->plantRemovalService()->merge($user, $plant->id, $request->post('into_code'), $request->post('reason'));
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));

            return $this->redirect($plant->path());
        }

        $this->flash()->success("Merged {$plant->code()} into {$kept->code()}. {$plant->code()} now forwards here.");

        return $this->redirect($kept->path());
    }
}
