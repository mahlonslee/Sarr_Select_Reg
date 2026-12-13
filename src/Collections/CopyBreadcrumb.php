<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

/**
 * The breadcrumb trail of a collection record's pages (R2-19, DECISIONS D188):
 * the record itself and every page under it (Edit, a later receipt, Add photos,
 * a note or grow report) start from the same trail.
 *
 *   the holder:    My collection › SARR-009857
 *   anyone else:   Plants › SARR-009857 › Test Grower A’s record
 *
 * In the holder's trail the plant's ID names their record; in anyone else's
 * it is the plant's page, followed by the record. A holder who keeps their
 * name off the plant's page (D40) is not named here either.
 *
 * The record's own page leaves the record out (toRecord()): the heading below
 * names it (D191). The pages under it end with it (throughRecord()). Each
 * returns crumbs for templates/partials/breadcrumb.php.
 */
final class CopyBreadcrumb
{
    /**
     * The trail above the record's own page.
     *
     * @param int|null $viewerId the signed-in member's id, or null for a visitor
     * @return list<array{label: string, path: string}>
     */
    public static function toRecord(GrowerCopy $copy, ?int $viewerId): array
    {
        return array_slice(self::throughRecord($copy, $viewerId), 0, -1);
    }

    /**
     * The trail above a page under the record, ending with the record.
     *
     * @param int|null $viewerId the signed-in member's id, or null for a visitor
     * @return list<array{label: string, path: string}>
     */
    public static function throughRecord(GrowerCopy $copy, ?int $viewerId): array
    {
        if ($viewerId === $copy->userId) {
            return [
                ['label' => 'My collection', 'path' => '/my/collection'],
                ['label' => $copy->plantCode(), 'path' => $copy->path()],
            ];
        }

        return [
            ['label' => 'Plants', 'path' => '/plants'],
            ['label' => $copy->plantCode(), 'path' => $copy->plantPath()],
            ['label' => ($copy->showHolder ? $copy->holderName . '’s' : 'A member’s') . ' record', 'path' => $copy->path()],
        ];
    }
}
