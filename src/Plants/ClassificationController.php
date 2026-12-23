<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\PageMeta;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;

/**
 * Browse by classification (D194).
 *
 *   /classification   the plants counted at each level of the hierarchy,
 *                     class > species > variety > traits, each count a link
 *                     to the Plants list narrowed to it (everyone)
 *
 * What the tree holds and how it is counted is Plants\ClassificationReader.
 */
final class ClassificationController extends Controller
{
    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        return $this->render('plants/classification', [
            'tree' => $this->app->classificationReader()->tree(),
        ], 'Browse by classification', 200, PageMeta::open(
            'The Sarracenia plants on record by classification: Pure Species, Two-species hybrid and Complex Hybrid,'
            . ' then species, variety and traits, with how many plants stand at each.'
        ));
    }
}
