<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\SortColumn;
use SarrSelectReg\Core\SortDirection;
use SarrSelectReg\Core\SortOrder;
use SarrSelectReg\Tests\TestCase;

/**
 * The order a list is sorted in by clicking its headings (D175): reading and
 * writing the address value, a click that adds or reverses a column, the
 * tie-breakers kept behind the main column, and what is ignored.
 */
final class SortOrderTest extends TestCase
{
    public function testTheDefaultOrderHasThePlainAddress(): void
    {
        $sort = $this->sort('');

        $this->assertTrue($sort->isDefault());
        $this->assertSame('', $sort->toText());
        $this->assertSame(['id' => SortDirection::Descending], $sort->columns());
        $this->assertTrue($sort->isMain('id'));
    }

    public function testTheAddressValueIsReadMainColumnFirst(): void
    {
        $sort = $this->sort('-stage,name');

        $this->assertFalse($sort->isDefault());
        $this->assertSame(['stage' => SortDirection::Descending, 'name' => SortDirection::Ascending], $sort->columns());
        $this->assertTrue($sort->isMain('stage'));
        $this->assertFalse($sort->isMain('name'));
        $this->assertSame(SortDirection::Ascending, $sort->directionOf('name'));
        $this->assertSame(null, $sort->directionOf('id'));
        $this->assertSame('-stage,name', $sort->toText());
    }

    public function testAClickMakesAColumnTheMainSortAndKeepsTheOthersAsTieBreakers(): void
    {
        // Name, then ID: listed by ID, and by name where IDs tie (the plan's example, P1).
        $sort = $this->sort('')->clicked('name');
        $this->assertSame('name,-id', $sort->toText());

        // Stage sorts highest first on its first click.
        $sort = $sort->clicked('stage');
        $this->assertSame('-stage,name,-id', $sort->toText());
        $this->assertSame(['Stage (highest first)', 'Name (A to Z)', 'ID (highest first)'], $sort->describe());

        // A column already behind moves to the front with its first direction.
        $this->assertSame('name,-stage,-id', $sort->clicked('name')->toText());
    }

    public function testAClickOnTheMainColumnReversesIt(): void
    {
        $this->assertSame('id', $this->sort('')->clicked('id')->toText());
        $this->assertSame('-name,-stage', $this->sort('name,-stage')->clicked('name')->toText());
        // Reversed back, the default order has the plain address again.
        $this->assertSame('', $this->sort('id')->clicked('id')->toText());
    }

    public function testAtMostThreeColumnsAreKept(): void
    {
        $sort = $this->sort('')->clicked('name')->clicked('stage')->clicked('added');

        $this->assertSame(SortOrder::MAX_COLUMNS, count($sort->columns()));
        $this->assertSame('-added,-stage,name', $sort->toText());
        $this->assertSame(3, count($this->sort('name,stage,added,id')->columns()));
    }

    public function testAnUnknownOrRepeatedColumnIsIgnored(): void
    {
        $this->assertSame('name', $this->sort('name,price,name,-name')->toText());
        $this->assertSame('', $this->sort('price')->toText(), 'Nothing usable: the default order.');
        $this->assertSame('', $this->sort("'; DROP TABLE plants; --")->toText());
        $this->assertSame('stage', $this->sort(' stage , ')->toText());
        $this->assertFalse($this->sort('')->offers('price'));
        $this->assertThrows(\InvalidArgumentException::class, fn () => $this->sort('')->clicked('price'));
    }

    public function testAListNeedsADefaultOrderOfItsOwnColumns(): void
    {
        $this->assertThrows(\InvalidArgumentException::class, fn () => new SortOrder($this->columns(), 'price'));
        $this->assertThrows(
            \InvalidArgumentException::class,
            fn () => new SortColumn('Not plain', 'X', SortDirection::Ascending, 'a', 'b')
        );
    }

    private function sort(string $text): SortOrder
    {
        return new SortOrder($this->columns(), '-id', $text);
    }

    /** @return list<SortColumn> */
    private function columns(): array
    {
        return [
            new SortColumn('id', 'ID', SortDirection::Ascending, 'lowest first', 'highest first'),
            new SortColumn('name', 'Name', SortDirection::Ascending, 'A to Z', 'Z to A'),
            new SortColumn('stage', 'Stage', SortDirection::Descending, 'lowest first', 'highest first'),
            new SortColumn('added', 'Added', SortDirection::Descending, 'oldest first', 'newest first'),
        ];
    }
}
