<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Photos;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Photos\Photo;
use SarrSelectReg\Photos\PhotoRepository;
use SarrSelectReg\Photos\PhotoViewCounter;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\User;

/**
 * A photo's view is counted once per visitor per photo per day; the uploader
 * and known bots are not counted (D73, D135). The rules are in
 * Photos\PhotoViewCounter, the table is photo_views (migration 0031).
 *
 * SARR-000001 is picked out of GO-1 by $grower, who uploaded photos 1 and 2 of
 * their copy of it. The rows are written straight to the table: no picture
 * file is needed to count a view.
 *
 * Most tests call the counter itself, so that they can say which day it is.
 * The last ones open the photo's page, to hold the page to the same rules.
 */
final class PhotoViewTest extends ControllerTestCase
{
    private const MONDAY = '2026-12-07';
    private const TUESDAY = '2026-12-08';
    private const ADDRESS = '203.0.113.7';
    private const OTHER_ADDRESS = '203.0.113.8';
    private const GOOGLEBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    private PhotoViewCounter $counter;
    private Photo $photo;

    public function setUp(): void
    {
        parent::setUp();
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        foreach (['first', 'second'] as $name) {
            $this->db->insert('photos', [
                'entity_type' => 'grower_copy', 'entity_id' => 1, 'file_name' => md5($name),
                'width' => 800, 'height' => 600, 'uploaded_by' => $this->grower->id, 'created_at' => Clock::now(),
            ]);
        }

        $repository = new PhotoRepository($this->db);
        $this->counter = new PhotoViewCounter($repository, self::TEST_SECRET);
        $this->photo = $repository->find(1);
    }

    public function testASecondViewTheSameDayIsNotCounted(): void
    {
        $this->assertTrue($this->counter->count($this->photo, null, self::ADDRESS, self::BROWSER, self::MONDAY));
        $this->assertFalse($this->counter->count($this->photo, null, self::ADDRESS, self::BROWSER, self::MONDAY));
        $this->assertFalse($this->counter->count($this->photo, null, self::ADDRESS, 'Another browser on the same address', self::MONDAY));
        $this->assertSame(1, $this->views(1));

        // The same holds for a signed-in member, whatever address they come from.
        $this->assertTrue($this->counter->count($this->photo, $this->otherGrower, self::ADDRESS, self::BROWSER, self::MONDAY));
        $this->assertFalse($this->counter->count($this->photo, $this->otherGrower, self::OTHER_ADDRESS, self::BROWSER, self::MONDAY));
        $this->assertSame(2, $this->views(1));
    }

    public function testAViewTheNextDayIsCounted(): void
    {
        foreach ([null, $this->otherGrower] as $viewer) {
            $this->assertTrue($this->counter->count($this->photo, $viewer, self::ADDRESS, self::BROWSER, self::MONDAY));
            $this->assertTrue($this->counter->count($this->photo, $viewer, self::ADDRESS, self::BROWSER, self::TUESDAY));
            $this->assertFalse($this->counter->count($this->photo, $viewer, self::ADDRESS, self::BROWSER, self::TUESDAY));
        }
        $this->assertSame(4, $this->views(1));
    }

    public function testEachVisitorMemberAndPhotoIsCountedSeparately(): void
    {
        // A visitor and a member at one address are two; so are two members, and two addresses.
        $this->assertTrue($this->counter->count($this->photo, null, self::ADDRESS, self::BROWSER, self::MONDAY));
        $this->assertTrue($this->counter->count($this->photo, $this->otherGrower, self::ADDRESS, self::BROWSER, self::MONDAY));
        $this->assertTrue($this->counter->count($this->photo, $this->moderator, self::ADDRESS, self::BROWSER, self::MONDAY));
        $this->assertTrue($this->counter->count($this->photo, null, self::OTHER_ADDRESS, self::BROWSER, self::MONDAY));
        $this->assertSame(4, $this->views(1));

        // Another photo is counted on its own.
        $second = (new PhotoRepository($this->db))->find(2);
        $this->assertTrue($this->counter->count($second, null, self::ADDRESS, self::BROWSER, self::MONDAY));
        $this->assertSame([4, 1], [$this->views(1), $this->views(2)]);
    }

    public function testAKnownBotIsNotCounted(): void
    {
        $bots = [
            self::GOOGLEBOT,
            'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)',
            'Mozilla/5.0 (compatible; Baiduspider/2.0; +http://www.baidu.com/search/spider.html)',
            'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
            'curl/8.5.0',
            'python-requests/2.32.0',
            '',
        ];
        foreach ($bots as $bot) {
            $this->assertTrue(PhotoViewCounter::isBot($bot), $bot);
            $this->assertFalse($this->counter->count($this->photo, null, self::ADDRESS, $bot, self::MONDAY), $bot);
        }
        $this->assertSame(0, $this->views(1));
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM photo_views'), 'A bot leaves no row either.');

        // The bot did not use up the address's view for the day, and ordinary browsers are not taken for bots.
        $browsers = [
            self::BROWSER,
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1',
            'Mozilla/5.0 (Linux; Android 15; Pixel 9) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36 Edg/140.0.0.0',
        ];
        foreach ($browsers as $browser) {
            $this->assertFalse(PhotoViewCounter::isBot($browser), $browser);
        }
        $this->assertTrue($this->counter->count($this->photo, null, self::ADDRESS, self::BROWSER, self::MONDAY));
    }

