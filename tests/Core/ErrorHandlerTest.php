<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\ErrorHandler;
use SarrSelectReg\Tests\TestCase;

/**
 * Which errors get the error page at the end of a request (Core\ErrorHandler).
 * The page itself needs a real web request: HOSTING_CHECKLIST 2.12.
 */
final class ErrorHandlerTest extends TestCase
{
    public function testOnlyAnErrorThatStoppedPhpIsShownAtTheEnd(): void
    {
        $this->assertTrue(ErrorHandler::endsRequest(E_ERROR), 'Out of memory or time.');
        $this->assertTrue(ErrorHandler::endsRequest(E_PARSE));
        // A warning silenced with @ is still PHP's "last error" when the page ends well.
        $this->assertFalse(ErrorHandler::endsRequest(E_WARNING));
        $this->assertFalse(ErrorHandler::endsRequest(E_NOTICE));
    }
}
