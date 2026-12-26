<?php

declare(strict_types=1);

namespace SarrSelectReg\Cultivars;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\PageMeta;
use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\RecordIdSearch;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ShowMore;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\CrossSearch;
use SarrSelectReg\Plants\Plant;

/**
 * Cultivar pages (D249).
 *
 *   /cultivars                   every cultivar by name, with a search, a page at a time (everyone)
 *   /cultivars/new               add one that no plant here is (Admins)
 *   /cultivars/{code}            one cultivar, e.g. /cultivars/CV-000012 (everyone)
 *   /cultivars/{code}/edit       change its details (Moderators, Admins); its name and ICPS registration (Admins)
 *   /cultivars/{code}/confirm    confirm a plant as an ICPS cultivar that has none (POST, Moderators, Admins)
 *
 * The rules live in CultivarService; what the pages show comes from CultivarReader.
 */
final class CultivarController extends Controller
{
    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $query = trim(mb_substr($request->query('q'), 0, CrossSearch::QUERY_MAX));
        $reader = $this->app->cultivarReader();
        // CV-12 goes straight to the record, as an ID does in the other search boxes.
        $code = RecordIdSearch::from($query)?->exactCode();
        $path = $code === null ? null : $this->app->crossSearch()->recordPath($code);
        if ($path !== null) {
            return $this->redirect($path);
        }
        $found = $reader->listed($query, Pagination::pageFrom($request->query('page')));

        return $this->render('cultivars/index', [
            'rows'       => $found['rows'],
            'pagination' => $found['pagination'],
            'query'      => $query,
            'canAdd'     => $this->app->cultivarService()->canAdd($this->currentUser()),
        ], 'Cultivars', 200, PageMeta::open(
            'The Sarracenia cultivars on record, by name: those confirmed on this site and those registered with the ICPS.'
        ));
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        $cultivar = $this->cultivarFrom($params);
        if ($params['code'] !== $cultivar->code()) {
            return $this->redirect($cultivar->path());
        }

