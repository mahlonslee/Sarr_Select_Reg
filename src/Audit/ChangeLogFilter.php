<?php

declare(strict_types=1);

namespace SarrSelectReg\Audit;

use SarrSelectReg\Core\LocalTime;

/**
 * What a list of change-log entries is narrowed by.
 *
 * The change-log page builds one from its address with fromQuery(); a record's
 * history page builds one with ofRecord(). Anything in the address that makes
 * no sense (an unknown kind, a date that does not exist) is left out, so the
 * list is then simply not narrowed by it.
 */
final class ChangeLogFilter
{
    /** The word in the address that asks for changes made by the command-line tools. */
    public const TOOL = 'tool';

    /**
     * @param int|null        $userId      changes made by this member
     * @param bool            $byTool      changes made by nobody, i.e. a command-line tool
     * @param LoggedKind|null $kind        changes to this kind of record
     * @param int|null        $entityId    changes to this one record (with $kind)
     * @param string|null     $action      'create', 'edit', ...
     * @param string|null     $from        first local day, 'YYYY-MM-DD', as typed
     * @param string|null     $to          last local day, 'YYYY-MM-DD', as typed
     * @param string|null     $sinceUtc    the stored UTC time at which $from begins
     * @param string|null     $beforeUtc   the stored UTC time at which the day after $to begins
     */
    private function __construct(
        public readonly ?int $userId = null,
        public readonly bool $byTool = false,
        public readonly ?LoggedKind $kind = null,
        public readonly ?int $entityId = null,
        public readonly ?string $action = null,
        public readonly ?string $from = null,
        public readonly ?string $to = null,
        public readonly ?string $sinceUtc = null,
        public readonly ?string $beforeUtc = null
    ) {
    }

    /** Everything: no narrowing at all. */
    public static function none(): self
    {
        return new self();
    }

    /** Every change to one record. */
    public static function ofRecord(LoggedKind $kind, int $entityId): self
    {
        return new self(kind: $kind, entityId: $entityId);
    }

    /**
     * The filter in the change-log page's address.
     *
     * The two dates are days in the viewer's time zone, as the times on the
     * page are; both days are included.
     *
     * @param array{member?: string, kind?: string, action?: string, from?: string, to?: string} $query
     */
    public static function fromQuery(array $query, LocalTime $localTime): self
    {
        $member = trim($query['member'] ?? '');
        $action = trim($query['action'] ?? '');
        $from = trim($query['from'] ?? '');
        $to = trim($query['to'] ?? '');

        $sinceUtc = $localTime->startOfDayUtc($from);
        $beforeUtc = $localTime->startOfDayUtc($to, 1);

        return new self(
            userId: preg_match('/\A[1-9]\d{0,8}\z/', $member) === 1 ? (int) $member : null,
            byTool: $member === self::TOOL,
            kind: LoggedKind::tryFrom(trim($query['kind'] ?? '')),
            // Actions are short lower-case words; anything else cannot match a row.
            action: preg_match('/\A[a-z_]{1,40}\z/', $action) === 1 ? $action : null,
            from: $sinceUtc === null ? null : $from,
            to: $beforeUtc === null ? null : $to,
            sinceUtc: $sinceUtc,
            beforeUtc: $beforeUtc
        );
    }

    /** Is the list narrowed by anything? */
    public function isNarrowed(): bool
    {
        return $this->query() !== [] || $this->entityId !== null;
    }

    /**
     * The filter as it is written in the page's address, so the links to the
     * other pages of the list keep it.
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        return array_filter([
            'member' => $this->byTool ? self::TOOL : (string) ($this->userId ?? ''),
            'kind'   => $this->kind?->value ?? '',
            'action' => $this->action ?? '',
            'from'   => $this->from ?? '',
            'to'     => $this->to ?? '',
        ], static fn (string $value): bool => $value !== '');
    }
}
