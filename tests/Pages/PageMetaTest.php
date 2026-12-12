<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Pages;

use SarrSelectReg\Core\PageMeta;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Growers\GrowersTestCase;
use SarrSelectReg\Users\User;

/**
 * What each page tells search engines and link previews (D149 choice 17):
 * a public page gives a description and the preview tags, every other page
 * asks not to be indexed, and neither the description nor the picture ever
 * gives away what a visitor could not see.
 *
 * GrowersTestCase gives one cross, one Seed Cross and Growout GO-1, all
 * added by $grower ("Gus Grower"), who is therefore a listed grower.
 */
final class PageMetaTest extends GrowersTestCase
{
    /** Where the test site says it is on the internet, for the tests that need full addresses. */
    private const SITE = 'https://registry.example.org';

    // ---- The value itself

    public function testAClosedPageDescribesNothing(): void
    {
        $meta = PageMeta::closed();

        $this->assertFalse($meta->indexable);
        $this->assertSame(null, $meta->description);
        $this->assertSame(null, $meta->imagePath);
    }

    public function testADescriptionIsOneLineAndCutAtAWholeWord(): void
    {
        $this->assertSame('Two lines, made one.', PageMeta::open("  Two lines,\n   made one. ")->description);

        $long = PageMeta::open(str_repeat('pitcher ', 60))->description;
        $this->assertTrue(mb_strlen($long) <= PageMeta::DESCRIPTION_LENGTH);
        $this->assertTrue(str_ends_with($long, 'pitcher…'), 'Cut after a whole word, with "…".');
    }

    // ---- Public pages

    public function testEveryPublicPageHasADescriptionAndPreviewTags(): void
    {
        foreach ($this->publicPages() as $path) {
            $response = $this->send('GET', $path);
            $head = self::head($response);

            $this->assertSame(200, $response->status(), $path);
            $this->assertFalse(str_contains($head, 'noindex'), "$path may be indexed.");
            $description = self::tag($head, 'name', 'description');
            $this->assertTrue($description !== null && mb_strlen($description) >= 40, "$path has a description.");
            $this->assertSame($description, self::tag($head, 'property', 'og:description'), $path);
            $this->assertSame('Test site', self::tag($head, 'property', 'og:site_name'), $path);
            $this->assertSame('website', self::tag($head, 'property', 'og:type'), $path);
            $this->assertTrue((self::tag($head, 'property', 'og:title') ?? '') !== '', "$path has a preview title.");
            $this->assertSame('summary', self::tag($head, 'name', 'twitter:card'), $path);
        }
    }

    public function testADescriptionIsTheSameWhoeverIsSignedIn(): void
    {
        // A preview is made by a visitor that is not signed in, so nothing in it may depend on the viewer.
        foreach ($this->publicPages() as $path) {
            $forVisitor = self::tag(self::head($this->send('GET', $path)), 'name', 'description');

            foreach ([$this->grower, $this->moderator, $this->admin] as $viewer) {
                $this->assertSame($forVisitor, self::tag(self::head($this->send('GET', $path, $viewer)), 'name', 'description'), $path);
            }
        }
    }

    public function testARecordsDescriptionNamesTheRecord(): void
    {
        $plant = $this->plant('Copper Crown');
        $described = fn (string $path): string => (string) self::tag(self::head($this->send('GET', $path)), 'name', 'description');

        $this->assertTrue(str_contains($described($this->cross->path()), 'DC-000001, the Directional Cross S. flava × S. purpurea'));
        $this->assertTrue(str_contains($described($this->seedCross->path()), 'SC-000001, a Seed Cross of S. flava × S. purpurea (DC-000001)'));
        $this->assertTrue(str_contains($described($this->growout->path()), 'GO-000001, a Growout of seed from SC-000001'));
        $this->assertSame(
            $plant->code() . ' Copper Crown, a Sarracenia on record as Individual Plant Record: S. flava × S. purpurea.',
            $described($plant->path())
        );
        $this->assertTrue(str_contains($described('/growers/' . $this->grower->id), 'Gus Grower shares on the registry'));
    }

