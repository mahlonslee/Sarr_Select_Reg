<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Import\SheetSource;

/**
 * SQL for sheet_drafts (migration 0059): one import in progress for each member.
 */
final class SheetDraftRepository
{
    /** How long an import nobody goes on with is kept. The Privacy page names it. */
    public const KEPT_DAYS = 7;

    private const JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE;

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $userId): ?SheetDraft
    {
        $row = $this->db->fetchOne('SELECT * FROM sheet_drafts WHERE user_id = ?', [$userId]);
        if ($row === null) {
            return null;
        }
        $decoded = static fn (string $column): array => json_decode((string) ($row[$column] ?? '[]'), true, 512, JSON_THROW_ON_ERROR);

        return new SheetDraft(
            new SheetSource((string) $row['file_fingerprint'], (string) $row['file_name'], (string) $row['sheet_name']),
            array_values(array_map(SheetTable::fromArray(...), $decoded('tables'))),
            $row['answers'] === null ? null : SheetAnswers::fromArray($decoded('answers')),
            $decoded('problems'),
            $decoded('choices')
        );
    }

    /**
     * Start an import, in place of the one the member had.
     *
     * @param list<SheetTable> $tables
     */
    public function start(int $userId, SheetSource $source, array $tables): void
    {
        $this->delete($userId);
        $this->db->insert('sheet_drafts', [
            'user_id'          => $userId,
            'file_name'        => $source->fileName,
            'file_fingerprint' => $source->fingerprint,
            'tables'           => json_encode(array_map(static fn (SheetTable $table): array => $table->toArray(), $tables), self::JSON),
            'sheet_name'       => $source->sheetName,
            'updated_at'       => Clock::now(),
        ]);
    }

    /** Take another sheet of the file; what was answered about the one before is forgotten. */
    public function useSheet(int $userId, string $sheetName): void
    {
        $this->update($userId, ['sheet_name' => $sheetName, 'answers' => null, 'problems' => '{}', 'choices' => '{}']);
    }

    /**
     * Keep the matched columns with what the rehearsal found. Choices made for
     * the rows as they were read before no longer hold.
     *
     * @param array<int, string> $problems
     */
    public function saveAnswers(int $userId, SheetAnswers $answers, array $problems): void
    {
        $this->update($userId, [
            'answers'  => json_encode($answers->toArray(), self::JSON),
            'problems' => json_encode((object) $problems, self::JSON),
            'choices'  => '{}',
        ]);
    }

    /** @param array<int, string> $choices */
    public function saveChoices(int $userId, array $choices): void
    {
        $this->update($userId, ['choices' => json_encode((object) $choices, self::JSON)]);
    }

    public function delete(int $userId): void
    {
        $this->db->run('DELETE FROM sheet_drafts WHERE user_id = ?', [$userId]);
    }

    /** Delete the imports nobody went on with for KEPT_DAYS. */
    public function deleteExpired(): void
    {
        $this->db->run('DELETE FROM sheet_drafts WHERE updated_at < ?', [Clock::secondsAgo(self::KEPT_DAYS * 86400)]);
    }

    /** @param array<string, string|null> $changes */
    private function update(int $userId, array $changes): void
    {
        $changes['updated_at'] = Clock::now();
        $set = implode(', ', array_map(static fn (string $column): string => "$column = ?", array_keys($changes)));
        $this->db->run("UPDATE sheet_drafts SET $set WHERE user_id = ?", [...array_values($changes), $userId]);
    }
}
