<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Pages;

use SarrSelectReg\Core\HttpException;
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

    public function testAnErrorWithoutARecordOffersOnlyHome(): void
    {
        $page = $this->send('GET', '/admin', $this->grower)->body();

        $this->assertFalse(str_contains($page, 'Back to'));
        $this->assertTrue(str_contains($page, 'Go to the Home page'));
    }
}
