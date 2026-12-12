<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Tests\TestCase;

final class DatabaseTest extends TestCase
{
    private Database $db;

    public function setUp(): void
    {
        $this->db = new Database(':memory:');
        $this->db->executeScript('CREATE TABLE items (id INTEGER PRIMARY KEY, name TEXT, active INTEGER NOT NULL)');
    }

    public function testInsertReturnsTheNewId(): void
    {
        $first = $this->db->insert('items', ['name' => 'Flava', 'active' => true]);
        $second = $this->db->insert('items', ['name' => 'Leucophylla', 'active' => false]);

        $this->assertSame(1, $first);
        $this->assertSame(2, $second);
    }

    /**
     * The old site's "? = 1" bug: SQLite treats the text '1' and the number 1
     * as different. Booleans must be bound as integers so this works.
     */
    public function testBooleansAreBoundAsIntegers(): void
    {
        $this->db->insert('items', ['name' => 'Flava', 'active' => true]);

        $count = $this->db->fetchValue('SELECT COUNT(*) FROM items WHERE active = ?', [true]);
        $this->assertSame(1, $count);

        $count = $this->db->fetchValue('SELECT COUNT(*) FROM items WHERE ? = 1', [true]);
        $this->assertSame(1, $count);
    }

    public function testFetchOneReturnsNullWhenNothingMatches(): void
    {
        $this->assertSame(null, $this->db->fetchOne('SELECT * FROM items WHERE id = ?', [99]));
    }

    public function testNamedPlaceholdersWork(): void
    {
        $this->db->insert('items', ['name' => 'Minor', 'active' => 1]);

        $row = $this->db->fetchOne('SELECT name FROM items WHERE name = :name', ['name' => 'Minor']);

        $this->assertSame(['name' => 'Minor'], $row);
    }

    public function testUpdateById(): void
    {
        $id = $this->db->insert('items', ['name' => 'Old', 'active' => 1]);

        $changed = $this->db->updateById('items', $id, ['name' => 'New']);

        $this->assertSame(1, $changed);
        $this->assertSame('New', $this->db->fetchValue('SELECT name FROM items WHERE id = ?', [$id]));
    }

    public function testTransactionRollsBackEverythingOnError(): void
    {
        $this->assertThrows(\RuntimeException::class, function (): void {
            $this->db->transaction(function (Database $db): void {
                $db->insert('items', ['name' => 'Kept?', 'active' => 1]);
                throw new \RuntimeException('Something failed half-way.');
            });
        });

        $this->assertSame(0, $this->db->fetchValue('SELECT COUNT(*) FROM items'));
    }

    public function testUnsafeColumnNamesAreRefused(): void
    {
        $this->assertThrows(
            \InvalidArgumentException::class,
            fn () => $this->db->insert('items', ['name; DROP TABLE items' => 'x'])
        );
    }
}