    public function testTheUploaderIsNotCounted(): void
    {
        $this->assertFalse($this->counter->count($this->photo, $this->grower, self::ADDRESS, self::BROWSER, self::MONDAY), 'D73.');
        $this->assertSame(0, $this->views(1));
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM photo_views'));
    }

    public function testNoAddressIsStored(): void
    {
        $this->counter->count($this->photo, null, self::ADDRESS, self::BROWSER, self::MONDAY);
        $this->counter->count($this->photo, $this->otherGrower, self::ADDRESS, self::BROWSER, self::MONDAY);

        $rows = $this->db->fetchAll('SELECT photo_id, visitor_key, view_day FROM photo_views ORDER BY visitor_key');
        $this->assertSame(['photo_id' => 1, 'visitor_key' => 'member:' . $this->otherGrower->id, 'view_day' => self::MONDAY], $rows[0]);
        $this->assertSame(
            'visitor:' . hash_hmac('sha256', self::ADDRESS . '|' . self::MONDAY, self::TEST_SECRET),
            $rows[1]['visitor_key'],
            'A visitor is kept as a hash of the address and the day, made with the site secret.'
        );
        $this->assertFalse(str_contains(json_encode($rows), self::ADDRESS) || str_contains(json_encode($rows), 'Mozilla'));
        // Without the secret, hashing the address finds nothing.
        $this->assertFalse(str_contains($rows[1]['visitor_key'], hash('sha256', self::ADDRESS . '|' . self::MONDAY)));

        // The day is hashed in, so the same address has another key the next day.
        $this->counter->count($this->photo, null, self::ADDRESS, self::BROWSER, self::TUESDAY);
        $tuesday = (string) $this->db->fetchValue("SELECT visitor_key FROM photo_views WHERE visitor_key LIKE 'visitor:%'");
        $this->assertTrue($tuesday !== $rows[1]['visitor_key']);
    }

    public function testAVisitorIsNotCountedWithoutASiteSecret(): void
    {
        $unsafe = new PhotoViewCounter(new PhotoRepository($this->db), 'short');
        try {
            $unsafe->count($this->photo, null, self::ADDRESS, self::BROWSER, self::MONDAY);
            $this->assertTrue(false, 'A weak secret must be refused, as the rate limiter refuses it.');
        } catch (\RuntimeException $problem) {
            $this->assertTrue(str_contains($problem->getMessage(), 'security.secret'));
        }
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM photo_views'));
    }

    public function testRowsOfEarlierDaysAreClearedWhenAViewIsCounted(): void
    {
        $this->counter->count($this->photo, null, self::ADDRESS, self::BROWSER, self::MONDAY);
        $this->counter->count($this->photo, $this->otherGrower, self::ADDRESS, self::BROWSER, self::MONDAY);
        $this->assertSame(2, (int) $this->db->fetchValue('SELECT COUNT(*) FROM photo_views'));

        $this->counter->count($this->photo, $this->moderator, self::ADDRESS, self::BROWSER, self::TUESDAY);
        $this->assertSame([self::TUESDAY], $this->db->fetchColumn('SELECT view_day FROM photo_views'), "Only today's rows are kept.");
        $this->assertSame(3, $this->views(1), 'Clearing the rows takes nothing off the count.');
    }

    public function testThePhotoPageCountsByTheSameRules(): void
    {
        $open = fn (?User $user, string $address, string $browser) => $this->app($user)->handle(
            new Request('GET', '/photos/1/view', [], [], [], $address, false, ['User-Agent' => $browser])
        );

        $this->assertSame(200, $open(null, self::ADDRESS, self::BROWSER)->status());
        $open(null, self::ADDRESS, self::BROWSER);
        $this->assertSame(1, $this->views(1), 'The same visitor again the same day.');

        $open(null, self::OTHER_ADDRESS, self::BROWSER);
        $open($this->otherGrower, self::ADDRESS, self::BROWSER);
        $open($this->otherGrower, self::OTHER_ADDRESS, self::BROWSER);
        $this->assertSame(3, $this->views(1), 'Another address, and a member once.');

        $this->assertSame(200, $open(null, '198.51.100.20', self::GOOGLEBOT)->status(), 'A bot still gets the page.');
        $open($this->grower, '198.51.100.21', self::BROWSER);
        $this->assertSame(3, $this->views(1), 'Neither a bot nor the uploader.');

        $this->assertSame([PhotoViewCounter::dayOf(Clock::now())], array_values(array_unique($this->db->fetchColumn('SELECT view_day FROM photo_views'))), 'The day is the Pacific day.');
        $this->assertTrue(str_contains($open(null, self::ADDRESS, self::BROWSER)->body(), '<dd>3</dd>'), 'The page shows the count.');
    }

    public function testTheViewDayTurnsOverAtMidnightPacific(): void
    {
        // D161 point 1. Winter: Pacific is UTC-8; summer: UTC-7.
        $this->assertSame('2026-12-09', PhotoViewCounter::dayOf('2026-12-10 07:59:59'));
        $this->assertSame('2026-12-10', PhotoViewCounter::dayOf('2026-12-10 08:00:00'));
        $this->assertSame('2026-07-01', PhotoViewCounter::dayOf('2026-07-02 06:59:59'));
        $this->assertSame('2026-07-02', PhotoViewCounter::dayOf('2026-07-02 07:00:00'));
    }

    private function views(int $photoId): int
    {
        return (int) $this->db->fetchValue('SELECT view_count FROM photos WHERE id = ?', [$photoId]);
    }
}
