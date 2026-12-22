<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Permissions;

use SarrSelectReg\Audit\ChangeLogEntry;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\Router;
use SarrSelectReg\Fields\RecordType;

/**
 * What a page may be opened for is not all that must be right: a page open to
 * everyone also leaves out what this viewer may not read.
 *
 * Each hidden thing in the registry is given words found nowhere else. Then
 * every page is opened as every kind of person, and those words may appear
 * only for the people named beside them in readers(). They must also appear
 * at least once for each of those people, so a test that has stopped looking
 * in the right place fails too.
 */
final class HiddenContentTest extends PermissionsTestCase
{
    // Words that stand for something hidden.
    private const DRAFT = 'DraftReportWords';
    private const DRAFT_PHOTO = 'DraftPhotoCaption';
    private const PRIVATE_REPORT_TEXT = 'PrivateReportWords';
    private const PRIVATE_PHOTO_CAPTION = 'PrivatePhotoCaption';
    private const STRUCK = 'StruckReportWords';
    private const PRIVATE_FIELD = 'PrivateFieldValue';
    private const SOURCE = 'UnshownSourceName';
    private const LATER_SOURCE = 'UnshownLaterSource';
    private const ENDED_NOTE = 'EndedHoldingNote';
    private const REMOVE_REASON = 'RemovedPlantReason';
    private const SUGGESTION = 'SuggestedNameWords';
    private const LOCATION = 'UnshownTownName';
    private const EMAIL = 'gus@example.org';

    /** @return array<string, list<string>> who may read each of them, with the decision */
    private static function readers(): array
    {
        $owner = [self::OWNER, self::MODERATOR, self::ADMIN];

        return [
            self::DRAFT                 => [self::OWNER], // D58
            self::DRAFT_PHOTO           => [self::OWNER], // D58
            self::PRIVATE_REPORT_TEXT   => $owner, // D44, D58
            self::PRIVATE_PHOTO_CAPTION => $owner, // D44
            self::STRUCK                => $owner, // D42
            self::PRIVATE_FIELD         => $owner, // D24
            self::SOURCE                => $owner, // D159 (f)
            self::LATER_SOURCE          => $owner, // D159 (f)
            self::ENDED_NOTE            => self::SIGNED_IN, // D161 point 7
            self::REMOVE_REASON         => self::SIGNED_IN, // D161 point 9
            self::SUGGESTION            => [self::ASKER, ...$owner], // D162 (4a)
            self::LOCATION              => [self::OWNER, self::ADMIN], // D151; an Admin reads it in the account's history
            self::EMAIL                 => [self::OWNER, self::ADMIN], // D149 choice 6
        ];
    }

    public function setUp(): void
    {
        parent::setUp();

        $this->db->updateById('reports', self::PRIVATE_REPORT, ['body' => self::PRIVATE_REPORT_TEXT]);
        $this->db->updateById('reports', self::STRUCK_REPORT, ['body' => self::STRUCK]);
        $this->db->updateById('photos', self::PRIVATE_PHOTO, ['caption' => self::PRIVATE_PHOTO_CAPTION]);
        $this->db->updateById('grower_copies', 1, ['from_name' => self::SOURCE]);
        $this->db->run('UPDATE copy_receipts SET from_name = ?', [self::LATER_SOURCE]);
        $this->db->updateById('grower_copies', 3, ['ended_note' => self::ENDED_NOTE]);
        $this->db->run('UPDATE plants SET delete_reason = ? WHERE id = 5', [self::REMOVE_REASON]);
        $this->db->run('UPDATE correction_suggestions SET suggested_value = ?', [self::SUGGESTION]);

        // Changed through the services, so the words are in the change log as well.
        $this->app()->reportService()->update($this->grower, self::DRAFT_REPORT, [
            'report_date' => ['year' => '2026'], 'body' => self::DRAFT, 'visibility' => 'draft',
        ], []);
        $this->app()->photoService()->update($this->grower, self::PHOTO_OF_DRAFT, ['caption' => self::DRAFT_PHOTO]);
        $this->app()->accountService()->updateProfile($this->grower, 'Gus Grower', self::EMAIL, self::LOCATION, false, '8b', 'x');
        $field = $this->makeField(RecordType::Plant, 'Bench', 'short_text', ['is_public' => false]);
        $this->app()->plantService()->update($this->grower, 1, ['name' => 'Big Red', 'clone_name' => 'Big Red'], [$field->key => self::PRIVATE_FIELD]);
    }

    public function testHiddenWordsAreReadOnlyByThoseWhoMay(): void
    {
        $leaks = [];
        $seen = [];
        foreach ([...self::SIGNED_OUT, ...self::SIGNED_IN] as $person) {
            foreach ($this->pages() as [$path, $query]) {
                $this->sendAndUndo($person, 'GET', $path, [], $query, [], function (Response $response) use ($person, $path, &$leaks, &$seen): void {
                    foreach (self::readers() as $words => $readers) {
                        if (!str_contains($response->body(), $words)) {
                            continue;
                        }
                        $seen[$words][$person] = true;
                        if (!in_array($person, $readers, true)) {
                            $leaks[] = "$path shows $words to $person";
                        }
                    }
                });
            }
        }

        $this->assertSame([], $leaks);
        foreach (self::readers() as $words => $readers) {
            foreach ($readers as $person) {
                $this->assertTrue(isset($seen[$words][$person]), "$person reads $words on none of the pages, but should on one.");
            }
        }
    }

