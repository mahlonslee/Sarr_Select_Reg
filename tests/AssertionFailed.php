<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests;

/**
 * Thrown when a test assertion fails. Kept separate from other exceptions so
 * the runner can tell "the test found a problem" from "the test crashed".
 */
final class AssertionFailed extends \RuntimeException
{
}
