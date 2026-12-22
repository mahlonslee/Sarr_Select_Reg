<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Pages;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Reports\ReportKind;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * A "Not allowed" page leads back to the record the member came from, when
 * the page knows it (HttpException::withBackLink()), as well as Home.
 */
final class ErrorPageBackLinkTest extends ControllerTestCase
{
    public function testTheBackLinkIsKeptWithTheStatusMessageAndHeaders(): void
    {
        $error = HttpException::forbidden('Not yours.');
        $this->assertSame(null, $error->backLink(), 'None unless given.');

        $back = $error->withBackLink('/growouts/GO-000001', 'GO-000001');
        $this->assertSame(['path' => '/growouts/GO-000001', 'label' => 'GO-000001'], $back->backLink());
        $this->assertSame([403, 'Not yours.'], [$back->status(), $back->getMessage()]);

        $withHeaders = HttpException::methodNotAllowed(['GET'])->withBackLink('/', 'Home');
        $this->assertSame(['Allow' => 'GET'], $withHeaders->headers());
    }

    public function testPickingOutOfSomeoneElsesGrowoutLeadsBackToIt(): void
    {
        $response = $this->send('GET', $this->growout->path() . '/plants/new', $this->otherGrower);
        $page = $response->body();

        $this->assertSame(403, $response->status());
        $this->assertTrue(str_contains($page, 'Only the person who added this growout can pick plants out of it.'));
        $this->assertTrue(str_contains($page, 'href="/growouts/GO-000001">Back to GO-000001</a>'));
        $this->assertTrue(str_contains($page, 'Go to the Home page'), 'Home stays as the second way out.');
    }

    public function testEditingSomeoneElsesPlantLeadsBackToIt(): void
    {
        $plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);

        $response = $this->send('GET', $plant->path() . '/edit', $this->otherGrower);

        $this->assertSame(403, $response->status());
        $this->assertTrue(str_contains($response->body(), 'href="/plants/SARR-000001">Back to SARR-000001</a>'));
    }

    /** Every form about a record that is in hand when the answer is no. */
    public function testARefusalAboutARecordLeadsBackToThatRecord(): void
    {
        $plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $this->db->insert('photos', [
            'entity_type' => 'grower_copy', 'entity_id' => 1, 'file_name' => md5('photo'), 'width' => 800, 'height' => 600,
            'is_public' => 1, 'view_count' => 0, 'uploaded_by' => $this->grower->id, 'created_at' => '2020-01-01 00:00:00',
        ]);

        $refusals = [
            ['GET', '/crosses/DC-000001/edit', '/crosses/DC-000001', 'DC-000001'],
            ['GET', '/seed-crosses/SC-000001/edit', '/seed-crosses/SC-000001', 'SC-000001'],
            ['GET', '/growouts/GO-000001/edit', '/growouts/GO-000001', 'GO-000001'],
            ['POST', '/growouts/GO-000001/edit', '/growouts/GO-000001', 'GO-000001'],
            ['GET', '/growouts/GO-000001/reports/new', '/growouts/GO-000001', 'GO-000001'],
            ['GET', '/growouts/GO-000001/photos/new', '/growouts/GO-000001', 'GO-000001'],
            ['POST', $plant->path() . '/edit', $plant->path(), 'SARR-000001'],
            ['GET', '/copies/1/edit', '/copies/1', 'the collection record'],
            ['GET', '/copies/1/reports/new', '/copies/1', 'the collection record'],
            ['GET', '/copies/1/photos/new', '/copies/1', 'the collection record'],
            ['GET', '/photos/1/edit', '/photos/1/view', 'the photo'],
        ];
        foreach ($refusals as [$method, $path, $back, $label]) {
            $response = $this->send($method, $path, $this->otherGrower);
            $this->assertSame(403, $response->status(), "$method $path");
            $this->assertTrue(str_contains($response->body(), "href=\"$back\">Back to $label</a>"), "$method $path leads back to $label.");
        }
    }

    /** A link would tell a stranger which record a private report is about. */
    public function testARefusalAboutAPrivateReportGivesNothingAway(): void
    {
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $add = fn (string $visibility) => $this->app()->reportService()->addToCopy(
            $this->grower, 1, ReportKind::Note, ['report_date' => ['year' => '2026'], 'body' => 'A note.', 'visibility' => $visibility], []
        );
        $private = $add('private');
        $public = $add('public');

        $page = $this->send('GET', "/reports/{$private->id}/edit", $this->otherGrower)->body();
        $this->assertFalse(str_contains($page, 'Back to') || str_contains($page, 'SARR-000001'));

        $page = $this->send('GET', "/reports/{$public->id}/edit", $this->otherGrower)->body();
        $this->assertTrue(str_contains($page, 'href="/copies/1">Back to SARR-000001</a>'), 'A public one is no secret.');
    }

    public function testAnErrorWithoutARecordOffersOnlyHome(): void
    {
        $page = $this->send('GET', '/admin', $this->grower)->body();

        $this->assertFalse(str_contains($page, 'Back to'));
        $this->assertTrue(str_contains($page, 'Go to the Home page'));
    }
}