    /**
     * The history of a draft says who changed which field and when, but the
     * values only to its author (D58). MODERATOR is given a draft of their own.
     */
    public function testTheHistoryOfADraftKeepsItsValuesForItsAuthor(): void
    {
        $path = '/history/report/' . self::DRAFT_REPORT;
        foreach ([$path, '/history/photo/' . self::PHOTO_OF_DRAFT] as $history) {
            $page = $this->send('GET', $history, $this->moderator)->body();
            $this->assertTrue(str_contains($page, ChangeLogEntry::DRAFT_VALUE), $history);
            $this->assertTrue(str_contains($page, 'Gus Grower'), "$history still says who made the change.");
        }

        $this->db->updateById('reports', self::DRAFT_REPORT, ['created_by' => $this->moderator->id]);
        $this->assertTrue(str_contains($this->send('GET', $path, $this->moderator)->body(), self::DRAFT), 'its author');
        $this->assertFalse(str_contains($this->send('GET', $path, $this->admin)->body(), self::DRAFT), 'an Admin');

        // Once it is a private report, Moderators and Admins may read it.
        $this->db->updateById('reports', self::DRAFT_REPORT, ['is_draft' => 0]);
        $this->assertTrue(str_contains($this->send('GET', $path, $this->admin)->body(), self::DRAFT), 'no longer a draft');
    }

    /**
     * A holder who hides their name is not named on any page about what they
     * hold, except to themself, Moderators and Admins (D40, D62). OTHER holds
     * SARR-6 without showing it, with a public note and photo.
     */
    public function testAHolderWhoHidesTheirNameIsNotNamedOnAnyPageAboutTheHolding(): void
    {
        $copy = $this->app()->growerCopyService()->add($this->otherGrower, 6);
        $this->app()->growerCopyService()->update($this->otherGrower, $copy->id, ['show_holder' => false], []);
        $this->db->insert('reports', [
            'grower_copy_id' => $copy->id, 'kind' => 'note', 'report_date' => '2026', 'body' => 'Fine.',
            'created_by' => $this->otherGrower->id, 'created_at' => '2026-12-01 00:00:00',
        ]);
        $photoId = $this->db->insert('photos', [
            'entity_type' => 'grower_copy', 'entity_id' => $copy->id, 'file_name' => md5('hidden holder'), 'width' => 60, 'height' => 40,
            'uploaded_by' => $this->otherGrower->id, 'created_at' => '2026-12-01 00:00:00',
        ]);

        foreach (['/plants/SARR-000006', $copy->path(), "/photos/$photoId/view"] as $path) {
            foreach ([self::VISITOR, self::ASKER, self::OWNER] as $person) {
                $page = $this->send('GET', $path, $this->account($person));
                $this->assertSame(200, $page->status(), "$path as $person");
                $this->assertFalse(str_contains($page->body(), $this->otherGrower->displayName), "$path names the holder to $person.");
            }
            foreach ([self::MODERATOR, self::ADMIN] as $person) {
                $this->assertTrue(str_contains($this->send('GET', $path, $this->account($person))->body(), $this->otherGrower->displayName), "$path as $person");
            }
        }
    }

    /**
     * Every page of the site, on each record of the registry that it can be
     * about. Read from config/routes.php, so a new page is looked at too.
     *
     * @return list<array{0: string, 1: array<string, string>}> addresses, and the values after "?"
     */
    private function pages(): array
    {
        $codes = static fn (string $prefix, int $last): array => array_map(
            static fn (int $id): string => sprintf('%s-%06d', $prefix, $id),
            range(1, $last)
        );
        // The number a route's {id} stands for goes up to the most of any one kind.
        $values = [
            '/plants/'       => $codes('SARR', 6),
            '/crosses/'      => $codes('DC', 5),
            '/seed-crosses/' => $codes('SC', 1),
            '/growouts/'     => $codes('GO', 1),
            '/growers/'      => ['1', '2', '3', '4', '5'],
            '/requests/'     => ['1', '2'],
            '/corrections/'  => ['1'],
        ];
        $numbers = ['1', '2', '3', '4', '5', '6'];

        $router = new Router();
        (require dirname(__DIR__, 2) . '/config/routes.php')($router);
        $pages = [
            ['/search/suggest', ['q' => 'Words']],
            ['/search/suggest', ['q' => 'Name']],
            ['/plants', ['q' => 'Name']],
            ['/corrections/new', ['kind' => 'plant', 'id' => '1']],
            ['/corrections/new', ['kind' => 'plant', 'id' => '5']],
        ];
        foreach ($router->routes() as ['method' => $method, 'pattern' => $pattern]) {
            if ($method !== 'GET') {
                continue;
            }
            if ($pattern === '/history/{kind}/{id}') {
                foreach (['plant', 'grower-copy', 'report', 'photo', 'correction-suggestion', 'user'] as $kind) {
                    foreach ($numbers as $number) {
                        $pages[] = ["/history/$kind/$number", []];
                    }
                }
                continue;
            }
            $start = substr($pattern, 0, (int) strpos($pattern, '{'));
            foreach (str_contains($pattern, '{') ? $values[$start] ?? $numbers : [''] as $value) {
                $path = strtr($pattern, ['{code}' => $value, '{id}' => $value, '{number}' => $value, '{receipt_id}' => '1', '{type}' => 'plant']);
                $this->assertFalse(str_contains($path, '{'), "Say in pages() what goes in the address $pattern.");
                $pages[] = [$path, []];
            }
        }

        return $pages;
    }
}
