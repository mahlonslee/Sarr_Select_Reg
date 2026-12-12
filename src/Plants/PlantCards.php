<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * Which card of a plant's page each custom field is drawn in (D159, answer b).
 *
 * A custom field (Admin > Fields) has a section heading. When that heading is
 * the title of a card on the plant page, the field is drawn inside that card,
 * so the owner can add a row to a card without a programmer. Every other
 * field goes to the "More details" card, grouped under its own heading.
 *
 * The heading is compared without regard to capitals or spaces around it. A
 * misspelt heading breaks nothing: the field shows under "More details".
 *
 * Static and free of the database: it only sorts the rows that
 * Fields\FieldValueService::displayRows() has already built, and that method
 * has already left out the private values this viewer may not see. Nothing
 * here decides who sees a value.
 *
 * @phpstan-type Row array{section: ?string, label: string, value: string, is_public: bool}
 */
final class PlantCards
{
    public const IDENTITY = 'Identity';
    public const MAKEUP = 'Makeup';
    public const TRAITS = 'Traits';
    public const ORIGIN = 'Origin';

    /** The card for every field whose section names no card of its own. */
    public const MORE_DETAILS = 'More details';

    /** The cards a custom field can join by its section heading. */
    private const TITLED_CARDS = [self::IDENTITY, self::MAKEUP, self::TRAITS, self::ORIGIN];

    /**
     * Sort a plant's custom field rows by the card that draws them.
     *
     * @param list<Row> $rows from FieldValueService::displayRows(), in form order
     * @return array<string, list<Row>> card title => its rows, in the order given; every card is present, possibly empty
     */
    public static function sortRows(array $rows): array
    {
        $cards = array_fill_keys([...self::TITLED_CARDS, self::MORE_DETAILS], []);
        foreach ($rows as $row) {
            $cards[self::cardOf($row['section'])][] = $row;
        }

        return $cards;
    }

    /** The title of the card that draws a field with this section heading. */
    private static function cardOf(?string $section): string
    {
        $wanted = mb_strtolower(trim((string) $section));
        foreach (self::TITLED_CARDS as $title) {
            if ($wanted === mb_strtolower($title)) {
                return $title;
            }
        }

        return self::MORE_DETAILS;
    }
}
