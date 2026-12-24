<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Photos;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Photos\Photo;
use SarrSelectReg\Photos\PhotoReader;
use SarrSelectReg\Photos\PhotoSectionReader;
use SarrSelectReg\Photos\PhotoSubject;
use SarrSelectReg\Reports\ReportKind;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\User;

/**
 * Photo pages and picture files, sent through App::handle(). The sample chain
 * (DC-1 > SC-1 > GO-1, added by $grower) comes from ControllerTestCase.
 *
 * SARR-000001 was picked out of GO-1 by $grower, who holds copy 1 of it, with
 * the clone "bog bed" (clone 1) listed. Report 1 is $grower's public note on
 * that copy. The uploaded pictures are drawn here and kept in a temporary
 * folder that tearDown() empties.
 */
final class PhotoControllerTest extends ControllerTestCase
{
    /** @var list<string> temporary upload files to delete */
    private array $uploads = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $this->app()->growerCopyCloneService()->add($this->grower, 1, 'bog bed');
        $this->app()->reportService()->addToCopy($this->grower, 1, ReportKind::Note, ['report_date' => ['year' => '2026'], 'body' => 'Copy note text.'], []);
    }

    public function tearDown(): void
    {
        array_map('unlink', array_filter($this->uploads, 'is_file'));
        $this->uploads = [];
        parent::tearDown();
    }

    public function testTheHolderAddsPhotosAndTheyShowOnTheCopyPlantAndListPages(): void
    {
        $form = $this->send('GET', '/copies/1/photos/new', $this->grower)->body();
        $this->assertTrue(str_contains($form, 'enctype="multipart/form-data"') && str_contains($form, 'name="photos[]"'));
        $this->assertTrue(str_contains($form, 'bog bed'), 'The copy lists a clone, so the form offers it (D60).');
        $this->assertTrue(str_contains($form, 'js/photo-upload.js'), 'The HEIC converter script is on the page (D45).');

        $response = $this->upload('/copies/1/photos/new', $this->grower, [$this->picture(), $this->picture()], [
            'caption' => 'First pitchers', 'taken_date' => ['year' => '2026', 'month' => '5'], 'clone_id' => '1',
        ]);
        $this->assertRedirect($response, '/copies/1');

        $rows = $this->db->fetchAll('SELECT entity_type, entity_id, clone_id, caption, taken_date, is_public, watermarked, width, height, uploaded_by FROM photos ORDER BY id');
        $this->assertSame(2, count($rows));
        $this->assertSame([
            'entity_type' => 'grower_copy', 'entity_id' => 1, 'clone_id' => 1, 'caption' => 'First pitchers', 'taken_date' => '2026-05',
            'is_public' => 1, 'watermarked' => 0, 'width' => 600, 'height' => 400, 'uploaded_by' => $this->grower->id,
        ], $rows[0]);
        $this->assertSame(4, count(glob(self::photoFolder() . '/*.jpg')), 'A display copy and a thumbnail for each.');
        $this->assertSame(2, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'photo' AND action = 'create'"));

        $copyPage = $this->send('GET', '/copies/1')->body();
        $this->assertTrue(str_contains($copyPage, 'src="/photos/1/thumb"') && str_contains($copyPage, 'src="/photos/2/thumb"'));
        $this->assertTrue(str_contains($copyPage, 'First pitchers') && str_contains($copyPage, 'May 2026') && str_contains($copyPage, 'clone: bog bed'));
        $this->assertFalse(str_contains($copyPage, '/photos/new') || str_contains($copyPage, '/photos/1/edit'), 'Nothing to add or change for a visitor.');
        $this->assertTrue(str_contains($this->send('GET', '/copies/1', $this->grower)->body(), 'href="/photos/1/edit"'));

        // The plant page: the newest public photo in the header card (D48, D159), and all of them in the strip.
        $plantPage = $this->send('GET', '/plants/SARR-000001')->body();
        $this->assertTrue(str_contains($plantPage, 'class="plant-header__photo" href="/photos/2/view"') && str_contains($plantPage, 'src="/photos/2/thumb"'));
        $this->assertTrue(str_contains($plantPage, 'src="/photos/1/thumb"') && str_contains($plantPage, 'href="/copies/1">their record'));
        $this->assertFalse(str_contains($plantPage, '/photos/new'), 'Photos are added on the copy, not on the plant.');

        // The lists carry the main photo's thumbnail.
        $this->assertTrue(str_contains($this->send('GET', '/plants')->body(), 'class="list-thumb" src="/photos/2/thumb"'));
        $this->assertTrue(str_contains($this->send('GET', '/my/collection', $this->grower)->body(), 'class="list-thumb" src="/photos/2/thumb"'));
    }

    public function testThePictureFilesAreJpegsSentThroughTheSite(): void
    {
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture(3000, 1500)]);

        $full = $this->send('GET', '/photos/1');
        $this->assertSame(200, $full->status());
        $this->assertSame('image/jpeg', $full->header('Content-Type'));
        $this->assertTrue(str_starts_with((string) $full->header('Cache-Control'), 'private'), 'Never kept by a shared cache.');
        $this->assertSame([2000, 1000], array_slice(getimagesizefromstring($full->body()), 0, 2));
        $this->assertSame([400, 400], array_slice(getimagesizefromstring($this->send('GET', '/photos/1/thumb')->body()), 0, 2));

        $this->assertSame(404, $this->send('GET', '/photos/99')->status());
        $this->assertSame(404, $this->send('GET', '/photos/abc/thumb')->status());
    }

    public function testAPhotoNotEveryoneMaySeeIsAskedForEachTime(): void
    {
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture()]);
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture()], ['is_private' => '1']);

        // Public: kept for an hour, no questions.
        $public = $this->send('GET', '/photos/1/thumb', $this->grower);
        $this->assertTrue(str_contains((string) $public->header('Cache-Control'), 'max-age='));
        $this->assertSame(null, $public->header('ETag'));

        // Private: kept, but asked for before each use (D127).
        $private = $this->send('GET', '/photos/2/thumb', $this->grower);
        $this->assertSame(200, $private->status());
        $this->assertSame('private, no-cache', $private->header('Cache-Control'));
        $mark = (string) $private->header('ETag');
        $this->assertTrue($mark !== '');

        // The uploader's browser asks again with the mark: unchanged, nothing sent.
        $again = $this->send('GET', '/photos/2/thumb', $this->grower, [], [], true, [], ['If-None-Match' => $mark]);
        $this->assertSame(304, $again->status());
        $this->assertSame('', $again->body());
        // Another mark, or none: the file itself.
        $this->assertSame(200, $this->send('GET', '/photos/2/thumb', $this->grower, [], [], true, [], ['If-None-Match' => '"other"'])->status());

        // Someone who may not see it gets nothing, with the mark or without.
        $this->assertSame(404, $this->send('GET', '/photos/2/thumb', $this->otherGrower, [], [], true, [], ['If-None-Match' => $mark])->status());
        $this->assertSame(404, $this->send('GET', '/photos/2/thumb', null, [], [], true, [], ['If-None-Match' => $mark])->status());

        // A photo made private later is asked for each time from then on.
        $this->send('POST', '/photos/1/edit', $this->grower, ['caption' => '', 'is_private' => '1']);
        $this->assertSame('private, no-cache', $this->send('GET', '/photos/1/thumb', $this->grower)->header('Cache-Control'));
    }

    public function testWhoMayAddPhotos(): void
    {
        // A grower copy: its holder only, as for notes.
        foreach ([$this->otherGrower, $this->moderator] as $notHolder) {
            $this->assertSame(403, $this->send('GET', '/copies/1/photos/new', $notHolder)->status());
            $this->assertSame(403, $this->upload('/copies/1/photos/new', $notHolder, [$this->picture()])->status());
        }
        $this->assertSame(303, $this->send('GET', '/copies/1/photos/new')->status(), 'A visitor is sent to sign in.');

        // A Growout: whoever may edit it.
        $this->assertSame(403, $this->upload('/growouts/GO-000001/photos/new', $this->otherGrower, [$this->picture()])->status());
        $this->assertRedirect($this->upload('/growouts/GO-000001/photos/new', $this->grower, [$this->picture()]), '/growouts/GO-000001');
        $this->assertRedirect($this->upload('/growouts/GO-000001/photos/new', $this->moderator, [$this->picture()]), '/growouts/GO-000001');
        $growoutPage = $this->send('GET', '/growouts/GO-000001')->body();
        $this->assertTrue(str_contains($growoutPage, 'src="/photos/1/thumb"') && str_contains($growoutPage, 'src="/photos/2/thumb"'));

        // A note or grow report: its author only; the photos are then shown with it, on the page of its copy.
        $this->assertSame(403, $this->upload('/reports/1/photos/new', $this->moderator, [$this->picture()])->status());
        $this->assertRedirect($this->upload('/reports/1/photos/new', $this->grower, [$this->picture()]), '/copies/1');
        $copyPage = $this->send('GET', '/copies/1', $this->grower)->body();
        $this->assertTrue(str_contains($copyPage, 'src="/photos/3/thumb"') && str_contains($copyPage, 'href="/reports/1/photos/new"'));
        $this->assertTrue(str_contains($this->send('GET', '/plants/SARR-000001')->body(), 'src="/photos/3/thumb"'));

        $this->assertSame(3, (int) $this->db->fetchValue('SELECT COUNT(*) FROM photos'));
        $this->assertSame(404, $this->send('GET', '/copies/99/photos/new', $this->grower)->status());
    }

    public function testTheUsablePhotosAreSavedAndTheOthersAreNamed(): void
    {
        $text = $this->tempFile();
        file_put_contents($text, 'Not a picture.');

        $app = $this->app($this->grower);
        $result = $app->photoUploadService()->upload($this->grower, PhotoSubject::GrowerCopy, 1, [
            ['name' => 'good.jpg', 'path' => $this->picture(), 'error' => UPLOAD_ERR_OK, 'size' => 100],
            ['name' => 'notes.txt', 'path' => $text, 'error' => UPLOAD_ERR_OK, 'size' => 14],
            ['name' => 'huge.jpg', 'path' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0],
            ['name' => 'also-good.jpg', 'path' => $this->picture(), 'error' => UPLOAD_ERR_OK, 'size' => 100],
        ], []);

        $this->assertSame(2, $result['saved'], 'The two usable photos are saved (D69).');
        $this->assertSame(2, count($result['problems']));
        $this->assertTrue(str_contains($result['problems'][0], '"notes.txt" is not a JPEG, PNG or WebP image'));
        $this->assertSame('"huge.jpg" is larger than 20 MB.', $result['problems'][1]);
        $this->assertSame(2, (int) $this->db->fetchValue('SELECT COUNT(*) FROM photos'));
        $this->assertSame(4, count(glob(self::photoFolder() . '/*.jpg')));

        // Through the page: the photo is added and the page it lands on can say what was not.
        $this->assertRedirect($this->upload('/copies/1/photos/new', $this->grower, [$this->picture(), $text]), '/copies/1');
        $this->assertSame(3, (int) $this->db->fetchValue('SELECT COUNT(*) FROM photos'));
    }

    /** D202: a member adds at most 'photos.daily_limit' photos in 24 hours; Moderators and Admins have no limit. */
    public function testAMemberAddsAtMostTheDailyLimitOfPhotos(): void
    {
        $limited = ['photos' => ['daily_limit' => 3]];
        $service = $this->app($this->grower, $limited)->photoUploadService();
        $file = fn (): array => ['name' => 'p.jpg', 'path' => $this->picture(), 'error' => UPLOAD_ERR_OK, 'size' => 100];

        $this->assertSame(3, $service->photosLeftToday($this->grower));
        $service->upload($this->grower, PhotoSubject::GrowerCopy, 1, [$file(), $file()], []);
        $this->assertSame(1, $service->photosLeftToday($this->grower));

        // Two more would pass the limit: refused before any file is opened, nothing saved.
        $error = $this->assertThrows(ValidationException::class, fn () => $service->upload($this->grower, PhotoSubject::GrowerCopy, 1, [$file(), $file()], []));
        $this->assertSame('You can add 1 more photo today (at most 3 in 24 hours). You chose 2. Choose fewer, or add the rest later.', $error->errors()['photos']);
        $this->assertSame(2, (int) $this->db->fetchValue('SELECT COUNT(*) FROM photos'));

        $service->upload($this->grower, PhotoSubject::GrowerCopy, 1, [$file()], []);
        $error = $this->assertThrows(ValidationException::class, fn () => $service->upload($this->grower, PhotoSubject::GrowerCopy, 1, [$file()], []));
        $this->assertSame('You have added 3 photos in the last 24 hours, the most a member can add in a day. Please add these later.', $error->errors()['photos']);

        // The upload page says how many are left.
        $form = $this->app($this->grower, $limited)->handle(new \SarrSelectReg\Core\Request('GET', '/copies/1/photos/new', [], [], [], '', false, ['User-Agent' => self::BROWSER]))->body();
        $this->assertTrue(str_contains($form, 'A member can add up to 3 photos in 24 hours; you can add 0 more now.'));

        // Photos added more than 24 hours ago no longer count.
        $this->db->run('UPDATE photos SET created_at = ?', [Clock::secondsAgo(86400 + 60)]);
        $this->assertSame(3, $service->photosLeftToday($this->grower));

        // A Moderator has no limit, and the page says nothing of one.
        $this->assertSame(null, $service->photosLeftToday($this->moderator));
        // Nor has anyone when the limit is 0 (the tests' own setting).
        $this->assertSame(null, $this->app($this->grower)->photoUploadService()->photosLeftToday($this->grower));
        $this->assertFalse(str_contains($this->send('GET', '/copies/1/photos/new', $this->grower)->body(), 'photos in 24 hours'));
    }

    public function testEachPhotoGetsItsOwnDateUnlessOneIsTypedForAll(): void
    {
        $dated = $this->picture();
        ImageResizerTest::addCameraData($dated, 1, '2026:05:12 14:03:55');

        // Each photo's own date box, as the upload page filled it and the member left or changed it:
        // a full day, a month, and two emptied. The emptied box of the dated photo stays empty.
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture(), $this->picture(), $dated, $this->picture()], [
            'photo_dates' => ['2025-08-03', '2025-08', '', ''],
        ]);
        $this->assertSame(['2025-08-03', '2025-08', null, null], $this->db->fetchColumn('SELECT taken_date FROM photos ORDER BY id'));

        // The date for the whole upload fills only the photos whose own box is empty.
        $this->upload('/copies/1/photos/new', $this->grower, [$dated, $this->picture()], [
            'taken_date' => ['year' => '2024', 'approx' => '1'], 'photo_dates' => ['2025-08-03', ''],
        ]);
        $this->assertSame(
            [['taken_date' => '2025-08-03', 'taken_date_approx' => 0], ['taken_date' => '2024', 'taken_date_approx' => 1]],
            $this->db->fetchAll('SELECT taken_date, taken_date_approx FROM photos WHERE id > 4 ORDER BY id')
        );

        // Without the boxes (no JavaScript) the server reads the camera's date from a JPEG itself.
        $this->upload('/copies/1/photos/new', $this->grower, [$dated, $this->picture()]);
        $this->assertSame(['2026-05-12', null], $this->db->fetchColumn('SELECT taken_date FROM photos WHERE id > 6 ORDER BY id'));

        // A box that holds no date stops the upload before anything is saved.
        foreach (['yesterday', '2025-02-31', '1700'] as $notADate) {
            $refused = $this->upload('/copies/1/photos/new', $this->grower, [$this->picture(), $this->picture()], ['photo_dates' => ['', $notADate]]);
            $this->assertTrue($refused->status() === 422 && str_contains($refused->body(), 'The date of photo 2'), $notADate);
        }
        $this->assertSame(8, (int) $this->db->fetchValue('SELECT COUNT(*) FROM photos'));
        // And each photo's date can be changed afterwards.
        $this->assertTrue(str_contains($this->send('GET', '/photos/1/edit', $this->grower)->body(), 'value="2025"'));
    }

    public function testAPictureWithAScriptAddedAfterItIsRefusedThroughThePage(): void
    {
        // D161 point 10: refused with a message; nothing stored, no row.
        $tampered = $this->picture();
        file_put_contents($tampered, '<?php system($_GET["c"]); ?>', FILE_APPEND);

        $refused = $this->upload('/copies/1/photos/new', $this->grower, [$tampered]);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'has something added after the picture') && str_contains($refused->body(), 'No photos were saved.'));
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM photos'));
        $this->assertSame([], glob(self::photoFolder() . '/*.jpg'));
    }

    public function testAnUploadWithNothingUsableSavesNothing(): void
    {
        $text = $this->tempFile();
        file_put_contents($text, 'Not a picture.');

        $refused = $this->upload('/copies/1/photos/new', $this->grower, [$text], ['caption' => 'Kept in the form']);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'is not a JPEG, PNG or WebP image') && str_contains($refused->body(), 'No photos were saved.'));
        $this->assertTrue(str_contains($refused->body(), 'value="Kept in the form"'));

        $none = $this->upload('/copies/1/photos/new', $this->grower, []);
        $this->assertTrue($none->status() === 422 && str_contains($none->body(), 'Choose at least one photo.'));

        $tooMany = $this->upload('/copies/1/photos/new', $this->grower, array_fill(0, 11, $text));
        $this->assertTrue($tooMany->status() === 422 && str_contains($tooMany->body(), 'At most 10 photos can be added at once, and you chose more. No photos were saved.'));

        // PHP itself refuses a file over the size limit and says so with an error number.
        $tooLarge = $this->send('POST', '/copies/1/photos/new', $this->grower, [], [], true, ['photos' => [
            'name' => ['huge.jpg'], 'tmp_name' => [''], 'error' => [UPLOAD_ERR_INI_SIZE], 'size' => [0],
        ]]);
        $this->assertTrue($tooLarge->status() === 422 && str_contains($tooLarge->body(), '&quot;huge.jpg&quot; is larger than 20 MB.'));

        $otherCopysClone = $this->upload('/growouts/GO-000001/photos/new', $this->grower, [$this->picture()], ['clone_id' => '1']);
        $this->assertSame(422, $otherCopysClone->status(), 'Only a photo of that grower copy can show its clone.');

        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM photos'));
        $this->assertSame([], glob(self::photoFolder() . '/*.jpg') ?: [], 'No file is left behind.');
    }

    public function testAPrivatePhotoIsSeenByItsUploaderModeratorsAndAdminsOnly(): void
    {
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture()], ['is_private' => '1']);

        foreach ([null, $this->otherGrower] as $viewer) {
            $this->assertSame(404, $this->send('GET', '/photos/1', $viewer)->status(), 'The picture file itself is refused.');
            $this->assertSame(404, $this->send('GET', '/photos/1/thumb', $viewer)->status());
            foreach (['/copies/1', '/plants/SARR-000001', '/plants'] as $path) {
                $this->assertFalse(str_contains($this->send('GET', $path, $viewer)->body(), '/photos/1'), $path);
            }
        }
        foreach ([$this->grower, $this->moderator, $this->admin] as $viewer) {
            $this->assertSame(200, $this->send('GET', '/photos/1', $viewer)->status(), $viewer->displayName);
            $this->assertTrue(str_contains($this->send('GET', '/copies/1', $viewer)->body(), 'src="/photos/1/thumb"'));
        }
        // A private photo is nobody's main photo, also not for those who may see it.
        $this->assertTrue(str_contains($this->send('GET', '/plants/SARR-000001', $this->grower)->body(), 'plant-header__photo--none'));
    }

    public function testAPhotoOfAReportIsSeenOnlyByThoseWhoMayReadTheReport(): void
    {
        $reports = $this->app()->reportService();
        $reports->addToCopy($this->grower, 1, ReportKind::Note, ['report_date' => ['year' => '2026'], 'body' => 'Draft.', 'visibility' => 'draft'], []);
        $reports->addToCopy($this->grower, 1, ReportKind::Note, ['report_date' => ['year' => '2026'], 'body' => 'Private.', 'visibility' => 'private'], []);
        $this->upload('/reports/1/photos/new', $this->grower, [$this->picture()]);
        $this->upload('/reports/2/photos/new', $this->grower, [$this->picture()]);
        $this->upload('/reports/3/photos/new', $this->grower, [$this->picture()]);

        $sees = fn (?User $viewer, int $photo): bool => $this->send('GET', "/photos/$photo", $viewer)->status() === 200;
        $this->assertSame([true, false, false], [$sees(null, 1), $sees(null, 2), $sees(null, 3)], 'A visitor: the public report only.');
        $this->assertSame([true, false, true], [$sees($this->moderator, 1), $sees($this->moderator, 2), $sees($this->moderator, 3)], 'A Moderator: not the draft (D58).');
        $this->assertSame([true, true, true], [$sees($this->grower, 1), $sees($this->grower, 2), $sees($this->grower, 3)], 'The author: all.');
        $this->assertSame(404, $this->send('GET', '/photos/2/edit', $this->moderator)->status(), 'Nor can a Moderator change what they cannot see.');

        // Striking the report out hides its photo with it, and closes it to new photos.
        $reports->strike($this->moderator, 1, 'Wrong plant');
        $this->assertSame([false, true, true], [$sees(null, 1), $sees($this->moderator, 1), $sees($this->grower, 1)]);
        $this->assertFalse(str_contains($this->send('GET', '/plants/SARR-000001')->body(), '/photos/'));
        $this->assertSame(403, $this->send('GET', '/reports/1/photos/new', $this->grower)->status());
    }

    public function testWhileThePlantRecordIsRemovedOnlyModeratorsAndAdminsSeeItsPhotos(): void
    {
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture()]);
        $this->app()->plantRemovalService()->remove($this->moderator, 1, 'Entered twice');

        foreach ([null, $this->grower, $this->otherGrower] as $viewer) {
            $this->assertSame(404, $this->send('GET', '/photos/1', $viewer)->status());
            $this->assertFalse(str_contains($this->send('GET', '/plants/SARR-000001', $viewer)->body(), '/photos/1'));
        }
        $this->assertSame(403, $this->send('GET', '/copies/1/photos/new', $this->grower)->status());

        // Moderators and Admins still see them, on the page that says the record was removed (D71) ...
        foreach ([$this->moderator, $this->admin] as $viewer) {
            $this->assertSame(200, $this->send('GET', '/photos/1', $viewer)->status());
            $page = $this->send('GET', '/plants/SARR-000001', $viewer)->body();
            $this->assertTrue(str_contains($page, 'src="/photos/1/thumb"') && !str_contains($page, '/photos/1/edit'));
        }
        // ... but change nothing until it is restored.
        $this->assertSame(403, $this->send('POST', '/photos/1/remove', $this->moderator, ['reason' => 'Tidying'])->status());
        $this->assertSame(1, count(glob(self::photoFolder() . '/*_thumb.jpg')));
    }

    public function testAPhotoHasAPageThatCountsItsViews(): void
    {
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture()], ['caption' => 'First pitchers']);

        $page = $this->send('GET', '/photos/1/view');
        $this->assertSame(200, $page->status());
        $this->assertTrue(str_contains($page->body(), 'src="/photos/1"') && str_contains($page->body(), 'First pitchers'));
        $this->assertTrue(str_contains($page->body(), 'Sign in to vote') && str_contains($page->body(), 'href="/plants/SARR-000001"'));
        $this->assertTrue(str_contains($this->send('GET', '/copies/1')->body(), 'href="/photos/1/view"'), 'The thumbnail leads to the page.');

        $this->send('GET', '/photos/1/view', $this->otherGrower);
        $this->send('GET', '/photos/1/view', $this->grower);
        $this->assertSame(2, (int) $this->db->fetchValue('SELECT view_count FROM photos WHERE id = 1'), 'The uploader looking at their own photo is not counted (D73).');

        // A private photo has no page for others, and is not counted.
        $this->send('POST', '/photos/1/edit', $this->grower, ['caption' => 'First pitchers', 'is_private' => '1']);
        $this->assertSame(404, $this->send('GET', '/photos/1/view', $this->otherGrower)->status());
        $this->assertSame(404, $this->send('GET', '/photos/99/view')->status());
        $this->assertSame(2, (int) $this->db->fetchValue('SELECT view_count FROM photos WHERE id = 1'));
    }

    public function testMembersVoteOncePerPhotoAndNotForTheirOwn(): void
    {
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture()]);

        $this->assertSame(403, $this->send('POST', '/photos/1/vote', $this->grower)->status(), 'Not for your own photo (D49).');
        $this->assertTrue($this->send('POST', '/photos/1/vote')->status() !== 200 && $this->votes(1) === 0, 'A visitor signs in first.');
        $this->assertFalse(str_contains($this->send('GET', '/photos/1/view', $this->grower)->body(), '/photos/1/vote'));

        $this->assertTrue(str_contains($this->send('GET', '/photos/1/view', $this->otherGrower)->body(), 'Vote for this photo'));
        $this->assertRedirect($this->send('POST', '/photos/1/vote', $this->otherGrower), '/photos/1/view');
        $this->send('POST', '/photos/1/vote', $this->moderator);
        $this->assertSame(2, $this->votes(1));
        $this->assertTrue(str_contains($this->send('GET', '/photos/1/view', $this->otherGrower)->body(), 'Take my vote back'));
        $this->assertTrue(str_contains($this->send('GET', '/copies/1', $this->otherGrower)->body(), '2 votes (yours too)'));

        // Sent twice (a double click) the vote stays; vote=0 takes it back.
        $this->send('POST', '/photos/1/vote', $this->otherGrower, ['vote' => '1']);
        $this->assertSame(2, $this->votes(1));
        $this->send('POST', '/photos/1/vote', $this->otherGrower, ['vote' => '0']);
        $this->assertSame(1, $this->votes(1));
        $this->assertSame(0, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'photo' AND action <> 'create'"), 'Votes are not in the change log.');

        // No vote for a photo the member may not see.
        $this->send('POST', '/photos/1/edit', $this->grower, ['caption' => '', 'is_private' => '1']);
        $this->assertSame(404, $this->send('POST', '/photos/1/vote', $this->otherGrower)->status());
    }

    public function testPhotosAreListedByVotesThenNewOnesThenViews(): void
    {
        // Photos 1 to 4 of one copy. 1 is old with many views, 2 is old with a vote, 3 is old, 4 is new.
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture(), $this->picture(), $this->picture(), $this->picture()]);
        $this->db->run("UPDATE photos SET created_at = '2020-01-01 00:00:00' WHERE id <= 3");
        $this->db->run('UPDATE photos SET view_count = 50 WHERE id = 1');
        $this->send('POST', '/photos/2/vote', $this->otherGrower);

        $page = $this->send('GET', '/copies/1')->body();
        preg_match_all('/id="photo-(\d+)"/', $page, $found);
        $this->assertSame(['2', '4', '1', '3'], $found[1], 'Most votes; then a new photo without a vote; then most views; then the newest (D73).');
        $this->assertSame(0, substr_count($page, 'class="photo-tag"'), 'A visitor is shown no photo as new (D182).');
    }

    public function testAPhotoIsNewToAMemberWhenAddedSinceTheirPreviousVisit(): void
    {
        // Photos 1 to 3 were added in 2020, photo 4 now. The other member's previous visit ended in 2021.
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture(), $this->picture(), $this->picture(), $this->picture()]);
        $this->db->run("UPDATE photos SET created_at = '2020-01-01 00:00:00' WHERE id <= 3");
        $this->db->run('DELETE FROM member_visits');
        $this->db->insert('member_visits', ['user_id' => $this->otherGrower->id, 'last_seen_at' => Clock::now(), 'previous_visit_at' => '2021-01-01 00:00:00']);

        $page = $this->send('GET', '/copies/1', $this->otherGrower)->body();
        $this->assertSame(1, substr_count($page, 'class="photo-tag"'), 'Only photo 4 is new to the member.');
        $this->assertTrue(str_contains($this->photoItem($page, 4), 'class="photo-tag"'));
        $this->assertTrue(str_contains($this->send('GET', '/photos/4/view', $this->otherGrower)->body(), '<span class="photo-tag">new</span>'), 'And on its own page.');

        // Nothing is new to its uploader, nor to a member who has had no previous visit.
        $this->assertSame(0, substr_count($this->send('GET', '/copies/1', $this->grower)->body(), 'class="photo-tag"'), 'Not their own photos.');
        $this->assertSame(0, substr_count($this->send('GET', '/copies/1', $this->moderator)->body(), 'class="photo-tag"'), 'No previous visit yet.');
    }

    public function testTheUploaderFramesTheThumbnail(): void
    {
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture(800, 400)]);
        $before = $this->send('GET', '/photos/1/thumb')->body();
        $form = $this->send('GET', '/photos/1/edit', $this->grower)->body();
        $this->assertTrue(str_contains($form, 'action="/photos/1/frame"') && str_contains($form, 'js/photo-frame.js'));

        $this->assertSame(403, $this->send('POST', '/photos/1/frame', $this->otherGrower, ['frame_x' => '0.2', 'frame_y' => '0.5', 'frame_zoom' => '2'])->status());
        $bad = $this->send('POST', '/photos/1/frame', $this->grower, ['frame_x' => '7', 'frame_y' => '0.5', 'frame_zoom' => '2']);
        $this->assertTrue($bad->status() === 422 && str_contains($bad->body(), 'Choose the square again'));
        $this->assertSame($before, $this->send('GET', '/photos/1/thumb')->body());

        $this->assertRedirect($this->send('POST', '/photos/1/frame', $this->grower, ['frame_x' => '0.2', 'frame_y' => '0.5', 'frame_zoom' => '2']), '/photos/1/edit');
        $this->assertSame(['frame_x' => 0.2, 'frame_y' => 0.5, 'frame_zoom' => 2.0], $this->db->fetchOne('SELECT frame_x, frame_y, frame_zoom FROM photos WHERE id = 1'));
        $after = $this->send('GET', '/photos/1/thumb')->body();
        $this->assertTrue($after !== $before);
        $this->assertSame([200, 200], array_slice(getimagesizefromstring($after), 0, 2), 'Half of the 400 px short side.');
        $this->assertTrue(str_contains($this->send('GET', '/copies/1')->body(), 'width="200" height="200"'), 'The page gives the thumbnail its real size.');
        $this->assertSame(['frame'], $this->db->fetchColumn("SELECT field FROM change_log WHERE entity_type = 'photo' AND action = 'edit'"));
        $this->assertTrue((bool) preg_match('#src="/photos/1/thumb\?f=[0-9a-f]{8}"#', $this->send('GET', '/copies/1')->body()), 'The address changes, so browsers fetch the new one.');

        // A Moderator gives a reason (D61).
        $refused = $this->send('POST', '/photos/1/frame', $this->moderator, ['frame_x' => '0.8', 'frame_y' => '0.5', 'frame_zoom' => '1']);
        $this->assertTrue($refused->status() === 422 && str_contains($refused->body(), 'Say why you are changing this.'));
        $this->assertRedirect($this->send('POST', '/photos/1/frame', $this->moderator, ['frame_x' => '0.8', 'frame_y' => '0.5', 'frame_zoom' => '1', 'reason' => 'Shows the pitcher']), '/photos/1/edit');
        $this->assertSame(['Shows the pitcher'], $this->db->fetchColumn("SELECT note FROM change_log WHERE entity_type = 'photo' AND action = 'moderator_edit'"));
    }

    public function testAFramedThumbnailKeepsTheWatermarkNameFromTheUpload(): void
    {
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture(800, 400), $this->picture(800, 400)], ['watermark' => '1']);
        $name = $this->grower->displayName;
        $this->assertSame([$name, $name], $this->db->fetchColumn('SELECT watermark_name FROM photos ORDER BY id'));

        // The member changes their name; then one thumbnail is framed again, with the same square as the other.
        $this->db->run("UPDATE users SET display_name = 'A Much Longer New Name' WHERE id = ?", [$this->grower->id]);
        $this->db->run('UPDATE photos SET watermark_name = ? WHERE id = 2', ['A Much Longer New Name']);
        $frame = ['frame_x' => '0.5', 'frame_y' => '0.5', 'frame_zoom' => '1'];
        $this->send('POST', '/photos/1/frame', $this->grower, $frame);
        $this->send('POST', '/photos/2/frame', $this->grower, $frame);

        $this->assertSame(
            $this->app()->photoReader()->fileFor(null, $this->app()->photoRepository()->find(1), true),
            (new \SarrSelectReg\Photos\ImageResizer())->squareThumb($this->send('GET', '/photos/1')->body(), 0.5, 0.5, 1.0, $name),
            'Photo 1 still carries the name from the day it was uploaded (D78).'
        );
        $this->assertTrue($this->send('GET', '/photos/1/thumb')->body() !== $this->send('GET', '/photos/2/thumb')->body(), 'Photo 2, stored with the other name, differs.');
    }

    public function testThePhotosCardSaysAboutTheMainPhotoOnlyWhatIsTrue(): void
    {
        $page = fn (): string => $this->send('GET', '/plants/SARR-000001', $this->grower)->body();
        $above = 'The main photo above';

        // No photos yet: nothing "above", and nothing to open.
        $body = $page();
        $this->assertTrue(str_contains($body, 'The photo with the most votes becomes its main photo, at the top of this page.'));
        $this->assertFalse(str_contains($body, $above));
        $this->assertFalse(str_contains($body, 'Open a photo to vote for it.'));

        // A photo everyone may see is the main photo.
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture()]);
        $this->assertTrue(str_contains($page(), 'The main photo above is the one with the most votes.'));

        // Made private, it can be no main photo: its grower still sees it, but no main photo is claimed.
        $this->send('POST', '/photos/1/edit', $this->grower, ['caption' => '', 'is_private' => '1']);
        $body = $page();
        $this->assertFalse(str_contains($body, 'class="plant-header__photo"'), 'No main photo at the top.');
        $this->assertTrue(str_contains($body, 'It has no main photo yet: only a photo every visitor may see can be the main photo.'));
        $this->assertFalse(str_contains($body, $above));
    }

    public function testThePlantsMainPhotoIsTheMostVotedUnlessOneIsPinned(): void
    {
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture(), $this->picture(), $this->picture()]);
        $main = fn (): string => $this->send('GET', '/plants/SARR-000001')->body();
        $this->assertTrue(str_contains($main(), 'class="plant-header__photo" href="/photos/3/view">'), 'Before any vote, the newest (D48).');

        $this->send('POST', '/photos/1/vote', $this->otherGrower);
        $this->assertTrue(str_contains($main(), 'class="plant-header__photo" href="/photos/1/view"'), 'Then the most voted.');
        $this->assertTrue(str_contains($this->send('GET', '/plants')->body(), 'src="/photos/1/thumb"'), 'In the list too.');

        // The person who added the plant pins another; others may not.
        $this->assertFalse(str_contains($this->send('GET', '/photos/2/view', $this->otherGrower)->body(), '/photos/2/main'));
        $this->assertSame(403, $this->send('POST', '/photos/2/main', $this->otherGrower, ['pin' => '1'])->status());
        $this->assertTrue(str_contains($this->send('GET', '/photos/2/view', $this->grower)->body(), 'Pin as the main photo'));
        $this->assertRedirect($this->send('POST', '/photos/2/main', $this->grower, ['pin' => '1']), '/plants/SARR-000001');
        $this->assertTrue(str_contains($main(), 'class="plant-header__photo" href="/photos/2/view"') && str_contains($main(), 'pinned by hand'));
        $this->assertSame(['main_photo_id'], $this->db->fetchColumn("SELECT field FROM change_log WHERE entity_type = 'plant' AND field = 'main_photo_id'"));

        // A pinned photo that is made private no longer stands for the plant; its pin can only be removed.
        $this->send('POST', '/photos/2/edit', $this->grower, ['caption' => '', 'is_private' => '1']);
        $this->assertTrue(str_contains($main(), 'class="plant-header__photo" href="/photos/1/view"') && !str_contains($main(), 'pinned by hand'));
        $page = $this->send('GET', '/photos/2/view', $this->grower)->body();
        $this->assertTrue(str_contains($page, 'Remove the pin') && !str_contains($page, 'Pin as the main photo'));
        // Another member is told nothing about a photo they may not see.
        $this->assertSame(404, $this->send('POST', '/photos/2/main', $this->otherGrower, ['pin' => '1'])->status());
        // A private photo that is not pinned cannot be pinned.
        $this->send('POST', '/photos/2/main', $this->grower, ['pin' => '0']);
        $this->assertFalse(str_contains($this->send('GET', '/photos/2/view', $this->grower)->body(), '/photos/2/main'));

        // A Moderator pins with a reason (D61); removing the pin goes back to the votes.
        $refused = $this->send('POST', '/photos/3/main', $this->moderator, ['pin' => '1']);
        $this->assertTrue($refused->status() === 422 && str_contains($refused->body(), 'Say why you are changing this.'));
        $this->send('POST', '/photos/3/main', $this->moderator, ['pin' => '1', 'reason' => 'Best shows the plant']);
        $this->assertTrue(str_contains($main(), 'class="plant-header__photo" href="/photos/3/view"'));
        $this->assertTrue(str_contains($this->send('GET', '/photos/3/view', $this->grower)->body(), 'Remove the pin'));
        $this->send('POST', '/photos/3/main', $this->grower, ['pin' => '0']);
        $this->assertTrue(str_contains($main(), 'class="plant-header__photo" href="/photos/1/view"'));
        $this->assertSame(null, $this->db->fetchValue('SELECT main_photo_id FROM plants WHERE id = 1'));

        // Taking a pinned photo down removes the pin.
        $this->send('POST', '/photos/3/main', $this->grower, ['pin' => '1']);
        $this->assertSame(3, $this->db->fetchValue('SELECT main_photo_id FROM plants WHERE id = 1'));
        $this->send('POST', '/photos/3/remove', $this->grower);
        $this->assertSame(null, $this->db->fetchValue('SELECT main_photo_id FROM plants WHERE id = 1'));
    }

    public function testCrossPagesShowThePhotosOfTheirGrowoutsAndPlants(): void
    {
        // Photo 1 is of the plant's copy, photo 2 of the Growout, photo 3 is private.
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture()]);
        $this->upload('/growouts/GO-000001/photos/new', $this->grower, [$this->picture()]);
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture()], ['is_private' => '1']);

        foreach ([$this->cross->path(), $this->seedCross->path()] as $path) {
            $page = $this->send('GET', $path)->body();
            $this->assertTrue(str_contains($page, 'src="/photos/1/thumb"') && str_contains($page, 'src="/photos/2/thumb"'), $path);
            $this->assertFalse(str_contains($page, '/photos/3'), "$path: a private photo is not shown.");
            $this->assertTrue(str_contains($page, 'href="/plants/SARR-000001">SARR-000001</a>') && str_contains($page, 'href="/growouts/GO-000001">Growout</a>'), $path);
            $this->assertFalse(str_contains($page, '/photos/new'), 'Crosses have no photos of their own (D47).');
        }

        $growoutPage = $this->send('GET', '/growouts/GO-000001')->body();
        $this->assertTrue(str_contains($growoutPage, 'Photos of its plants') && str_contains($growoutPage, 'src="/photos/1/thumb"'));

        // The list of crosses carries the most voted photo of each.
        $this->send('POST', '/photos/2/vote', $this->otherGrower);
        $list = $this->send('GET', '/crosses')->body();
        $this->assertTrue(str_contains($list, 'class="list-thumb" src="/photos/2/thumb"'));

        // A removed plant's photos leave the cross pages and the list, for everyone.
        $this->send('POST', '/photos/1/vote', $this->otherGrower);
        $this->send('POST', '/photos/1/vote', $this->moderator);
        $this->app()->plantRemovalService()->remove($this->moderator, 1, 'Entered twice');
        foreach ([$this->cross->path(), $this->seedCross->path(), '/growouts/GO-000001', '/crosses'] as $path) {
            $this->assertFalse(str_contains($this->send('GET', $path)->body(), '/photos/1/'), "$path: nothing of a removed plant.");
        }
    }

    public function testAPlantsPageShowsTheMainPhotosOfItsFamily(): void
    {
        // SARR-000002 is picked from the same Growout; SARR-000003 is entered with SARR-000001 as its pod parent.
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Little Sister'], []);
        $this->upload('/copies/2/photos/new', $this->grower, [$this->picture()]);
        $this->assertFalse(str_contains($this->send('GET', '/plants/SARR-000002')->body(), '<h2>Family</h2>'), 'No relative has a photo yet.');

        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture()]);
        $sister = $this->send('GET', '/plants/SARR-000002')->body();
        $this->assertTrue(str_contains($sister, '<h2>Family</h2>') && str_contains($sister, 'src="/photos/2/thumb"') && str_contains($sister, 'same Growout'));
        $this->assertTrue(str_contains($sister, 'Big Red'));
    }

    public function testChangingAPhotosDetails(): void
    {
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture()], ['caption' => 'Old']);

        $this->assertSame(403, $this->send('GET', '/photos/1/edit', $this->otherGrower)->status());
        $this->assertSame(403, $this->send('POST', '/photos/1/edit', $this->otherGrower, ['caption' => 'Mine now'])->status());
        $form = $this->send('GET', '/photos/1/edit', $this->grower)->body();
        $this->assertTrue(str_contains($form, 'value="Old"') && !str_contains($form, 'name="reason"'), 'The uploader is not asked for a reason.');

        $this->assertRedirect($this->send('POST', '/photos/1/edit', $this->grower, [
            'caption' => 'New', 'taken_date' => ['year' => '2025'], 'clone_id' => '1', 'is_private' => '1',
        ]), '/copies/1');
        $this->assertSame(
            ['caption' => 'New', 'taken_date' => '2025', 'clone_id' => 1, 'is_public' => 0],
            $this->db->fetchOne('SELECT caption, taken_date, clone_id, is_public FROM photos WHERE id = 1')
        );
        $logged = $this->db->fetchColumn("SELECT field FROM change_log WHERE entity_type = 'photo' AND action = 'edit' ORDER BY field");
        $this->assertSame(['caption', 'clone_id', 'is_public', 'taken_date'], $logged);

        $badClone = $this->send('POST', '/photos/1/edit', $this->grower, ['caption' => 'New', 'clone_id' => '99']);
        $this->assertTrue($badClone->status() === 422 && str_contains($badClone->body(), 'Choose one of the clones listed in this record.'));

        // A Moderator gives a reason, which is kept (D61).
        $this->assertTrue(str_contains($this->send('GET', '/photos/1/edit', $this->moderator)->body(), 'name="reason"'));
        $refused = $this->send('POST', '/photos/1/edit', $this->moderator, ['caption' => 'Tidied']);
        $this->assertTrue($refused->status() === 422 && str_contains($refused->body(), 'Say why you are changing this.'));
        $this->assertRedirect($this->send('POST', '/photos/1/edit', $this->moderator, ['caption' => 'Tidied', 'is_private' => '1', 'clone_id' => '1', 'taken_date' => ['year' => '2025'], 'reason' => 'Spelling']), '/copies/1');
        $this->assertSame('Tidied', $this->db->fetchValue('SELECT caption FROM photos WHERE id = 1'));
        $this->assertSame(['Spelling'], $this->db->fetchColumn("SELECT note FROM change_log WHERE entity_type = 'photo' AND action = 'moderator_edit'"));
    }

    public function testTakingAPhotoDownDeletesItsFilesAndKeepsItsRow(): void
    {
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture(), $this->picture()]);
        $this->assertSame(4, count(glob(self::photoFolder() . '/*.jpg')));

        $this->assertSame(403, $this->send('POST', '/photos/1/remove', $this->otherGrower)->status());
        $this->assertRedirect($this->send('POST', '/photos/1/remove', $this->grower), '/copies/1');

        $this->assertSame(2, count(glob(self::photoFolder() . '/*.jpg')), 'Both files of the photo are gone; the other photo is untouched.');
        $row = $this->db->fetchOne('SELECT removed_by, removed_at IS NOT NULL AS removed, uploaded_by FROM photos WHERE id = 1');
        $this->assertSame(['removed_by' => $this->grower->id, 'removed' => 1, 'uploaded_by' => $this->grower->id], $row, 'The row stays (D50).');
        $this->assertSame(404, $this->send('GET', '/photos/1', $this->grower)->status());
        $this->assertSame(404, $this->send('POST', '/photos/1/remove', $this->grower)->status(), 'It cannot be taken down twice.');
        $this->assertFalse(str_contains($this->send('GET', '/copies/1', $this->grower)->body(), '/photos/1/thumb'));

        // A Moderator takes one down with a reason.
        $refused = $this->send('POST', '/photos/2/remove', $this->moderator);
        $this->assertTrue($refused->status() === 422 && str_contains($refused->body(), 'Say why you are changing this.'));
        $this->assertSame(2, count(glob(self::photoFolder() . '/*.jpg')), 'Nothing deleted without the reason.');
        $this->assertRedirect($this->send('POST', '/photos/2/remove', $this->moderator, ['reason' => 'Not this plant']), '/copies/1');
        $this->assertSame([], glob(self::photoFolder() . '/*.jpg') ?: []);
        $this->assertSame(['Not this plant'], $this->db->fetchColumn("SELECT note FROM change_log WHERE entity_type = 'photo' AND action = 'moderator_edit'"));
        $this->assertSame(2, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'photo' AND action = 'remove'"));
    }

    public function testTheWatermarkIsAChoiceWithEachUploadAndADefaultOnMyAccount(): void
    {
        $ticked = 'name="watermark" value="1" checked';
        $this->assertFalse(str_contains($this->send('GET', '/copies/1/photos/new', $this->grower)->body(), $ticked), 'Unticked to start with (D46).');

        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture()]);
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture()], ['watermark' => '1']);
        $this->assertSame([0, 1], $this->db->fetchColumn('SELECT watermarked FROM photos ORDER BY id'));
        $this->assertTrue($this->send('GET', '/photos/1')->body() !== $this->send('GET', '/photos/2')->body(), 'The name is in the second picture.');

        // The default is the member's own setting.
        $this->assertRedirect($this->send('POST', '/account/photos', $this->grower, ['watermark_photos' => '1']), '/account');
        $grower = $this->app()->users()->findById($this->grower->id);
        $this->assertTrue($grower->watermarkPhotos);
        $this->assertTrue(str_contains($this->send('GET', '/copies/1/photos/new', $grower)->body(), $ticked));
        $this->assertTrue(str_contains($this->send('GET', '/account', $grower)->body(), 'name="watermark_photos" value="1" checked'));
    }

    public function testAFormTooLargeForTheServerGetsAnExplanation(): void
    {
        $app = $this->app($this->grower);
        $response = $app->handle(new \SarrSelectReg\Core\Request('POST', '/copies/1/photos/new', [], [], [], '', true));

        $this->assertSame(413, $response->status());
        $this->assertTrue(str_contains($response->body(), 'send fewer or smaller photos'));
    }

    /**
     * Send the upload form with these files.
     *
     * @param list<string>         $paths  the files to send
     * @param array<string, mixed> $fields the form's other boxes
     */
    private function upload(string $path, ?User $user, array $paths, array $fields = []): Response
    {
        return $this->send('POST', $path, $user, $fields, [], true, ['photos' => [
            'name'     => array_map(static fn (string $file): string => basename($file) . '.jpg', $paths),
            'tmp_name' => $paths,
            'error'    => array_fill(0, count($paths), UPLOAD_ERR_OK),
            'size'     => array_map('filesize', $paths),
        ]]);
    }

    public function testAHolderWhoHidesTheirNameIsNotNamedWithTheirPhotos(): void
    {
        $this->upload('/copies/1/photos/new', $this->grower, [$this->picture()]);
        $this->app()->growerCopyService()->update($this->grower, 1, ['show_holder' => false], []);
        $name = $this->grower->displayName;
        $unnamed = 'a member who does not show their name';
        // The galleries say it shorter, so a caption keeps to its lines (D182).
        $unnamedInGallery = 'name hidden';

        // The photo's own page, at the address its thumbnail links to.
        preg_match('/id="photo-1">\s*<figure>\s*<a href="([^"]+)"/', $this->send('GET', '/plants/SARR-000001')->body(), $link);
        $photoPage = $link[1] ?? '';
        $this->assertTrue($photoPage !== '', 'The thumbnail links to the photo\'s page.');

        // A visitor and another member are not told who uploaded it (D40).
        foreach ([null, $this->otherGrower] as $viewer) {
            $page = $this->send('GET', $photoPage, $viewer)->body();
            $this->assertTrue(str_contains($page, "<dd>$unnamed</dd>"), 'The photo page says the name is not shown.');
            $this->assertFalse(str_contains($page, "<dd>$name</dd>") || str_contains($page, "Photo by $name"), 'The photo page does not name the holder.');
            foreach (['/plants/SARR-000001', $this->cross->path(), $this->seedCross->path()] as $path) {
                $item = $this->photoItem($this->send('GET', $path, $viewer)->body(), 1);
                $this->assertTrue(str_contains($item, $unnamedInGallery), "$path: the gallery says the name is not shown.");
                $this->assertFalse(str_contains($item, $name), "$path: the gallery does not name the holder.");
            }
        }

        // The holder, and those who may change the photo (Moderators and Admins), still see the name.
        foreach ([$this->grower, $this->moderator, $this->admin] as $viewer) {
            $this->assertTrue(str_contains($this->send('GET', $photoPage, $viewer)->body(), "<dd>$name</dd>"), $viewer->displayName);
            foreach (['/plants/SARR-000001', $this->cross->path()] as $path) {
                $item = $this->photoItem($this->send('GET', $path, $viewer)->body(), 1);
                $this->assertTrue(str_contains($item, $name) && !str_contains($item, $unnamedInGallery), "$path, seen by {$viewer->displayName}");
            }
        }
    }

    public function testACrossPageShowsItsFirstRowOfPhotos(): void
    {
        // Photos 1 to 20 are of the plant's copy, 21 to 26 of the Growout, 27 is private:
        // 26 that a visitor may see, more than the one row a cross page shows first (D182).
        $pictures = fn (int $count): array => array_map(fn (): string => $this->picture(), range(1, $count));
        $this->upload('/copies/1/photos/new', $this->grower, $pictures(10));
        $this->upload('/copies/1/photos/new', $this->grower, $pictures(10));
        $this->upload('/growouts/GO-000001/photos/new', $this->grower, $pictures(6));
        $this->upload('/copies/1/photos/new', $this->grower, $pictures(1), ['is_private' => '1']);
        $this->assertSame(27, (int) $this->db->fetchValue('SELECT COUNT(*) FROM photos'));

        // None is new, each has its own number of views, and photo 5 has the only vote.
        $this->db->run("UPDATE photos SET created_at = '2020-01-01 00:00:00', view_count = (id * 7) % 26");
        $this->db->run('UPDATE photos SET view_count = 99 WHERE id = 27');
        $this->send('POST', '/photos/5/vote', $this->otherGrower);

        // What the page should list: the photos a visitor may see, in the order of D73.
        $visible = array_filter(
            $this->app()->photoRepository()->forDirectionalCross($this->cross->id),
            static fn (Photo $photo): bool => $photo->isPublic
        );
        $all = array_map(
            static fn (Photo $photo): string => (string) $photo->id,
            PhotoReader::order(array_values($visible), gmdate('Y-m-d H:i:s'))
        );
        $this->assertSame(26, count($all));
        $this->assertSame('5', $all[0], 'The photo with a vote comes first.');

        foreach ([$this->cross->path(), $this->seedCross->path()] as $path) {
            preg_match_all('/id="photo-(\d+)"/', $this->send('GET', $path)->body(), $found);
            $this->assertSame(array_slice($all, 0, PhotoSectionReader::CROSS_TOP), $found[1], "$path: one row, in the order of PhotoReader::order().");

            preg_match_all('/id="photo-(\d+)"/', $this->send('GET', $path, null, [], ['photos' => '5'])->body(), $found);
            $this->assertSame($all, $found[1], "$path: after \"Show more\", all of them in the same order.");
        }
    }

    public function testGalleriesShowAReportsPhotosOnlyToThoseWhoMayReadTheReport(): void
    {
        // Photo 1 is of the public report 1, photo 2 of the private report 2; both about copy 1.
        $reports = $this->app()->reportService();
        $reports->addToCopy($this->grower, 1, ReportKind::Note, ['report_date' => ['year' => '2026'], 'body' => 'Private.', 'visibility' => 'private'], []);
        $this->upload('/reports/1/photos/new', $this->grower, [$this->picture()]);
        $this->upload('/reports/2/photos/new', $this->grower, [$this->picture()]);

        $galleries = ['/plants/SARR-000001', $this->cross->path(), $this->seedCross->path()];
        $outsiders = [null, $this->otherGrower];
        $readers = [$this->grower, $this->moderator, $this->admin];
        $shows = fn (string $path, ?User $viewer, int $photo): bool => str_contains($this->send('GET', $path, $viewer)->body(), "src=\"/photos/$photo/thumb\"");

        foreach ($galleries as $path) {
            foreach ($outsiders as $viewer) {
                $this->assertTrue($shows($path, $viewer, 1), "$path: the public report's photo is for everyone.");
                $this->assertFalse(str_contains($this->send('GET', $path, $viewer)->body(), '/photos/2'), "$path: nothing of the private report's photo.");
            }
            foreach ($readers as $viewer) {
                $this->assertTrue($shows($path, $viewer, 1) && $shows($path, $viewer, 2), "$path: the author, Moderators and Admins see both ({$viewer->displayName}).");
            }
        }

        // Striking report 1 out takes its photo from the galleries too, except for the same three.
        $reports->strike($this->moderator, 1, 'Wrong plant');
        foreach ($galleries as $path) {
            foreach ($outsiders as $viewer) {
                $this->assertFalse(str_contains($this->send('GET', $path, $viewer)->body(), '/photos/'), "$path: no photo is left for the others.");
            }
            foreach ($readers as $viewer) {
                $this->assertTrue($shows($path, $viewer, 1), "$path: the struck report's photo, seen by {$viewer->displayName}.");
            }
        }
    }

    /** The part of a page that shows one photo of a gallery: its thumbnail and the line under it. */
    private function photoItem(string $page, int $photoId): string
    {
        $start = strpos($page, 'id="photo-' . $photoId . '"');
        if ($start === false) {
            return '';
        }

        return substr($page, $start, (int) strpos($page, '</li>', $start) - $start);
    }

    private function votes(int $photoId): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM photo_votes WHERE photo_id = ?', [$photoId]);
    }

    /** A JPEG file of that size, as a camera might send. */
    private function picture(int $width = 600, int $height = 400): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 60));
        $path = $this->tempFile();
        imagejpeg($image, $path, 90);

        return $path;
    }

    private function tempFile(): string
    {
        return $this->uploads[] = (string) tempnam(sys_get_temp_dir(), 'sarrup');
    }
}
