<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;

/**
 * The Pedigree page of a plant (D236): /plants/{code}/pedigree, for everyone,
 * three generations or as many as ?generations= says, up to six.
 *
 * It repeats what the plants' own pages say, so it gives no PageMeta and
 * search engines leave it out.
 */
final class PedigreeController extends Controller
{
    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        $plant = $this->plantFrom($params);
        if ($plant->isRemoved()) {
            // Its record page says that it was removed, or forwards to the record it was merged into (D27).
            return $this->redirect($plant->path());
        }

        $generations = PedigreeReader::generationsFrom($request->query('generations'));
        $pedigree = $this->app->pedigreeReader()->of($plant, $generations);
        $ancestors = $pedigree->ancestors();
        $ancestorIds = array_map(static fn (Plant $ancestor): int => $ancestor->id, $ancestors);

        $user = $this->currentUser();
        $plants = $this->app->plantService();
        $editable = array_filter([$plant, ...$ancestors], static fn (Plant $shown): bool => $plants->canEdit($user, $shown));

        return $this->render('plants/pedigree', [
            'pedigree'    => $pedigree,
            'generations' => $generations,
            // What the line of each ancestor says beside its name: its class, and the names it is also known by.
            'makeups'     => $this->app->plantMakeupService()->ofPlants($ancestorIds),
            'otherNames'  => $this->app->plantOtherNameService()->ofPlants($ancestorIds),
            // Whoever may edit a plant is led to where its missing parents and links are entered.
            'editableIds' => array_values(array_map(static fn (Plant $shown): int => $shown->id, $editable)),
        ], 'Pedigree of ' . $plant->code() . ($plant->name !== null ? ' ' . $plant->name : ''));
    }
}
