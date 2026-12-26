<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Core\NameMarks;
use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\RecordIdSearch;
use SarrSelectReg\Core\SortOrder;
use SarrSelectReg\Cultivars\Cultivar;
use SarrSelectReg\Cultivars\CultivarRepository;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantRepository;

/**
 * The search box on /crosses.
 *
 * - A record ID (DC-4, sc 12, GO000003, SARR-7, CV-2, any case, with or without the
 *   hyphen and leading zeros) goes straight to that Directional Cross, Seed
 *   Cross, Growout, plant or cultivar. The /plants search box uses the same lookup.
 * - Digits alone ("001"), or an ID that does not exist, list the records whose
 *   ID contains the digits (D171, RecordIdSearch): Directional Crosses in the
 *   list, with the Seed Crosses and Growouts linked above it (idMatchesOf()).
 *   The record whose number the digits are comes first.
 * - Any other text finds Directional Crosses whose parents contain it, compared
 *   the same way as duplicate crosses (ParentName::key()), so "FLAVA x" finds "S. flava × ...".
 *   "flava x purpurea" also finds crosses whose pod parent contains "flava" and pollen
 *   parent contains "purpurea", whatever else the stored names hold.
 * - The list is shown a page at a time, newest first unless a column heading
 *   was clicked (D178, CrossListOrder).
 */
final class CrossSearch
{
    public const QUERY_MAX = 150;

    /** Crosses listed on one page of /crosses. */
    public const PER_PAGE = 50;

    /** How many Seed Crosses, and how many Growouts, an ID search links above the list. */
    public const ID_MATCHES_SHOWN = 10;

    public function __construct(
        private readonly DirectionalCrossRepository $crosses,
        private readonly SeedCrossRepository $seedCrosses,
        private readonly GrowoutRepository $growouts,
        private readonly PlantRepository $plants,
        private readonly CultivarRepository $cultivars
    ) {
    }

    /**
     * The ID the search text names, as a standard code such as 'SC-000012',
     * or null when the text is not a DC, SC, GO, SARR or CV ID. Digits alone are
     * not a code: they are a search (RecordIdSearch).
     */
    public static function codeIn(string $query): ?string
    {
        return RecordIdSearch::from($query)?->exactCode();
    }

    /** The address of the record a code names, or null when there is no such record. */
    public function recordPath(string $code): ?string
    {
        if (($id = RecordCode::parse(DirectionalCross::CODE_PREFIX, $code)) !== null) {
            return $this->crosses->find($id)?->path();
        }
        if (($id = RecordCode::parse(SeedCross::CODE_PREFIX, $code)) !== null) {
            return $this->seedCrosses->find($id)?->path();
        }
        if (($id = RecordCode::parse(Growout::CODE_PREFIX, $code)) !== null) {
            return $this->growouts->find($id)?->path();
        }
        if (($id = RecordCode::parse(Plant::CODE_PREFIX, $code)) !== null) {
            return $this->plants->find($id)?->path();
        }
        if (($id = RecordCode::parse(Cultivar::CODE_PREFIX, $code)) !== null) {
            return $this->cultivars->find($id)?->path();
        }

        return null;
    }

    /**
     * One page of the crosses whose parent names contain the text (of every
     * cross when it is empty), in the order $sort gives (newest first when
     * null). When the text is an ID search, the crosses whose ID contains its
     * digits are listed too, in the default order the one whose number they
     * are first.
     *
     * @param SortOrder|null $sort the order (CrossListOrder::from()); null for newest first
     * @return array{rows: list<array{cross: DirectionalCross, seed_crosses: int, growouts: int}>, pagination: Pagination}
     */
    public function crossesNamed(string $query, int $page = 1, int $perPage = self::PER_PAGE, ?SortOrder $sort = null): array
    {
        $key = self::searchKey($query);
        $nameKey = $key === '' ? null : $key;
        $podAndPollen = self::podAndPollen($key);
        $idSearch = RecordIdSearch::from($query);

        $pagination = new Pagination($page, $perPage, $this->crosses->overviewCount($nameKey, $podAndPollen, $idSearch));

        return [
            'rows'       => $this->crosses->overview($nameKey, $podAndPollen, $pagination->perPage, $pagination->offset(), $idSearch, $sort),
            'pagination' => $pagination,
        ];
    }

    /**
     * The Seed Crosses and Growouts whose ID contains the digits of an ID
     * search, up to $limit of each, the one whose number they are first.
     * Each says whether more were found than are given. Empty lists when the
     * text is not an ID search, or names another kind (SARR-, DC-).
     *
     * @return array{seed_crosses: list<RecordMatch>, growouts: list<RecordMatch>, more_seed_crosses: bool, more_growouts: bool}
     */
    public function idMatchesOf(string $query, int $limit = self::ID_MATCHES_SHOWN): array
    {
        $idSearch = RecordIdSearch::from($query);
        // One more than asked, to know whether there are more.
        $seedCrosses = $idSearch !== null && $idSearch->covers(SeedCross::CODE_PREFIX)
            ? $this->seedCrosses->withCodeContaining($idSearch, $limit + 1)
            : [];
        $growouts = $idSearch !== null && $idSearch->covers(Growout::CODE_PREFIX)
            ? $this->growouts->withCodeContaining($idSearch, $limit + 1)
            : [];

        // The parents name each one: their crosses are read in one query for both lists.
        $crosses = $this->crosses->findMany(array_values(array_unique([
            ...array_map(static fn (SeedCross $seedCross): int => $seedCross->directionalCrossId, $seedCrosses),
            ...array_column($growouts, 'directional_cross_id'),
        ])));

        return [
            'seed_crosses' => array_map(
                static fn (SeedCross $seedCross): RecordMatch => RecordMatch::ofSeedCross($seedCross, $crosses[$seedCross->directionalCrossId]),
                array_slice($seedCrosses, 0, $limit)
            ),
            'growouts' => array_map(
                static fn (array $found): RecordMatch => RecordMatch::ofGrowout($found['growout'], $crosses[$found['directional_cross_id']]),
                array_slice($growouts, 0, $limit)
            ),
            'more_seed_crosses' => count($seedCrosses) > $limit,
            'more_growouts'     => count($growouts) > $limit,
        ];
    }

    /**
     * Search text in the compared form of parent names (ParentName::key()),
     * its quotation marks taken out as in every stored name (D166), so typing
     * 'Pastel' finds Pastel.
     * Search text is often half a cross ("flava x" or "x purpurea"), so a lone
     * x at either end is the hybrid sign too; ParentName::key() only sees one
     * between words. Also used by Plants\PlantSearch.
     */
    public static function searchKey(string $query): string
    {
        $key = ParentName::key(NameMarks::strip(mb_substr($query, 0, self::QUERY_MAX)));

        return (string) preg_replace(['/(?<=\s)x\z/u', '/\Ax(?=\s)/u'], '×', $key);
    }

    /**
     * "flava × purpurea" names both parents, though the stored names are fuller
     * ("s. flava × s. purpurea"): split it at the first ×, so each half can be looked
     * for in its own parent. Null unless there is text on both sides.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function podAndPollen(string $key): ?array
    {
        $parts = array_map('trim', explode('×', $key, 2));
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        return [$parts[0], $parts[1]];
    }
}
