<?php

declare(strict_types=1);

namespace SarrSelectReg\Reports;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Core\ShowMore;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Users\User;

/**
 * Who may read a note or grow report and what they may do with it, and the
 * lists of reports the pages show. Nothing here changes anything: every
 * method only reads.
 *
 * - What this person may do: canSee(), canWriteOnCopy(), canWriteOnGrowout(),
 *   canEdit(), needsReason(), canStrike().
 * - The lists, each leaving out what the viewer may not read: visibleTo(),
 *   the newest PLANT_LATEST of a plant (latestForPlant()), and the newest
 *   LATEST of a grower copy and of a Growout (latestForCopy(),
 *   latestForGrowout()), each with its "Show more" (D128).
 *
 * The actions that change something (add, update, change the label, strike
 * out) are in ReportService. It is given this class and asks it the same
 * questions inside its transactions, so a page and the action behind it
 * cannot answer differently. The class comment of ReportService lists the
 * rules with their decisions.
 *
 * canSee() is the rule for who reads a report; ReportRepository holds its SQL
 * form, which the "latest" lists use so that the database leaves out and
 * counts what a viewer may not read.
 */
final class ReportReader
{
    /** How many reports a grower copy's or Growout's page lists at first, and adds with each "Show more" (D128). */
    public const LATEST = 10;

    /**
     * The same for a plant's page, which gathers the reports of every grower
     * who holds it: a popular plant's would fill several screens, so it
     * starts shorter (D189, R2-6 b).
     */
    public const PLANT_LATEST = 3;

    public function __construct(
        private readonly ReportRepository $reports,
        private readonly GrowoutService $growoutService,
        private readonly FieldValueService $fieldValues
    ) {
    }

    /**
     * May this person read the report? Everyone, when it is public and not
     * struck out. A draft: its author only (D58). Otherwise (private, or
     * struck out): its author, Moderators and Admins (D44).
     */
    public function canSee(?User $user, Report $report): bool
    {
        if ($report->isPublic() && !$report->isStruck()) {
            return true;
        }
        if ($user === null) {
            return false;
        }

        return $user->id === $report->createdBy || ($user->canModerate() && !$report->isDraft());
    }

    /** May this person write a report on the copy? Its holder, unless the plant record is removed (D42). */
    public function canWriteOnCopy(?User $user, GrowerCopy $copy): bool
    {
        return $user !== null && !$copy->plantRemoved && $user->id === $copy->userId;
    }

    /** May this person write a report on the Growout? Whoever may edit it (D42). */
    public function canWriteOnGrowout(?User $user, Growout $growout): bool
    {
        return $this->growoutService->canEdit($user, $growout);
    }

    /**
     * May this person edit the report? Its author, Moderators and Admins
     * (D42); a draft, its author only (D58); nobody once it is struck out.
     */
    public function canEdit(?User $user, Report $report): bool
    {
        return $user !== null && !$report->isStruck() && !$report->plantRemoved
            && ($user->id === $report->createdBy || ($user->canModerate() && !$report->isDraft()));
    }

    /** True when this person must give a reason to edit the report: anyone but its author (D57). */
    public function needsReason(User $user, Report $report): bool
    {
        return $user->id !== $report->createdBy;
    }

    /** May this person strike the report out? Moderators and Admins, once; never a draft, which they cannot read. */
    public function canStrike(?User $user, Report $report): bool
    {
        return $user !== null && $user->canModerate() && !$report->isStruck() && !$report->plantRemoved && !$report->isDraft();
    }