        return $this->page($request, $cultivar, ['plant_code' => '', 'reason' => ''], []);
    }

    /** @param array<string, string> $params */
    public function newForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        if (!$this->app->cultivarService()->canAdd($user)) {
            throw HttpException::forbidden('Only an Admin adds a cultivar that has no plant here.')->withBackLink('/cultivars', 'Cultivars');
        }

        return $this->formPage(null, CultivarService::toFormInput(null), []);
    }

    /** @param array<string, string> $params */
    public function create(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $input = self::input($request);
        try {
            $cultivar = $this->app->cultivarService()->add($user, $input);
        } catch (ValidationException $error) {
            return $this->formPage(null, $input, $error->errors());
        }
        $this->flash()->success("Added {$cultivar->quotedName()} as {$cultivar->code()}.");

        return $this->redirect($cultivar->path());
    }

    /** @param array<string, string> $params */
    public function editForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $cultivar = $this->cultivarFrom($params);
        if (!$this->app->cultivarService()->canEdit($user)) {
            throw HttpException::forbidden('Only Moderators and Admins change a cultivar\'s record.')
                ->withBackLink($cultivar->path(), $cultivar->code());
        }

        return $this->formPage($cultivar, CultivarService::toFormInput($cultivar), []);
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $cultivar = $this->cultivarFrom($params);
        $input = self::input($request);
        try {
            $changed = $this->app->cultivarService()->update($user, $cultivar->id, $input);
        } catch (ValidationException $error) {
            return $this->formPage($cultivar, $input, $error->errors());
        }
        if ($changed) {
            $this->flash()->success("Saved {$cultivar->code()}.");
        } else {
            $this->flash()->info('Nothing was changed.');
        }

        return $this->redirect($cultivar->path());
    }

    /** @param array<string, string> $params */
    public function confirm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $cultivar = $this->cultivarFrom($params);
        $input = ['plant_code' => $request->post('plant_code'), 'reason' => $request->post('reason')];
        try {
            $plant = $this->app->cultivarService()->confirm($user, $cultivar->id, $input['plant_code'], $input['reason']);
        } catch (ValidationException $error) {
            return $this->page($request, $cultivar, $input, $error->errors(), 422);
        }
        $this->flash()->success("{$plant->code()} is confirmed as {$cultivar->quotedName()} and is now: {$plant->stage->label()}.");

        return $this->redirect($cultivar->path());
    }

    /**
     * A cultivar's page.
     *
     * @param array{plant_code: string, reason: string} $input  the "Confirm its plant" form, after a refusal
     * @param array<string, string>                     $errors
     */
    private function page(Request $request, Cultivar $cultivar, array $input, array $errors, int $status = 200): Response
    {
        $reader = $this->app->cultivarReader();
        $service = $this->app->cultivarService();
        $user = $this->currentUser();
        $plant = $reader->plantOf($cultivar);
        $labelled = $reader->labelledAs($cultivar, ShowMore::batchesFrom($request->query('labelled')));
        $shown = [...($plant === null ? [] : [$plant]), ...$labelled['items']];
        $registration = $cultivar->icpsRegistered ? ', registered with the ICPS' : '';

        return $this->render('cultivars/show', [
            'cultivar'      => $cultivar,
            'plant'         => $plant,
            'otherNames'    => $plant === null ? [] : $this->app->plantOtherNameService()->of($plant->id),
            'earlier'       => $reader->earlierPlants($cultivar),
            'labelled'      => $labelled['items'],
            'moreLabelled'  => $labelled['more'],
            'moreLink'      => ['path' => $cultivar->path(), 'query' => []],
            // The main photo of each plant on the page.
            'thumbs'        => $this->app->photoReader()->mainOfPlants(array_map(static fn (Plant $one): int => $one->id, $shown)),
            'canEdit'       => $service->canEdit($user),
            'canConfirm'    => $service->canConfirm($user, $cultivar),
            'old'           => $input,
            'errors'        => $errors,
        ], "{$cultivar->quotedName()} {$cultivar->code()}", $status, PageMeta::open(
            "{$cultivar->quotedName()}, a Sarracenia cultivar on record as {$cultivar->code()}$registration."
        ));
    }

    /**
     * @param array<string, mixed>  $old
     * @param array<string, string> $errors
     */
    private function formPage(?Cultivar $cultivar, array $old, array $errors): Response
    {
        $service = $this->app->cultivarService();
        $title = $cultivar === null ? 'Add a cultivar' : 'Edit ' . $cultivar->code();

        return $this->render('cultivars/form', [
            'cultivar'      => $cultivar,
            // With a plant, the name and the ICPS registration are changed on the plant's own pages.
            'canChangeName' => $cultivar === null || $service->canChangeName($this->currentUser(), $cultivar),
            'plant'         => $cultivar === null ? null : $this->app->cultivarReader()->plantOf($cultivar),
            'canSetIcps'    => $this->app->icpsService()->canSet($this->currentUser()),
            'old'           => $old,
            'errors'        => $errors,
            'heading'       => $title,
        ], $title, $errors === [] ? 200 : 422);
    }

    /** @return array<string, mixed> the form as submitted */
    private static function input(Request $request): array
    {
        $date = $request->postValue('published_date');
        $input = ['icps_registered' => $request->checked('icps_registered'), 'published_date' => is_array($date) ? $date : []];
        foreach (['name', 'icps_name', 'icps_note', ...array_keys(CultivarService::DETAILS)] as $field) {
            $input[$field] = $request->post($field);
        }

        return $input;
    }

    /** @param array<string, string> $params */
    private function cultivarFrom(array $params): Cultivar
    {
        $id = RecordCode::parse(Cultivar::CODE_PREFIX, $params['code'] ?? '');

        return ($id === null ? null : $this->app->cultivarRepository()->find($id))
            ?? throw HttpException::notFound('There is no cultivar with that ID.');
    }
}
