<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * The order a list is shown in, chosen by clicking its column headings.
 *
 * Clicking a heading makes that column the main sort; clicking it again
 * reverses it. The columns clicked before stay on as tie-breakers, the most
 * recent first, so clicking Name and then Stage lists by stage, and by name
 * within each stage. At most MAX_COLUMNS are kept.
 *
 * The order travels in the address as one value, main column first, a minus
 * sign for descending: ?sort=-stage,name. fromText() reads it and toText()
 * writes it. A column the list does not offer, or one named twice, is
 * ignored, so an old or edited link still opens the list. The list's own
 * default order (newest first, say) has the plain address: toText() gives ''.
 *
 * Sorting happens on the server, in SQL, because a list is shown a page at a
 * time: sorting only the rows on screen would mislead. This class holds only
 * the column names; the list's repository maps each to its own SQL.
 */
final class SortOrder
{
    /** How many columns are kept: the main one and two tie-breakers. */
    public const MAX_COLUMNS = 3;

    /** @var array<string, SortColumn> the columns the list offers, by name */
    private readonly array $columns;

    /** @var array<string, SortDirection> the order in use, main column first */
    private readonly array $order;

    /** @var array<string, SortDirection> the list's default order */
    private readonly array $default;

    /**
     * @param list<SortColumn> $columns     the columns the list offers
     * @param string           $defaultText the list's own order, in the form of toText() ('-id')
     * @param string           $text        the order the address asks for ('' for the default)
     */
    public function __construct(array $columns, string $defaultText, string $text = '')
    {
        $byName = [];
        foreach ($columns as $column) {
            $byName[$column->name] = $column;
        }
        $this->columns = $byName;
        $this->default = $this->parse($defaultText);
        if ($this->default === []) {
            throw new \InvalidArgumentException('A sorted list needs a default order made of its own columns.');
        }

        $order = $this->parse($text);
        $this->order = $order === [] ? $this->default : $order;
    }

    /**
     * The order in use, main column first.
     *
     * @return array<string, SortDirection> column name => direction
     */
    public function columns(): array
    {
        return $this->order;
    }

    /** True when the list is in its own default order. */
    public function isDefault(): bool
    {
        return $this->order === $this->default;
    }

    /**
     * Every column the list can be sorted by, in the order given.
     *
     * @return list<SortColumn>
     */
    public function offered(): array
    {
        return array_values($this->columns);
    }

    /** True when the list can be sorted by this column (its heading is a link). */
    public function offers(string $name): bool
    {
        return isset($this->columns[$name]);
    }

    /** The column of that name, for its heading and words. */
    public function column(string $name): SortColumn
    {
        return $this->columns[$name] ?? throw new \InvalidArgumentException("The list is not sorted by $name.");
    }

    /** The way the column is sorted now, or null when it plays no part. */
    public function directionOf(string $name): ?SortDirection
    {
        return $this->order[$name] ?? null;
    }

    /** True when the column is the main sort. */
    public function isMain(string $name): bool
    {
        return array_key_first($this->order) === $name;
    }

    /**
     * The order a click on the column's heading gives: the main column
     * reversed, or any other column made the main one (sorted its first way),
     * with the rest kept behind it as tie-breakers.
     */
    public function clicked(string $name): self
    {
        $direction = $this->isMain($name) ? $this->order[$name]->flipped() : $this->column($name)->firstDirection;
        $rest = $this->order;
        unset($rest[$name]);

        return $this->with([$name => $direction] + $rest);
    }

    /** The order as it goes in the address: '-stage,name'; '' for the default. */
    public function toText(): string
    {
        return $this->isDefault() ? '' : self::textOf($this->order);
    }

    /**
     * The order in words, for the line above the list:
     * ['Stage (highest first)', 'Name (A to Z)'].
     *
     * @return list<string>
     */
    public function describe(): array
    {
        $words = [];
        foreach ($this->order as $name => $direction) {
            $words[] = $this->columns[$name]->describe($direction);
        }

        return $words;
    }

    /**
     * A copy of this order with other columns, cut to MAX_COLUMNS.
     *
     * @param array<string, SortDirection> $order
     */
    private function with(array $order): self
    {
        return new self(
            array_values($this->columns),
            self::textOf($this->default),
            self::textOf(array_slice($order, 0, self::MAX_COLUMNS, true))
        );
    }

    /**
     * Reads '-stage,name': the columns this list offers, each once, at most
     * MAX_COLUMNS; anything else is left out.
     *
     * @return array<string, SortDirection>
     */
    private function parse(string $text): array
    {
        $order = [];
        foreach (explode(',', $text) as $part) {
            $part = trim($part);
            $direction = str_starts_with($part, '-') ? SortDirection::Descending : SortDirection::Ascending;
            $name = ltrim($part, '-');
            if (isset($this->columns[$name]) && !isset($order[$name]) && count($order) < self::MAX_COLUMNS) {
                $order[$name] = $direction;
            }
        }

        return $order;
    }

    /** @param array<string, SortDirection> $order */
    private static function textOf(array $order): string
    {
        $parts = [];
        foreach ($order as $name => $direction) {
            $parts[] = ($direction === SortDirection::Descending ? '-' : '') . $name;
        }

        return implode(',', $parts);
    }
}
