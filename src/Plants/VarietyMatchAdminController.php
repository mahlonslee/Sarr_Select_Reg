<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ShowMore;
use SarrSelectReg\Core\Text;

/**
 * Admin > Varieties from names (D195, batch K3): the varieties the site
 * reads from plant names, for an Admin to tick or strike.
 *
 *   /admin/variety-matches            the proposals, the unclear names and the struck proposals (Admins only);
 *                                     ?with_species=2 (and after_marker, word_alone) shows more of a group
 *   /admin/variety-matches            POST: carry out the choices (choice[<key>] = set | strike | leave)
 *   /admin/variety-matches/unstrike   POST: let the struck proposal named in "key" be made again
 *
 * The rules live in VarietyMatchService; the reading of a name in
 * VarietyMatcher. tools/suggest-varieties.php prints the same proposals.
 */
final class VarietyMatchAdminController extends Controller
{
    private const PATH = '/admin/variety-matches';

    /**
     * The proposals a group shows at first, and how many more each "Show
     * more" adds (R3-8): a group of hundreds would make one very long page.
     */
    public const ROWS_SHOWN = 50;

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $this->requireAdmin($request);
        $service = $this->app->varietyMatchService();
        ['proposals' => $proposals, 'unclear' => $unclear] = $service->rows();

        // The proposals come strongest first: one group per strength, each
        // showing its first rows and growing on its own.
        $byStrength = [];
        foreach ($proposals as $row) {
            $byStrength[$row->match()->strength->value][] = $row;
        }
        $groups = [];
        foreach (VarietyMatchStrength::cases() as $strength) {
            $rows = $byStrength[$strength->value] ?? [];
            if ($rows === []) {
                continue;
            }
            $name = $strength->sectionName();
            $more = new ShowMore($name, self::ROWS_SHOWN, ShowMore::batchesFrom($request->query($name)), count($rows));
            $groups[] = ['strength' => $strength, 'rows' => array_slice($rows, 0, $more->limit()), 'more' => $more];
        }

        return $this->render('admin/variety-matches', [
            'proposalCount' => count($proposals),
            'groups'        => $groups,
            'moreLink'      => ['path' => self::PATH, 'query' => ShowMore::query(...array_column($groups, 'more'))],
            'unclear'       => $unclear,
            'struck'        => $service->struck(),
        ], 'Varieties from names');
    }

    /** @param array<string, string> $params */
    public function decide(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);
        $choices = $request->postValue('choice');

        $done = $this->app->varietyMatchService()->decide($admin, is_array($choices) ? $choices : []);

        if ($done['set'] === 0 && $done['struck'] === 0 && $done['gone'] === 0) {
            $this->flash()->info('Nothing was ticked or struck, so nothing changed.');
        } else {
            $this->flash()->success(self::summary($done));
        }

        return $this->redirect(self::PATH);
    }

    /** @param array<string, string> $params */
    public function unstrike(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);

        if ($this->app->varietyMatchService()->unstrike($admin, $request->post('key'))) {
            $this->flash()->success('The proposal is no longer struck. It is proposed again when the name still names it.');
        } else {
            $this->flash()->info('That proposal was not struck.');
        }

        return $this->redirect(self::PATH);
    }

    /**
     * "Set 3 varieties. Struck 1 proposal." and the ones that no longer stood.
     *
     * @param array{set: int, struck: int, gone: int} $done
     */
    private static function summary(array $done): string
    {
        $parts = [];
        if ($done['set'] > 0) {
            $parts[] = 'Set ' . Text::number($done['set']) . ($done['set'] === 1 ? ' variety' : ' varieties')
                . '; each is in its plant\'s history.';
        }
        if ($done['struck'] > 0) {
            $parts[] = 'Struck ' . Text::number($done['struck']) . ($done['struck'] === 1 ? ' proposal' : ' proposals')
                . '; ' . ($done['struck'] === 1 ? 'it is' : 'they are') . ' not proposed again.';
        }
        if ($done['gone'] > 0) {
            $parts[] = Text::number($done['gone']) . ($done['gone'] === 1 ? ' proposal no longer stood' : ' proposals no longer stood')
                . ' (the plant was changed meanwhile), so ' . ($done['gone'] === 1 ? 'it was' : 'they were') . ' left.';
        }

        return implode(' ', $parts);
    }
}
