<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Core\NameMarks;
use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantRepository;

/**
 * The search box on /crosses.
 *
 * - A record ID (DC-4, sc 12, GO000003, SARR-7, any case, with or without the
 *   hyphen and leading zeros) goes straight to that Directional Cross, Seed
 *   Cross, Growout or plant. The /plants search box uses the same lookup.
 * - Any other text finds Directional Crosses whose parents contain it, compared
 *   the same way as duplicate crosses (ParentName::key()), so "FLAVA x" finds "S. flava × ...".
 *   "flava x purpurea" also finds crosses whose pod parent contains "flava" and pollen
 *   parent contains "purpurea", whatever else the stored names hold.
 * - The list is shown a page at a time, newest first.
 */
final class CrossSearch
{
    public const QUERY_MAX = 150;

    /** Crosses listed on one page of /crosses. */
    public const PER_PAGE = 50;

    public function __construct(
        private readonly DirectionalCrossRepository $crosses,
        private readonly SeedCrossRepository $seedCrosses,
        private readonly GrowoutRepository $growouts,
        private readonly PlantRepository $plants
    ) {
    }

    /**
     * The ID the search text names, as a standard code such as 'SC-000012',
     * or null when the text is not a DC, SC, GO or SARR ID.
     */
    public static function codeIn(string $query): ?string
    {
        if (!preg_match('/\A\s*(DC|SC|GO|SARR)[\s-]*(\d{1,9})\s*\z/i', $query, $match)) {
            return null;
        }
        $id = (int) $match[2];

        return $id > 0 ? RecordCode::format(strtoupper($match[1]), $id) : null;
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

        return null;
    }

    /**
     * One page of the crosses whose parent names contain the text (of every
     * cross when it is empty), newest first.
     *
     * @return array{rows: list<array{cross: DirectionalCross, seed_crosses: int, growouts: int}>, pagination: Pagination}
     */
    public function crossesNamed(string $query, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $key = self::searchKey($query);
        $nameKey = $key === '' ? null : $key;
        $podAndPollen = self::podAndPollen($key);

        $pagination = new Pagination($page, $perPage, $this->crosses->overviewCount($nameKey, $podAndPollen));

        return [
            'rows'       => $this->crosses->overview($nameKey, $podAndPollen, $pagination->perPage, $pagination->offset()),
            'pagination' => $pagination,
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
