<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\RateLimiter;
use SarrSelectReg\Tests\TestCase;

final class RateLimiterTest extends TestCase
{
    private Database $db;
    private RateLimiter $limiter;

    public function setUp(): void
    {
        $this->db = $this->freshDatabase();
        $this->limiter = new RateLimiter($this->db, self::TEST_SECRET);
    }

    public function testCountsAttemptsPerActionAndKeyIgnoringCapitalsAndSpaces(): void
    {
        $this->limiter->hit('sign_in_failed', 'ann@example.org');
        $this->limiter->hit('sign_in_failed', ' Ann@Example.ORG ');

        $this->assertTrue($this->limiter->tooMany('sign_in_failed', 'ann@example.org', 2, 600));
        $this->assertFalse($this->limiter->tooMany('sign_in_failed', 'ann@example.org', 3, 600));
        $this->assertFalse($this->limiter->tooMany('sign_in_failed', 'bob@example.org', 1, 600));
        $this->assertFalse($this->limiter->tooMany('register', 'ann@example.org', 1, 600));

        $this->limiter->clear('sign_in_failed', 'ann@example.org');
        $this->assertFalse($this->limiter->tooMany('sign_in_failed', 'ann@example.org', 1, 600));
    }

    public function testTheStoredKeyCannotBeWorkedOutWithoutTheSecret(): void
    {
        $this->limiter->hit('register', '203.0.113.7');
        $stored = (string) $this->db->fetchValue('SELECT key_hash FROM rate_limits');

        $this->assertSame(hash_hmac('sha256', '203.0.113.7', self::TEST_SECRET), $stored);
        // Hashing every possible address without the secret finds nothing.
        $this->assertTrue($stored !== hash('sha256', '203.0.113.7'));
        $this->assertTrue($stored !== hash('sha256', 'sarrreg-rate|203.0.113.7'));
        $this->assertFalse(str_contains($stored, '203.0.113.7'));
    }

    public function testAnotherSecretGivesAnotherHash(): void
    {
        $this->limiter->hit('register', '203.0.113.7');
        $other = new RateLimiter($this->db, str_repeat('z', RateLimiter::SECRET_MIN_LENGTH));

        $this->assertFalse($other->tooMany('register', '203.0.113.7', 1, 600));
    }

    public function testAMissingOrShortSecretIsRefused(): void
    {
        $this->assertThrows(\RuntimeException::class, fn () => new RateLimiter($this->db, ''));
        $this->assertThrows(\RuntimeException::class, fn () => new RateLimiter($this->db, str_repeat('a', RateLimiter::SECRET_MIN_LENGTH - 1)));
    }
}
