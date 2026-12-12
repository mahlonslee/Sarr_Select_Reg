<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Config;
use SarrSelectReg\Core\View;
use SarrSelectReg\Tests\TestCase;

/**
 * Config and the View's text helpers.
 */
final class ConfigTest extends TestCase
{
    public function testReadsDotKeysWithDefaults(): void
    {
        $config = Config::fromArray(['app' => ['name' => 'Registry', 'debug' => false]]);

        $this->assertSame('Registry', $config->get('app.name'));
        $this->assertSame(false, $config->get('app.debug', true));
        $this->assertSame('fallback', $config->get('app.missing', 'fallback'));
        $this->assertSame('fallback', $config->get('app.name.deeper', 'fallback'));
    }

    public function testRequireThrowsForMissingSettings(): void
    {
        $config = Config::fromArray([]);

        $this->assertThrows(\RuntimeException::class, fn () => $config->require('database.path'));
    }

    public function testViewEscapesHtml(): void
    {
        $view = new View(__DIR__, __DIR__, '/Sarr_Select_Reg');

        $this->assertSame('&lt;b&gt;x&lt;/b&gt; &amp; &#039;y&#039;', $view->e("<b>x</b> & 'y'"));
    }

    public function testViewBuildsSiteUrls(): void
    {
        $view = new View(__DIR__, __DIR__, '/Sarr_Select_Reg');

        $this->assertSame('/Sarr_Select_Reg/', $view->url('/'));
        $this->assertSame('/Sarr_Select_Reg/plants?q=flava', $view->url('/plants', ['q' => 'flava']));
    }

    public function testViewRefusesUnsafeTemplateNames(): void
    {
        $view = new View(__DIR__, __DIR__, '');

        $this->assertThrows(\InvalidArgumentException::class, fn () => $view->partial('../config/config'));
    }
}
