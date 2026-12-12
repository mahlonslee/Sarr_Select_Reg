<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;

/**
 * Votes of interest in a plant (D88).
 *
 *   /plants/{code}/vote   give a vote (vote=1) or take it back (vote=0); POST only, signed-in members
 *
 * The rules live in PlantVoteService. The button is on the plant's page.
 */
final class PlantVoteController extends Controller
{
    /** @param array<string, string> $params */
    public function vote(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $plant = $this->plantFrom($params);

        $voted = $this->app->plantVoteService()->set($user, $plant->id, $request->post('vote') === '1');
        $this->flash()->success($voted ? 'Your interest in this plant is counted.' : 'Your vote was taken back.');

        return $this->redirect($plant->path());
    }
}
