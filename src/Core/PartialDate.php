<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * A date that may be only a year, or a year and month, and may be approximate:
 * "2024", "Apr 2024", "Apr 5, 2024", "c. 2024".
 *
 * Growers often know only roughly when a cross was made or seed was sown, so
 * every date people enter on the site uses this class. It is stored as text,
 * 'YYYY', 'YYYY-MM' or 'YYYY-MM-DD', plus a separate approximate flag.
 */
final class PartialDate
{
    private const EARLIEST_YEAR = 1800;
    private const MONTH_NAMES = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    private function __construct(
        public readonly int $year,
        public readonly ?int $month,
        public readonly ?int $day,
        public readonly bool $approximate
    ) {
    }

    /**
     * Build from the year / month / day boxes of a form.
     * Returns null when all three are empty (no date given).
     *
     * @throws \InvalidArgumentException with a message for the person when the date is not valid
     */
    public static function fromInput(string $year, string $month, string $day, bool $approximate): ?self
    {
        $year = trim($year);
        $month = trim($month);
        $day = trim($day);

        if ($year === '' && $month === '' && $day === '') {
            return null;
        }

        $latestYear = (int) gmdate('Y') + 1;
        if (!preg_match('/\A\d{4}\z/', $year) || (int) $year < self::EARLIEST_YEAR || (int) $year > $latestYear) {
            throw new \InvalidArgumentException('Enter a 4-digit year between ' . self::EARLIEST_YEAR . " and $latestYear.");
        }
        if ($month === '') {
            if ($day !== '') {
                throw new \InvalidArgumentException('Choose a month as well as a day.');
            }

            return new self((int) $year, null, null, $approximate);
        }
        if (!ctype_digit($month) || (int) $month < 1 || (int) $month > 12) {
            throw new \InvalidArgumentException('Choose a valid month.');
        }
        if ($day === '') {
            return new self((int) $year, (int) $month, null, $approximate);
        }
        if (!ctype_digit($day) || !checkdate((int) $month, (int) $day, (int) $year)) {
            throw new \InvalidArgumentException('That day does not exist in that month.');
        }

        return new self((int) $year, (int) $month, (int) $day, $approximate);
    }

    /**
     * Build from a form's date boxes: an array with year, month, day and approx.
     * Anything that is not an array counts as empty. Returns null when no date was given.
     *
     * @throws \InvalidArgumentException with a message for the person when the date is not valid
     */
    public static function fromFormArray(mixed $parts): ?self
    {
        $parts = is_array($parts) ? $parts : [];
        foreach (['year', 'month', 'day'] as $part) {
            // A hand-made request can send a box as a list (year[]=2024); refuse it
            // as an invalid date rather than letting the text conversion fail.
            if (isset($parts[$part]) && !is_string($parts[$part]) && !is_int($parts[$part])) {
                throw new \InvalidArgumentException('Enter the date in the boxes given.');
            }
        }

        return self::fromInput(
            (string) ($parts['year'] ?? ''),
            (string) ($parts['month'] ?? ''),
            (string) ($parts['day'] ?? ''),
            !empty($parts['approx'])
        );
    }

    /** Rebuild from the stored text ('2024', '2024-04' or '2024-04-05'). */
    public static function fromStored(string $value, bool $approximate): self
    {
        if (!preg_match('/\A(\d{4})(?:-(\d{2})(?:-(\d{2}))?)?\z/', $value, $parts)) {
            throw new \InvalidArgumentException("Stored date '$value' is not in YYYY, YYYY-MM or YYYY-MM-DD form.");
        }

        return new self(
            (int) $parts[1],
            isset($parts[2]) ? (int) $parts[2] : null,
            isset($parts[3]) ? (int) $parts[3] : null,
            $approximate
        );
    }

    /** The text to store: 'YYYY', 'YYYY-MM' or 'YYYY-MM-DD'. */
    public function toStored(): string
    {
        $text = sprintf('%04d', $this->year);
        if ($this->month !== null) {
            $text .= sprintf('-%02d', $this->month);
        }
        if ($this->day !== null) {
            $text .= sprintf('-%02d', $this->day);
        }

        return $text;
    }

    /**
     * True when this date is surely before $other. Only the parts both dates
     * have are compared, so "2024" is not before "Apr 2024".
     */
    public function isSurelyBefore(self $other): bool
    {
        $first = $this->toStored();
        $second = $other->toStored();
        $length = min(strlen($first), strlen($second));

        return substr($first, 0, $length) < substr($second, 0, $length);
    }

    /** @return array<string, string> year, month, day, approx in the shape a form sends */
    public function toFormArray(): array
    {
        return [
            'year'   => (string) $this->year,
            'month'  => (string) ($this->month ?? ''),
            'day'    => (string) ($this->day ?? ''),
            'approx' => $this->approximate ? '1' : '',
        ];
    }

    /** For people: "2024", "Apr 2024", "Apr 5, 2024", with "c. " when approximate. */
    public function format(): string
    {
        $text = match (true) {
            $this->month === null => (string) $this->year,
            $this->day === null   => self::MONTH_NAMES[$this->month - 1] . ' ' . $this->year,
            default               => self::MONTH_NAMES[$this->month - 1] . ' ' . $this->day . ', ' . $this->year,
        };

        return ($this->approximate ? 'c. ' : '') . $text;
    }

    /**
     * For a table where the day would be too much: "2024" or "Apr 2024",
     * whatever was typed, with "c. " when approximate.
     */
    public function formatMonthYear(): string
    {
        $text = $this->month === null ? (string) $this->year : self::MONTH_NAMES[$this->month - 1] . ' ' . $this->year;

        return ($this->approximate ? 'c. ' : '') . $text;
    }

    /** @return list<string> 'Jan' ... 'Dec', for month dropdowns */
    public static function monthNames(): array
    {
        return self::MONTH_NAMES;
    }
}
