<?php

declare(strict_types=1);

namespace SarrSelectReg\Pages;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\PageMeta;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Settings\Setting;
use SarrSelectReg\Stages\ApprovalRule;

/**
 * Public information pages (Home, About).
 *
 *   /        Home: totals, search, a featured plant, the newest records
 *   /about   About
 *
 * What the Home page shows is decided in HomeReader (DECISIONS D149).
 */
final class PageController extends Controller
{
    /** @param array<string, string> $params */
    public function home(Request $request, array $params): Response
    {
        $reader = $this->app->homeReader();
        $user = $this->currentUser();

        $newestPlants = $reader->newestPlantsWithPhoto();
        // Today's featured plant; the day is counted in UTC, so it changes for everyone at once.
        $featured = $reader->featuredPlant(substr(Clock::now(), 0, 10));

        // The main photo of every plant the page shows, fetched in one go.
        $shown = $featured === null ? $newestPlants : [...$newestPlants, $featured];
        $thumbs = $this->app->photoReader()->mainOfPlants(
            array_values(array_unique(array_map(static fn (Plant $plant): int => $plant->id, $shown)))
        );

        return $this->render('pages/home', [
            'totals'         => $reader->totals(),
            'featured'       => $featured,
            'newestPlants'   => $newestPlants,
            'newestGrowouts' => $reader->newestGrowouts(),
            'thumbs'         => $thumbs,
            // A signed-in member's own numbers ("Your registry"); null for a visitor.
            'member'         => $user === null ? null : $reader->memberSummary($user),
            // Requests and suggested corrections waiting for a decision (as the menu's
            // "Reviews" count), for those who decide them; null for everyone else.
            'reviewsWaiting' => $user !== null && $user->canModerate()
                ? $this->app->stageRequestReader()->openCount() + $this->app->correctionReader()->openCount()
                : null,
        ], 'Home', 200, PageMeta::open(
            'A community record of Sarracenia in cultivation: crosses, Growouts and individual plants,'
            . ' followed from seed to Registered Cultivar with grow reports and photos.',
            // Today's featured plant, when there is one: its main photo is one everyone may see.
            $featured === null ? null : ($thumbs[$featured->id] ?? null)?->path()
        ));
    }

    /** @param array<string, string> $params */
    public function about(Request $request, array $params): Response
    {
        $settings = $this->app->settings();

        return $this->render('pages/about', [
            // The numbers the page quotes are settings an Admin can change, so they are read, not typed in.
            // The guidelines for a Cultivar (D84):
            'guidelines'   => [
                'collections'   => $settings->int(Setting::EvidenceCollections),
                'reportGrowers' => $settings->int(Setting::EvidenceReportGrowers),
                'photos'        => $settings->int(Setting::EvidencePhotos),
            ],
            // Who approves a Registered Cultivar (D86).
            'approval'     => ApprovalRule::fromSettings([
                'moderator_approvals' => $settings->int(Setting::ModeratorApprovals),
                'admin_alone'         => $settings->bool(Setting::AdminAlone),
            ]),
            // Whether a new account waits for an Admin (D147); "How to join" says which.
            'accountsWait' => $settings->bool(Setting::ApproveNewAccounts),
        ], 'About', 200, PageMeta::open(
            'What the registry is for, how its records fit together, how a plant moves up through the stages,'
            . ' how to join, and what is public and what stays private.'
        ));
    }
}
