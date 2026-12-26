<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\PageMeta;
use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ShowMore;
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Crosses\CrossSearch;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Photos\Photo;
use SarrSelectReg\Stages\StageRequest;

/**
 * Individual Plant Record pages that show plants.
 *
 *   /plants                        list with search and filters (stage, class, species, variety, trait), a page at a time (everyone)
 *   /plants/{code}                 one plant, e.g. /plants/SARR-000017 (everyone)
 *
 * Adding, picking out and changing a plant are in PlantFormController; the
 * one-button actions on a plant's page (stage, parents, remove, restore,
 * merge) in PlantActionController.
 */
final class PlantController extends Controller
{
    private const TYPE = RecordType::Plant;

    /** How many crosses, and how many plants, "Used as a parent" lists at first and adds with each "Show more" (D128). */
    private const CHILDREN_SHOWN = 20;

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $search = $this->app->plantSearch();
        // An unknown stage, class, species or trait in the address is ignored: the list is then not narrowed by it.
        $filter = $search->filterFrom(array_map(
            static fn (string $name): string => $request->query($name),
            array_combine(PlantListFilter::PARAMS, PlantListFilter::PARAMS)
        ));
        $query = $filter->query;
        $code = CrossSearch::codeIn($query);
        $missingCode = null;

        if ($code !== null) {
            // A record ID of any kind goes straight to the record, if it exists.
            $path = $this->app->crossSearch()->recordPath($code);
            if ($path !== null) {
                return $this->redirect($path);
            }
            $missingCode = $code;
        }

        // The plants that match, a page at a time. After an ID that does not exist these are the
        // plants whose ID contains its number (D171), under a line saying there is no such record.
        $found = $search->plantsListed($filter, Pagination::pageFrom($request->query('page')));

        return $this->render('plants/index', [
            'plants'      => $found['rows'],
            // Each listed plant's main photo, for the first column.
            'thumbs'      => $this->app->photoReader()->mainOfPlants(
                array_map(static fn (Plant $plant): int => $plant->id, $found['rows'])
            ),
            // Each parent's plant record's main photo, beside its name (D176).
            'parentThumbs' => $this->app->photoReader()->mainOfParents(array_combine(
                array_map(static fn (Plant $plant): int => $plant->id, $found['rows']),
                array_map(static fn (Plant $plant): array => $plant->parentPlantIds(), $found['rows'])
            )),
            'makeups'     => $found['makeups'],
            'makeupColumn' => $found['makeupColumn'],
            'traits'      => $found['traits'],
            'foundBy'     => $found['foundBy'],
            'pagination'  => $found['pagination'],
            'filter'      => $filter,
            'speciesList' => $search->speciesChoices(),
            'varietyList' => $search->varietyChoices(),
            // "Find by ancestry": straight to the species the search text names, if it names one (D205).
            'ancestry'    => $search->speciesNamedIn($filter),
            // Or to the plants a botanist's name in it means: "S. × moorei" (D228).
            'namedInSearch' => $search->otherNamesIn($filter),
            // The cultivar the search text names, whose record is another page (D249).
            'cultivar'    => $query === '' ? null : $this->app->cultivarReader()->called($query),
            'traitList'   => $search->traitChoices(),
            'missingCode' => $missingCode,
            'canAdd'      => $this->currentUser() !== null,
        ], 'Plants', 200, PageMeta::open(
            'The individual Sarracenia plants on record, from Individual Plant Record to Registered Cultivar.'
            . ' Search by name or record ID, or list one stage, class, species or trait.'
        ));
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        $plant = $this->plantFrom($params);
        if ($params['code'] !== $plant->code()) {
            // Typed as sarr-17 or SARR-0017: show the one standard address.
            return $this->redirect($plant->path());
        }

