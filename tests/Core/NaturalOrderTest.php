<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\NaturalOrder;
use SarrSelectReg\Tests\TestCase;

/** Names sort the way a person counts them, in PHP and in SQL alike. */
final class NaturalOrderTest extends TestCase
{
    /** In the order they must come out. */
    private const NAMES = [
        '', '7 Bogs', '10 Bogs', 'Bea 1', 'bea 2', 'Bea 007', 'Bea 7', 'Bea 10', 'Bea 10 Acre 3', 'Bea 10 Acre 12',
        'Bea 100', 'Élan', 'Émile',
    ];

    public function testNumbersCountAsNumbersAndCapitalsMakeNoDifference(): void
    {
        $names = array_reverse(self::NAMES);
        usort($names, NaturalOrder::compare(...));

        $this->assertSame(self::NAMES, $names);
        $this->assertSame(0, NaturalOrder::compare('LOAD USER 2', 'load user 2'));
    }

    /** SQLite needs an order that never contradicts itself: a before b means b after a, whichever pair is asked. */
    public function testEveryPairIsInTheSameOrderBothWaysRound(): void
    {
        foreach (self::NAMES as $i => $one) {
            foreach (self::NAMES as $j => $other) {
                $this->assertSame($i <=> $j, NaturalOrder::compare($one, $other) <=> 0, "'$one' and '$other'");
            }
        }
    }

    public function testAQueryCanSortByIt(): void
    {
        $db = new Database(':memory:');
        $db->executeScript('CREATE TABLE members (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        foreach (array_reverse(self::NAMES) as $name) {
            $db->insert('members', ['name' => $name]);
        }

        $rows = $db->fetchAll('SELECT name FROM members ORDER BY name COLLATE ' . NaturalOrder::NAME);
        $this->assertSame(self::NAMES, array_column($rows, 'name'));

        $page = $db->fetchAll('SELECT name FROM members ORDER BY name COLLATE ' . NaturalOrder::NAME . ' DESC LIMIT 2 OFFSET 2');
        $this->assertSame(['Bea 100', 'Bea 10 Acre 12'], array_column($page, 'name'), 'Backwards, and a page of it.');
    }
}
