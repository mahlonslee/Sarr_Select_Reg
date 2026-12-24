<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\ShowMore;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * What the pages ask about grower copies, and who may see what (the rules of
 * copies are in GrowerCopyService's class comment):
 *
 * - canManage(): who may change, end or re-open a copy (D36, D27). Asked by
 *   GrowerCopyService, GrowerCopyCloneService and LaterReceiptService before
 *   each change, and by the pages to offer the buttons.
 * - sourceShownTo(): who the copy, or one of its later receipts, was received
 *   from, as a viewer may read it (D159, D160 item 5). The one place for that rule.
 * - holdersOf(): "Held in N collections" on a plant's page (D39, D40, D62, D81).
 * - collectionOf(): one page of "My collection" (D128).
 * - possibleSources(): the members offered as "received from".
 */
final class GrowerCopyReader
{
    /** What a viewer reads in place of a source the holder does not show (sourceShownTo()). */
    public const SOURCE_NOT_SHOWN = 'Not shown';

    /** How many copies one page of "My collection" lists (D128). */
    public const PER_PAGE = 50;

    /** How many holders a plant's page names at first, and adds with each "Show more" (D128, D183). */
    public const HOLDERS_SHOWN = 5;

    /**
     * The columns of a plant's Collections table after "Grower", in their
     * order. Each is drawn only when one of the lines shown has something in
     * it (holdersOf(), D183).
     */
    public const HOLDER_COLUMNS = ['received', 'received_as', 'number', 'from'];

    public function __construct(
        private readonly GrowerCopyRepository $copies,
        private readonly LaterReceiptRepository $receipts,
        private readonly UserRepository $users
    ) {
    }

    /**
     * May this person change, end or re-open the copy? Its holder, Moderators
     * and Admins (D36); nobody while the plant record is removed (D27).
     */
    public function canManage(?User $user, GrowerCopy $copy): bool
    {
        return $user !== null && !$copy->plantRemoved && ($user->id === $copy->userId || $user->canModerate());
    }

    /**
     * Who holds a plant, for "Held in N collections" (D40): the number of
     * growing copies, and those whose holder this viewer may be told. A
     * holder who does not show their name is named only to Moderators and
     * Admins (D62); the template marks those for them.
     *
     * 'backups' is how many of those collections belong to someone other than
     * the person who added the plant: the copies that would save it if theirs
     * were lost (D81).
     *
     * 'named' holds the first HOLDERS_SHOWN of those who may be named, oldest
     * first, and as many more for each further batch asked for; 'more' says
     * how many there are in all. A member's own copy is always among them,
     * whether or not they show their name, and comes first (D160, item 6).
     * 'sources' gives, by copy ID, who
     * each of them was received from as this viewer may read it, and
     * 'receipts', by copy ID, its later receipts with their sources read the
     * same way (D159, question f).
     * 'columns' says, for each of HOLDER_COLUMNS, whether any of those lines,
     * later receipts included, has something recorded in it: a column empty
     * in every line shown is left out of the table (D183). A source this
     * viewer may not read ("Not shown") counts as something recorded.
     *
     * @param int $batches how many batches of names to show (ShowMore::batchesFrom())
     * @return array{count: int, backups: int, named: list<GrowerCopy>, more: ShowMore, sources: array<int, ?string>, receipts: array<int, list<array{receipt: LaterReceipt, source: ?string}>>, columns: array<string, bool>}
     */
    public function holdersOf(Plant $plant, ?User $viewer = null, int $batches = 1): array
    {
        $seesAll = $viewer !== null && $viewer->canModerate();
        $viewerId = $viewer?->id ?? 0;
        $more = new ShowMore('holders', self::HOLDERS_SHOWN, $batches, $this->copies->countNamedGrowingForPlant($plant->id, $seesAll, $viewerId));
        $named = $this->copies->namedGrowingForPlant($plant->id, $seesAll, $more->limit(), $viewerId);
        $sources = [];
        $receipts = [];
        $receiptsByCopy = $this->receipts->forCopies(array_map(static fn (GrowerCopy $copy): int => $copy->id, $named));
        foreach ($named as $copy) {
            $sources[$copy->id] = $this->sourceShownTo($viewer, $copy);
            foreach ($receiptsByCopy[$copy->id] ?? [] as $receipt) {
                $receipts[$copy->id][] = ['receipt' => $receipt, 'source' => $this->sourceShownTo($viewer, $copy, $receipt)];
            }
        }

        return [
            'count'   => $this->copies->countGrowingForPlant($plant->id),
            'backups' => $this->copies->countGrowingNotHeldBy($plant->id, $plant->createdBy),
            'named'   => $named,
            'more'    => $more,
            'sources' => $sources,
            'receipts' => $receipts,
            'columns'  => self::filledColumns($named, $sources, $receipts),
        ];
    }

    /**
     * Which of HOLDER_COLUMNS hold something in at least one line (holdersOf()).
     *
     * @param list<GrowerCopy> $named
     * @param array<int, ?string> $sources by copy ID
     * @param array<int, list<array{receipt: LaterReceipt, source: ?string}>> $receipts by copy ID
     * @return array<string, bool> keyed by the names in HOLDER_COLUMNS
     */
    private static function filledColumns(array $named, array $sources, array $receipts): array
    {
        $filled = array_fill_keys(self::HOLDER_COLUMNS, false);
        $note = static function (?PartialDate $date, ?string $receivedAs, ?int $number, ?string $source) use (&$filled): void {
            $filled['received'] = $filled['received'] || $date !== null;
            $filled['received_as'] = $filled['received_as'] || $receivedAs !== null;
            $filled['number'] = $filled['number'] || $number !== null;
            $filled['from'] = $filled['from'] || $source !== null;
        };
        foreach ($named as $copy) {
            $note($copy->acquiredDate, $copy->receivedAs, $copy->numberReceived, $sources[$copy->id] ?? null);
            foreach ($receipts[$copy->id] ?? [] as ['receipt' => $receipt, 'source' => $source]) {
                $note($receipt->receivedDate, $receipt->receivedAs, $receipt->numberReceived, $source);
            }
        }

        return $filled;
    }

    /**
     * One page of a member's own collection ("My collection").
     *
     * @return array{rows: list<GrowerCopy>, pagination: Pagination}
     */
    public function collectionOf(User $member, int $page = 1): array
    {
        $pagination = new Pagination($page, self::PER_PAGE, $this->copies->countForUser($member->id));

        return [
            'rows'       => $this->copies->forUser($member->id, $pagination->perPage, $pagination->offset()),
            'pagination' => $pagination,
        ];
    }

    /**
     * Who the copy was received from, as this viewer may read it, or null
     * when it is not recorded. The one rule for it, used by the collection
     * record's page and by the plant's page (D159, answer f):
     *
     * - The copy's holder, Moderators and Admins always read the source.
     * - When the holder keeps their name off the plant (D40), nobody else
     *   reads it, ticked or not, not even the member named as the source:
     *   the record's own page can be opened by anyone with its address, and
     *   a source says whose collection it is (D160, item 5).
     * - Otherwise the member named as the source reads it.
     * - Anyone else reads it only when the holder ticked "Show who I received
     *   this from"; otherwise SOURCE_NOT_SHOWN. A source, typed or a member,
     *   is a person who was not asked.
     * - Even then, a member who keeps their name off this plant (D40) is not
     *   named: "received from" would say they hold it.
     *
     * With $receipt, the same rule for one of the record's later receipts:
     * its own source and its own box, the record's holder (D159, question f).
     */
    public function sourceShownTo(?User $viewer, GrowerCopy $copy, ?LaterReceipt $receipt = null): ?string
    {
        $source = $receipt ?? $copy;
        if ($source->receivedFrom() === null || $this->canManage($viewer, $copy)) {
            return $source->receivedFrom();
        }
        if (!$copy->showHolder) {
            return self::SOURCE_NOT_SHOWN;
        }
        if ($viewer !== null && $viewer->id === $source->fromUserId) {
            return $source->receivedFrom();
        }
        if (!$source->showSource) {
            return self::SOURCE_NOT_SHOWN;
        }
        if ($source->fromUserId === null) {
            return $source->fromName;
        }
        $sourceCopy = $this->copies->findFor($copy->plantId, $source->fromUserId);

        return $sourceCopy !== null && !$sourceCopy->showHolder
            ? 'a member who does not show their name'
            : $source->receivedFrom();
    }

    /**
     * The members a copy can be recorded as received from: everyone but its
     * holder, by name. A member who cannot sign in (blocked, or not approved
     * by an Admin) is not offered, unless the copy
     * already names them: what is on record stays selectable.
     *
     * @return list<User>
     */
    public function possibleSources(GrowerCopy $copy): array
    {
        $others = array_filter(
            $this->users->all(),
            static fn (User $user): bool => $user->id !== $copy->userId && ($user->canSignIn() || $user->id === $copy->fromUserId)
        );
        usort($others, static fn (User $a, User $b): int => strcasecmp($a->displayName, $b->displayName));

        return $others;
    }
}