        $user = $this->currentUser();
        $removal = $this->app->plantRemovalService();
        if ($plant->isMerged()) {
            // A second record of a plant: its address forwards to the record that was kept (D27).
            $kept = $removal->forwardedTo($plant);
            $this->flash()->warning("{$plant->code()} was merged into {$kept->code()}.");

            return $this->redirect($kept->path());
        }
        if ($plant->isRemoved()) {
            return $this->render('plants/removed', [
                'plant'       => $plant,
                'canModerate' => $removal->canModerate($user),
                // Who removed it and why: signed-in members only; visitors see only that it was removed (D161 point 9).
                'showDetails' => $user !== null,
                // Moderators and Admins still see its photos (D71); for anyone else this is empty.
                'photos'      => $this->app->photoReader()->visibleTo($user, $this->app->photoRepository()->forPlant($plant->id)),
            ], $plant->code() . ' (removed)', 410);
        }

        $plantService = $this->app->plantService();
        $canEdit = $plantService->canEdit($user, $plant);
        $fieldValues = $this->app->fieldValueService();
        $stages = $this->app->plantStageService();
        $photos = $this->app->photoReader();
        $requests = $this->app->stageRequestReader();

        // The long sections show their first rows, and more when asked in the address (?photos=2).
        $batches = static fn (string $section): int => ShowMore::batchesFrom($request->query($section));
        $holders = $this->app->growerCopyReader()->holdersOf($plant, $user, $batches('holders'));
        $strip = $this->app->photoSectionReader()->topOfPlant($user, $plant->id, $batches('photos'));
        $reports = $this->app->reportReader()->latestForPlant($user, $plant->id, $batches('reports'));
        $crosses = $this->app->directionalCrossRepository();
        $plants = $this->app->plantRepository();
        $moreCrosses = new ShowMore('crosses', self::CHILDREN_SHOWN, $batches('crosses'), $crosses->countWithParentPlant($plant->id));
        $morePlants = new ShowMore('plants', self::CHILDREN_SHOWN, $batches('plants'), $plants->countOffspringOf($plant->id));
        $family = $this->app->plantFamily()->strip($plant, $batches('family'));

