<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

/**
 * What one row of a member's sheet says, in the shape the site's own forms
 * send it, so the services check it as they check a form. Made by RowReader,
 * written by RowWriter.
 */
final class ReadRow
{
    /**
     * @param int                   $number     the row in the sheet
     * @param string                $name       the name as typed in the sheet, '' for none
     * @param array<string, mixed>  $plant      input of Plants\PlantService::createDirect()
     * @param array<string, string> $custom     its custom fields, by field key
     * @param array<string, mixed>  $receipt    input of Collections\GrowerCopyService::update(); [] when the row says nothing about it
     * @param array<string, string> $noteDate   the note's date as form boxes: the date received, or today
     * @param string                $note       the note's words, '' for no note
     * @param bool                  $isSeed     received as seed, which is never the same plant as another record
     * @param list<string>          $summary    what will be recorded, for the member to check: "Received Apr 5, 2024"
     * @param list<string>          $remarks    what could not be placed and what is done about it
     */
    public function __construct(
        public readonly int $number,
        public readonly string $name,
        public readonly array $plant,
        public readonly array $custom,
        public readonly array $receipt,
        public readonly array $noteDate,
        public readonly string $note,
        public readonly bool $isSeed,
        public readonly array $summary,
        public readonly array $remarks
    ) {
    }
}