    public function testWhatAMemberTypedIsEscapedInTheTags(): void
    {
        // A name loses typed quotation marks on saving (D166), so only the angle brackets reach the page.
        $plant = $this->plant('"><script>alert(1)</script>');
        $head = self::head($this->send('GET', $plant->path()));

        $this->assertFalse(str_contains($head, '<script>alert'), 'A name cannot end the tag it is written in.');
        $this->assertTrue(str_contains($head, '&gt;&lt;script&gt;alert(1)&lt;/script&gt;'));
    }

    // ---- Pages that ask not to be indexed

    public function testPagesThatAreNotPublicAskNotToBeIndexedAndDescribeNothing(): void
    {
        $plant = $this->plant('Copper Crown');
        $copy = $this->copyIdOf($plant);

        $closed = [
            ['/sign-in', null],
            ['/register', null],
            ['/account', $this->grower],
            ['/my/collection', $this->grower],
            ['/my/requests', $this->grower],
            ['/reviews', $this->moderator],
            ['/admin', $this->admin],
            ['/crosses/new', $this->grower],
            [$plant->path() . '/edit', $this->grower],
            // One member's record of a plant: left closed (D154 point 2; D161 point 4 opened only a photo's page).
            ['/copies/' . $copy, null],
        ];
        foreach ($closed as [$path, $viewer]) {
            $response = $this->send('GET', $path, $viewer);

            $this->assertSame(200, $response->status(), $path);
            $this->assertClosed($response, $path);
        }
    }

    public function testANotFoundPageAsksNotToBeIndexed(): void
    {
        $notListed = $this->member('Nell Notlisted');

        foreach (['/no-such-page', '/plants/SARR-999999', '/crosses/DC-999999', '/growers/999999', '/growers/' . $notListed->id] as $path) {
            $response = $this->send('GET', $path);

            $this->assertSame(404, $response->status(), $path);
            $this->assertClosed($response, $path);
        }
        $this->assertFalse(str_contains($this->send('GET', '/growers/' . $notListed->id)->body(), 'Nell Notlisted'));
    }

    public function testOtherRefusalsAndARemovedPlantAskNotToBeIndexed(): void
    {
        $plant = $this->plant('Entered Twice');
        $this->app()->plantRepository()->markRemoved($plant->id, $this->grower->id, 'Entered twice.');

        $removed = $this->send('GET', $plant->path());
        $this->assertSame(410, $removed->status());
        $this->assertClosed($removed, 'a removed plant');

        $refused = $this->send('GET', '/admin', $this->grower);
        $this->assertSame(403, $refused->status());
        $this->assertClosed($refused, 'a page the viewer may not open');
    }

    // ---- The page's address and its picture

    public function testWithoutAPublicAddressNoAddressAndNoPictureAreWritten(): void
    {
        $plant = $this->plant('Copper Crown');
        $this->photo($this->grower, 'grower_copy', $this->copyIdOf($plant));
        $head = self::head($this->send('GET', $plant->path()));

        // A preview cannot use an address that starts with "/", so none is given.
        $this->assertSame(null, self::tag($head, 'property', 'og:url'));
        $this->assertSame(null, self::tag($head, 'property', 'og:image'));
        $this->assertSame('summary', self::tag($head, 'name', 'twitter:card'));
    }

    public function testAPlantsPreviewShowsItsAddressAndItsPublicMainPhoto(): void
    {
        $plant = $this->plant('Copper Crown');
        $photo = $this->photo($this->grower, 'grower_copy', $this->copyIdOf($plant));
        $head = self::head($this->sendToPublicSite($plant->path(), ['photos' => '2']));

        $this->assertSame(self::SITE . $plant->path(), self::tag($head, 'property', 'og:url'), 'The address, without its query.');
        $this->assertSame(self::SITE . '/photos/' . $photo, self::tag($head, 'property', 'og:image'));
        $this->assertSame('summary_large_image', self::tag($head, 'name', 'twitter:card'));
        $this->assertSame(self::SITE . '/about', self::tag(self::head($this->sendToPublicSite('/about')), 'property', 'og:url'));
    }