        return $this->render('plants/show', [
            'plant'        => $plant,
            'sameNamed'    => $plantService->sameNamed($plant),
            // "Also known as" under its name, and the other plants that go by one of its names (D227).
            'otherNames'   => $this->app->plantOtherNameService()->of($plant->id),
            'nameClashes'  => $this->app->plantOtherNameService()->clashesOf($plant),
            // Where this plant is recorded as a parent: the crosses, and its offspring (their own link or their cross's, D136).
            'childCrosses' => $crosses->withParentPlant($plant->id, $moreCrosses->limit()),
            'childPlants'  => $plants->offspringOf($plant->id, $morePlants->limit()),
            'moreCrosses'  => $moreCrosses,
            'morePlants'   => $morePlants,
            // What every "Show more" link on the page starts from: its address, with the other sections as they are.
            'moreLink'     => [
                'path'  => $plant->path(),
                'query' => ShowMore::query($holders['more'], $strip['more'], $reports['more'], $moreCrosses, $morePlants, $family['more']),
            ],
            'canModerate'  => $removal->canModerate($user),
            // The words of each "Received as" choice in the Collections table (an Admin list, D160 item 21).
            'receivedAs'   => $this->app->receivedAs(),
            // The plant records the parents are linked to, if any (a removed one is shown as removed, D35),
            // and their main photos as thumbnails, as on the cross pages (D173, D183).
            'podParentPlant'    => $podParentPlant = $this->linkedPlant($plant->podParentPlantId()),
            'pollenParentPlant' => $pollenParentPlant = $this->linkedPlant($plant->pollenParentPlantId()),
            'parentThumbs'      => $photos->mainOfPlants(array_values(array_filter(
                [$podParentPlant?->id, $pollenParentPlant?->id],
                static fn (?int $id): bool => $id !== null
            ))),
            // Its custom fields, sorted by the card that draws them (D159); private ones only for whoever may edit.
            'cardRows'     => PlantCards::sortRows($fieldValues->displayRows(self::TYPE, $fieldValues->load(self::TYPE, $plant->id), $canEdit)),
            // Its hybrid class and species shares (D159): the Makeup card and the class pill.
            'makeup'       => $makeup = $this->app->plantMakeupService()->of($plant->id),
            // The names others use for a hybrid of its two species (D228), on the Makeup card.
            'hybridNames'  => $this->app->classificationNameService()->all()->ofMakeup($makeup),
            // Its traits (D159): the Traits card and the trait pills.
            'traits'       => $this->app->plantTraitService()->of($plant->id),
            'canEdit'      => $canEdit,
            // The "Suggest a correction" link and the open suggestions this viewer may see (D162).
            'correctionLink' => $this->app->correctionReader()->linkFor($user, CorrectionTarget::Plant, $plant->id),
            // A Moderator or Admin linking a parent of someone else's plant gives a reason (D61).
            'needsReason'  => ModeratorReason::isNeeded($user, $plant->createdBy),
            'stageHistory' => $history = $stages->history($plant),
            // Said in one line when a stage that is normally asked for was reached without a request (D113).
            'placedDirectly' => $stages->placedDirectly($plant, $history),
            // The stages this viewer may move it to by hand (Stages\StageRules); empty for most.
            'stageTargets' => $stages->targets($user, $plant),
            // Requests for a higher stage (D90): the open one, the stage that can be asked for, and the earlier ones.
            'openRequest'   => $requests->open($plant),
            'requestTarget' => $requests->target($plant),
            // The ICPS designation (D100): a suggestion waiting for an Admin, and the link for those who set or suggest it.
            'icpsSuggestion' => $this->app->icpsSuggestionService()->open($plant),
            'icpsLink'      => match (true) {
                $this->app->icpsService()->canSet($user)               => 'ICPS designation',
                $this->app->icpsSuggestionService()->canSuggest($user) => 'Suggest an ICPS change',
                default                                                => null,
            },
            'pastRequests'  => array_values(array_filter(
                $requests->forPlant($plant),
                static fn (StageRequest $made): bool => !$made->isOpen()
            )),
            // What is on record about how widely it is grown and documented (D85), with the Cultivar guidelines (D84).
            'evidence'     => $this->app->evidenceService()->summary($plant),
            // Votes of interest (D88): how many, and whether this viewer may vote or has.
            'interest'     => $this->app->plantVoteService()->summary($user, $plant),
            // Who grows it: the number of collections and the holders who show their name (D40).
            'holders'      => $holders,
            'signedIn'     => $user !== null,
            // The notes and grow reports of its copies, as far as this viewer may read them (D44).
            'reports'      => $photos->withReportPhotos($user, $reports['items']),
            'moreReports'  => $reports['more'],
            // Its main photo (D48), and the photos of its copies and their reports this viewer may see.
            'mainPhoto'    => $mainPhoto = $photos->mainOfPlant($plant->id),
            // A pinned photo that not everyone may see any more is passed over, so compare.
            'mainPinned'   => $mainPhoto !== null && $mainPhoto->id === $plant->mainPhotoId,
            // The main photos of its first relatives (PlantFamily).
            'family'       => $family['items'],
            'moreFamily'   => $family['more'],
            'photos'       => $strip['items'],
            'morePhotos'   => $strip['more'],
            // The viewer's own copy, growing or ended, when they have one.
            'myCopy'       => $user === null ? null : $this->app->growerCopyRepository()->findFor($plant->id, $user->id),
        ], $plant->code() . ($plant->name !== null ? ' ' . $plant->name : ''), 200, self::metaOf($plant, $mainPhoto));
    }

    /**
     * What a plant's page tells search engines and link previews: its ID,
     * name, stage and parents, all of which every visitor reads on the page,
     * and its main photo, which is always one everyone may see
     * (PhotoReader::mainOfPlant()). Nothing about who holds it.
     */
    private static function metaOf(Plant $plant, ?Photo $mainPhoto): PageMeta
    {
        $sentence = $plant->code()
            . ($plant->name !== null ? " {$plant->name}" : '')
            . ", a Sarracenia on record as {$plant->stage->label()}"
            . ($plant->icpsRegistered ? ' (ICPS registered)' : '')
            . ($plant->parentsTitle() !== null ? ": {$plant->parentsTitle()}." : '.');

        return PageMeta::open($sentence, $mainPhoto?->path());
    }

    private function linkedPlant(?int $plantId): ?Plant
    {
        return $plantId === null ? null : $this->app->plantRepository()->find($plantId);
    }
}
