<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

use SarrSelectReg\Crosses\ParentName;

/**
 * Who a row's plant came from: the "Source" cell, kept as the typed name
 * (D163 (8)); no account is made for it, and "Show who I received this from"
 * stays unticked, the site's default.
 *
 * One word is not a source: "Multiples" means the plant came from more than
 * one place. The owner said where each such row's plant came from
 * (IMPORT_PLAN.md section 9, question 6); those rows are listed in
 * MULTIPLES, and any other "Multiples" row is refused until it is listed.
 */
final class SourceCell
{
    private const MULTIPLE = 'multiples';

    /**
     * Sheet row => the plant's name on that row, its source, the number
     * received from it (null: the sheet's count), and later receipts as
     * [source, number]. The name is checked so a later sheet's row of the
     * same number is not taken for these.
     */
    private const MULTIPLES = [
        228 => ['name' => 'Flava Ornata "Lidless" MK F221', 'source' => 'SPROUSE', 'number' => 1, 'later' => [['Danny Powell', 1]]],
        229 => ['name' => "xMoorei 'Wilkerson's Red\"", 'source' => 'Rob Co', 'number' => null, 'later' => []],
    ];

    /**
     * @param int|null             $numberReceived set only when the listed row decides it, else null (take the sheet's count)
     * @param list<PlannedReceipt> $laterReceipts
     * @param bool                 $listed         true for a "Multiples" row of MULTIPLES
     */
    private function __construct(
        public readonly string $source,
        public readonly ?int $numberReceived,
        public readonly array $laterReceipts,
        public readonly bool $listed
    ) {
    }

    /**
     * @param string|null $received the row's date received, which later receipts share
     * @throws RowRefused for a "Multiples" row that is not listed
     */
    public static function read(SheetRow $row, ?string $received): self
    {
        if (strtolower($row->source) !== self::MULTIPLE) {
            return new self($row->source, null, [], false);
        }
        $listed = self::MULTIPLES[$row->rowNumber] ?? null;
        if ($listed === null || ParentName::key($listed['name']) !== ParentName::key($row->name)) {
            throw RowRefused::cell($row, 'Source', $row->source, 'say who each plant came from; the tool lists such rows (SourceCell::MULTIPLES).');
        }

        $later = array_map(
            static fn (array $receipt): PlannedReceipt => new PlannedReceipt($receipt[0], $receipt[1], $received),
            $listed['later']
        );

        return new self($listed['source'], $listed['number'], $later, true);
    }
}