    public function testAPreviewNeverShowsAPhotoAVisitorCouldNotSee(): void
    {
        $plant = $this->plant('Copper Crown');
        $copy = $this->copyIdOf($plant);
        $privateReport = $this->report($this->grower, ['growout_id' => null, 'grower_copy_id' => $copy, 'is_public' => 0]);
        $hidden = [
            'private'             => $this->photo($this->grower, 'grower_copy', $copy, ['is_public' => 0]),
            'on a private report' => $this->photo($this->grower, 'report', $privateReport),
            'taken down'          => $this->photo($this->grower, 'grower_copy', $copy, ['removed_at' => '2026-01-01 00:00:00', 'removed_by' => $this->moderator->id]),
        ];

        foreach ($hidden as $why => $photoId) {
            // Pinned as the plant's main photo, which is the strongest claim a photo can have.
            $this->db->run('UPDATE plants SET main_photo_id = ? WHERE id = ?', [$photoId, $plant->id]);

            // Its uploader and a Moderator see the photo on the page; the tags are still a visitor's.
            foreach ([null, $this->grower, $this->moderator] as $viewer) {
                $head = self::head($this->sendToPublicSite($plant->path(), [], $viewer));
                $this->assertSame(null, self::tag($head, 'property', 'og:image'), "No preview of a photo that is $why.");
                $this->assertFalse(str_contains($head, '/photos/'), "A photo that is $why is not named in the head.");
            }
        }

        // With a public photo beside them, that one is the picture.
        $public = $this->photo($this->grower, 'grower_copy', $copy);
        $head = self::head($this->sendToPublicSite($plant->path()));
        $this->assertSame(self::SITE . '/photos/' . $public, self::tag($head, 'property', 'og:image'));
    }

    public function testAPublicPhotosOwnPageHasAPreviewWithThatPhoto(): void
    {
        // D161 point 4: the page a grower is most likely to share.
        $plant = $this->plant('Copper Crown');
        $copy = $this->copyIdOf($plant);
        $photo = $this->photo($this->grower, 'grower_copy', $copy, ['caption' => 'Secret caption words']);
        $path = '/photos/' . $photo . '/view';

        foreach ([null, $this->grower, $this->moderator] as $viewer) {
            $head = self::head($this->sendToPublicSite($path, [], $viewer));

            $this->assertFalse(str_contains($head, 'noindex'), 'A public photo\'s page may be indexed.');
            $this->assertSame(self::SITE . '/photos/' . $photo, self::tag($head, 'property', 'og:image'));
            $this->assertSame(self::SITE . $path, self::tag($head, 'property', 'og:url'));
            $this->assertSame('summary_large_image', self::tag($head, 'name', 'twitter:card'));
            $this->assertSame(
                'A photo of ' . $plant->code() . ' Copper Crown, a Sarracenia on record as Individual Plant Record.',
                self::tag($head, 'name', 'description')
            );
            // Neither the caption nor the uploader's name goes into the tags (D154 point 3).
            $this->assertFalse(str_contains($head, 'Secret caption') || str_contains($head, 'Gus'), 'No caption or name in the head.');
        }

        // A Growout's photo names the Growout.
        $growoutPhoto = $this->photo($this->grower, 'growout', $this->growout->id);
        $head = self::head($this->sendToPublicSite('/photos/' . $growoutPhoto . '/view'));
        $this->assertTrue(str_contains((string) self::tag($head, 'name', 'description'), 'A photo from Growout GO-000001'));
        $this->assertSame(self::SITE . '/photos/' . $growoutPhoto, self::tag($head, 'property', 'og:image'));
    }

    public function testAPhotoPageAVisitorCannotSeeStaysClosedForItsUploaderAndAModerator(): void
    {
        $plant = $this->plant('Copper Crown');
        $copy = $this->copyIdOf($plant);
        $privateReport = $this->report($this->grower, ['growout_id' => null, 'grower_copy_id' => $copy, 'is_public' => 0]);
        $hidden = [
            'private'             => $this->photo($this->grower, 'grower_copy', $copy, ['is_public' => 0]),
            'on a private report' => $this->photo($this->grower, 'report', $privateReport),
        ];

        foreach ($hidden as $why => $photoId) {
            foreach ([$this->grower, $this->moderator] as $viewer) {
                $response = $this->sendToPublicSite('/photos/' . $photoId . '/view', [], $viewer);

                $this->assertSame(200, $response->status(), "The uploader and a Moderator see a photo that is $why.");
                $this->assertClosed($response, "The page of a photo that is $why");
            }
        }
    }

