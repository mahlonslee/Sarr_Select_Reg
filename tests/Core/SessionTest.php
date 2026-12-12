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

    public function testCsrfTokensWorkOnAnInMemorySession(): void
    {
        $csrf = new Csrf(Session::inMemory());
        $token = $csrf->token();

        $this->assertTrue($csrf->isValid($token));
        $this->assertFalse($csrf->isValid('not-the-token'));
    }
}