    /**
     * The reports this viewer may read, each with what a page needs to show
     * it: its custom field rows, what the viewer may do with it, and the
     * author's name, which is null when the author is a copy's holder who
     * does not show their name (D40).
     *
     * @param list<Report> $reports
     * @return list<array{report: Report, customRows: list<array{section: ?string, label: string, value: string, is_public: bool}>, canEdit: bool, canStrike: bool, author: ?string}>
     */
    public function visibleTo(?User $viewer, array $reports): array
    {
        $items = [];
        foreach ($reports as $report) {
            if (!$this->canSee($viewer, $report)) {
                continue;
            }
            $isAuthorOrModerator = $viewer !== null && ($viewer->id === $report->createdBy || $viewer->canModerate());
            $items[] = [
                'report'     => $report,
                'customRows' => $report->kind->hasCustomFields()
                    ? $this->fieldValues->displayRows(RecordType::Report, $this->fieldValues->load(RecordType::Report, $report->id), $isAuthorOrModerator)
                    : [],
                'canEdit'    => $this->canEdit($viewer, $report),
                'canStrike'  => $this->canStrike($viewer, $report),
                'author'     => $report->holderShown || $isAuthorOrModerator ? $report->authorName : null,
            ];
        }

        return $items;
    }

    /**
     * The newest reports about a plant (those of its grower copies) that this
     * viewer may read, as visibleTo() gives them: PLANT_LATEST of them, and
     * PLANT_LATEST more for each further batch asked for.
     *
     * @param int $batches how many batches to show (ShowMore::batchesFrom())
     * @return array{items: list<array<string, mixed>>, more: ShowMore}
     */
    public function latestForPlant(?User $viewer, int $plantId, int $batches = 1): array
    {
        [$viewerId, $moderates] = [$viewer?->id, $viewer !== null && $viewer->canModerate()];
        $more = new ShowMore('reports', self::PLANT_LATEST, $batches, $this->reports->countForPlant($plantId, $viewerId, $moderates));

        return [
            'items' => $this->visibleTo($viewer, $this->reports->latestForPlant($plantId, $viewerId, $moderates, $more->limit())),
            'more'  => $more,
        ];
    }

    /**
     * The same for the reports about one grower copy (D149 choice 14).
     *
     * @return array{items: list<array<string, mixed>>, more: ShowMore}
     */
    public function latestForCopy(?User $viewer, int $copyId, int $batches = 1): array
    {
        [$viewerId, $moderates] = [$viewer?->id, $viewer !== null && $viewer->canModerate()];
        $more = new ShowMore('reports', self::LATEST, $batches, $this->reports->countForCopy($copyId, $viewerId, $moderates));

        return [
            'items' => $this->visibleTo($viewer, $this->reports->latestForCopy($copyId, $viewerId, $moderates, $more->limit())),
            'more'  => $more,
        ];
    }

    /**
     * The same for the reports about a Growout.
     *
     * @return array{items: list<array<string, mixed>>, more: ShowMore}
     */
    public function latestForGrowout(?User $viewer, int $growoutId, int $batches = 1): array
    {
        [$viewerId, $moderates] = [$viewer?->id, $viewer !== null && $viewer->canModerate()];
        $more = new ShowMore('reports', self::LATEST, $batches, $this->reports->countForGrowout($growoutId, $viewerId, $moderates));

        return [
            'items' => $this->visibleTo($viewer, $this->reports->latestForGrowout($growoutId, $viewerId, $moderates, $more->limit())),
            'more'  => $more,
        ];
    }

    /**
     * The newest reports by one member that every visitor may read under the
     * member's name, for the member's Growers page (D149 choice 6). Which
     * reports those are does not depend on the viewer; the viewer only
     * decides what they may do with each (visibleTo()).
     *
     * @param int $total how many such reports the member has: the member's
     *                   own "reports" number (GrowerListing::$reports), which
     *                   the page has counted already by the same rule
     * @return array{items: list<array<string, mixed>>, more: ShowMore}
     */
    public function latestUnderNameOf(?User $viewer, int $authorId, int $total, int $batches = 1): array
    {
        $more = new ShowMore('reports', self::LATEST, $batches, $total);

        return [
            'items' => $this->visibleTo($viewer, $this->reports->latestUnderNameOf($authorId, $more->limit())),
            'more'  => $more,
        ];
    }
}