    public function testAPreviewNeverNamesAHolderWhoHidesTheirName(): void
    {
        $plant = $this->plant('Copper Crown');
        $holder = $this->member('Hester Hidden');
        $copy = $this->copyOf($plant, $holder, ['show_holder' => 0]);
        $this->photo($holder, 'grower_copy', $copy);

        // The holder and a Moderator read the name on the page; no viewer gets it in the tags.
        foreach ([null, $holder, $this->moderator] as $viewer) {
            $head = self::head($this->sendToPublicSite($plant->path(), [], $viewer));
            $this->assertFalse(str_contains($head, 'Hester'), 'The head of the page does not name the holder.');
        }
    }

    public function testHomeShowsTheFeaturedPlantsPhoto(): void
    {
        $this->assertSame(null, self::tag(self::head($this->sendToPublicSite('/')), 'property', 'og:image'), 'No featured plant, no picture.');

        $plant = $this->plant('Copper Crown');
        $this->db->run("UPDATE plants SET stage = 'select' WHERE id = ?", [$plant->id]);
        $photo = $this->photo($this->grower, 'grower_copy', $this->copyIdOf($plant));

        $this->assertSame(self::SITE . '/photos/' . $photo, self::tag(self::head($this->sendToPublicSite('/')), 'property', 'og:image'));
    }

    public function testAPublicAddressThatIsNotOneIsIgnored(): void
    {
        foreach (['registry.example.org', 'javascript:alert(1)', 'https://registry.example.org/folder', 'https://x" onload="y'] as $setting) {
            $head = self::head($this->sendToPublicSite('/about', [], null, $setting));

            $this->assertSame(null, self::tag($head, 'property', 'og:url'), "Not an address of a site: $setting");
            $this->assertFalse(str_contains($head, 'onload'), $setting);
        }
        // A trailing slash is only tidied away.
        $head = self::head($this->sendToPublicSite('/about', [], null, self::SITE . '/'));
        $this->assertSame(self::SITE . '/about', self::tag($head, 'property', 'og:url'));
    }

    // ---- Helpers

    /** @return list<string> one address of every kind of public page */
    private function publicPages(): array
    {
        return [
            '/', '/about', '/crosses', $this->cross->path(), $this->seedCross->path(), $this->growout->path(),
            '/plants', $this->plant('Copper Crown')->path(), '/growers', '/growers/' . $this->grower->id,
        ];
    }

    /** The copy the picker of a plant was given with it ($grower's). */
    private function copyIdOf(Plant $plant): int
    {
        return (int) $this->db->fetchValue(
            'SELECT id FROM grower_copies WHERE plant_id = ? AND user_id = ?',
            [$plant->id, $this->grower->id]
        );
    }

    /**
     * A GET to a site that knows its public address (the setting app.public_url).
     *
     * @param array<string, mixed> $query
     */
    private function sendToPublicSite(string $path, array $query = [], ?User $viewer = null, string $publicUrl = self::SITE): Response
    {
        $app = $this->app($viewer, ['app' => [
            'name' => 'Test site', 'base_url' => '', 'debug' => false, 'timezone' => 'UTC',
            'display_timezone' => 'America/Los_Angeles', 'public_url' => $publicUrl,
        ]]);

        return $app->handle(new Request('GET', $path, $query, [], [], '', false, ['User-Agent' => self::BROWSER]));
    }

    /** A closed page: it asks not to be indexed and has no description and no preview tag. */
    private function assertClosed(Response $response, string $what): void
    {
        $head = self::head($response);

        $this->assertSame('noindex', self::tag($head, 'name', 'robots'), "$what asks not to be indexed.");
        $this->assertSame(null, self::tag($head, 'name', 'description'), "$what has no description.");
        $this->assertFalse(str_contains($head, 'og:') || str_contains($head, 'twitter:'), "$what has no preview tags.");
    }

    /** The page's <head>. */
    private static function head(Response $response): string
    {
        $end = strpos($response->body(), '</head>');

        return $end === false ? '' : substr($response->body(), 0, $end);
    }

    /**
     * The content of a <meta> tag as a browser reads it, or null when the
     * page has no such tag.
     *
     * @param string $attribute 'name' or 'property'
     */
    private static function tag(string $head, string $attribute, string $value): ?string
    {
        $pattern = '/<meta ' . $attribute . '="' . preg_quote($value, '/') . '" content="([^"]*)">/';

        return preg_match($pattern, $head, $found) === 1
            ? html_entity_decode($found[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')
            : null;
    }
}
