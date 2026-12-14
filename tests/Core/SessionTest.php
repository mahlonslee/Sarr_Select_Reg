<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Csrf;
use SarrSelectReg\Core\Session;
use SarrSelectReg\Tests\TestCase;

/**
 * The in-memory session that tests and tools use instead of a real PHP session.
 */
final class SessionTest extends TestCase
{
    public function testInMemorySessionKeepsItsOwnValues(): void
    {
        $session = Session::inMemory(['user_id' => 3]);

        $this->assertSame(3, $session->get('user_id'));
        $session->set('note', 'hello');
        $this->assertSame('hello', $session->pull('note'));
        $this->assertSame('gone', $session->get('note', 'gone'));

        $session->regenerate();
        $this->assertSame(3, $session->get('user_id'), 'Regenerating keeps the values.');

        $session->clear();
        $this->assertSame(null, $session->get('user_id'));
    }

    public function testInMemorySessionsDoNotShareValuesOrTouchTheRealSession(): void
    {
        $first = Session::inMemory();
        $second = Session::inMemory();
        $first->set('x', 1);

        $this->assertSame(null, $second->get('x'));
        $this->assertFalse(isset($_SESSION['x']));
    }

    /** D202: a session unused for longer than its idle time is emptied, which signs the visitor out. */
    public function testASessionUnusedForLongerThanTheIdleTimeIsEmptied(): void
    {
        $session = Session::inMemory(['user_id' => 3], 3600);

        $session->expireIfIdle(1_000_000);
        $this->assertSame(3, $session->get('user_id'), 'The first page only notes the time.');
        $session->expireIfIdle(1_000_000 + 3600);
        $this->assertSame(3, $session->get('user_id'), 'Exactly the idle time is still signed in.');
        $session->expireIfIdle(1_000_000 + 7200);
        $this->assertSame(3, $session->get('user_id'), 'Each page starts the idle time again.');

        $session->expireIfIdle(1_000_000 + 7200 + 3601);
        $this->assertSame(null, $session->get('user_id'), 'Idle too long: signed out.');

        $noLimit = Session::inMemory(['user_id' => 3]);
        $noLimit->expireIfIdle(1);
        $noLimit->expireIfIdle(1_000_000_000);
        $this->assertSame(3, $noLimit->get('user_id'), 'An idle time of 0 never empties the session.');
    }

    public function testCsrfTokensWorkOnAnInMemorySession(): void
    {
        $csrf = new Csrf(Session::inMemory());
        $token = $csrf->token();

        $this->assertTrue($csrf->isValid($token));
        $this->assertFalse($csrf->isValid('not-the-token'));
    }
}
