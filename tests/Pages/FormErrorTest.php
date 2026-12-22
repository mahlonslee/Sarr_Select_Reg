<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Pages;

use Dom\HTMLDocument;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\User;

/**
 * A screen reader reads the error under a field with the field itself: the
 * message has an id, and the field's (or its group's) aria-describedby names
 * it. View::fieldState() and partials/field-error do this for every form
 * (docs/ACCESSIBILITY.md).
 */
final class FormErrorTest extends ControllerTestCase
{
    private const BAD_DATE = ['year' => 'soon', 'month' => '', 'day' => ''];

    public function setUp(): void
    {
        parent::setUp();
        // SARR-000001, which also makes copy 1, both $grower's.
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
    }

    public function testEveryRefusedFormTiesItsErrorsToTheirFields(): void
    {
        $long = str_repeat('a', 5000);

        $this->assertErrorsAreTied('/plants/new', $this->grower, ['name' => $long, 'picked_date' => self::BAD_DATE]);
        $this->assertErrorsAreTied('/plants/SARR-000001/edit', $this->grower, ['name' => $long, 'picked_date' => self::BAD_DATE]);
        $this->assertErrorsAreTied('/crosses/DC-000001/seed-crosses/new', $this->grower, ['made_by' => 'nobody', 'cross_date' => self::BAD_DATE]);
        $this->assertErrorsAreTied('/seed-crosses/SC-000001/growouts/new', $this->grower, ['grower' => 'nobody', 'sown_date' => self::BAD_DATE, 'seeds_sown' => 'many']);
        $this->assertErrorsAreTied('/copies/1/edit', $this->grower, ['acquired_date' => self::BAD_DATE]);
        $this->assertErrorsAreTied('/copies/1/receipts/new', $this->grower, ['received_date' => self::BAD_DATE]);
        $this->assertErrorsAreTied('/copies/1/reports/new', $this->grower, ['report_date' => self::BAD_DATE, 'body' => '']);
        $this->assertErrorsAreTied('/growouts/GO-000001/photos/new', $this->grower, []);
        $this->assertErrorsAreTied('/corrections/new', $this->otherGrower, ['kind' => 'plant', 'id' => '1', 'field' => '', 'suggested' => '', 'reason' => '']);
        $this->assertErrorsAreTied('/admin/fields/plant/new', $this->admin, ['label' => '']);
        $this->assertErrorsAreTied('/admin/settings', $this->admin, ['settings' => ['app.name' => '', 'evidence.cultivar.photos' => 'x']]);
        $this->assertErrorsAreTied('/register', null, ['display_name' => '', 'email' => 'nobody', 'password' => 'x']);
    }

    /** The date's three boxes are one answer, so each of them says what is wrong with it. */
    public function testEachBoxOfADateNamesTheDatesError(): void
    {
        $page = $this->refused('/copies/1/reports/new', $this->grower, ['report_date' => self::BAD_DATE, 'body' => 'Growing well.']);

        $boxes = $page->querySelectorAll('[name^="report_date["][aria-invalid="true"]');
        $this->assertSame(3, $boxes->length, 'Year, month and day.');
        foreach ($boxes as $box) {
            $this->assertTrue($page->getElementById((string) $box->getAttribute('aria-describedby')) !== null);
        }
    }

    /** What the refused forms above do not reach: no template writes an error without an id. */
    public function testNoTemplateWritesAnErrorWithoutAnId(): void
    {
        foreach ($this->templates() as $name => $html) {
            preg_match_all('/<[a-z]+ [^\n]*form-field__error[^\n]*/', $html, $errors);
            foreach ($errors[0] as $tag) {
                $this->assertTrue(str_contains($tag, ' id="'), "$name: $tag");
            }
        }
    }

    /** Which way a heading reads: down its column ("col") or along its row ("row"). */
    public function testEveryTableHeadingSaysWhatItIsTheHeadingOf(): void
    {
        foreach ($this->templates() as $name => $html) {
            preg_match_all('/<th\b[^\n]*/', $html, $headings);
            foreach ($headings[0] as $tag) {
                $this->assertTrue(str_contains($tag, 'scope="'), "$name: $tag");
            }
        }
    }

    /** @param array<string, mixed> $post */
    private function assertErrorsAreTied(string $path, ?User $user, array $post): void
    {
        $page = $this->refused($path, $user, $post);

        $named = [];
        foreach ($page->querySelectorAll('[aria-describedby]') as $field) {
            foreach (explode(' ', (string) $field->getAttribute('aria-describedby')) as $id) {
                $this->assertTrue($page->getElementById($id) !== null, "$path: aria-describedby names \"$id\", which is not on the page.");
                $named[$id] = true;
            }
        }
        $errors = $page->querySelectorAll('.form-field__error');
        $this->assertTrue($errors->length > 0, "$path: the form shows an error under a field.");
        foreach ($errors as $error) {
            $this->assertTrue(isset($named[$error->getAttribute('id')]), "$path: no field names the error \"" . trim($error->textContent) . '".');
        }
    }

    /** @param array<string, mixed> $post */
    private function refused(string $path, ?User $user, array $post): HTMLDocument
    {
        $response = $this->send('POST', $path, $user, $post);
        $this->assertSame(422, $response->status(), $path);

        return HTMLDocument::createFromString($response->body(), LIBXML_NOERROR);
    }

    /** @return iterable<string, string> the source of every template without its comments, by its path below templates/ */
    private function templates(): iterable
    {
        $folder = dirname(__DIR__, 2) . '/templates';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            yield substr($file->getPathname(), strlen($folder) + 1) => preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($file->getPathname()));
        }
    }
}
