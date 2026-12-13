<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Corrections;

/**
 * A suggested correction's page (W3-31, DECISIONS D184): the breadcrumb names
 * the list it was opened from and then the suggestion, and the two values of
 * the field read "Was (when suggested)" and "Is now".
 */
final class CorrectionShowWordingTest extends CorrectionTestCase
{
    public function testTheBreadcrumbLeadsFromTheMembersListToTheSuggestion(): void
    {
        $made = $this->suggestName();

        foreach ([$this->otherGrower, $this->grower] as $member) {
            $page = $this->send('GET', $made->path(), $member)->body();
            $this->assertSame(1, preg_match(
                '~<p class="breadcrumb">\s*<a href="/my/suggestions">My suggestions</a> ›\s*<span aria-current="page">Suggestion ' . $made->id . '</span>\s*</p>~',
                $page
            ), $member->displayName);
        }
    }

    public function testAModeratorDecidingItIsLedBackToReviews(): void
    {
        $made = $this->suggestName();

        $page = $this->send('GET', $made->path(), $this->moderator)->body();
        $this->assertTrue(str_contains($page, '<a href="/reviews">Reviews</a> ›'));
        $this->assertTrue(str_contains($page, '<span aria-current="page">Suggestion ' . $made->id . '</span>'));
        $this->assertFalse(str_contains($page, '<a href="/my/suggestions">My suggestions</a> ›'));
    }

    public function testTheTwoValuesOfTheFieldAreNamedWasAndIsNow(): void
    {
        $page = $this->send('GET', $this->suggestName()->path(), $this->grower)->body();

        $this->assertTrue(str_contains($page, '<dt>Was (when suggested)</dt>') && str_contains($page, '<dt>Is now</dt>'));
        $this->assertFalse(str_contains($page, '<dt>When suggested</dt>') || str_contains($page, '<dt>Now</dt>'));
    }
}
