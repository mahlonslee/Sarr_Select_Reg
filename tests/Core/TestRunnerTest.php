<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Tests\AssertionFailed;
use SarrSelectReg\Tests\TestCase;
use SarrSelectReg\Tests\TestRunner;

/**
 * The test runner itself: an error in setUp() or tearDown() is reported as
 * that test's failure and never stops the run.
 */
final class TestRunnerTest extends TestCase
{
    public function testAPassingTestReportsNothing(): void
    {
        $this->assertSame(null, TestRunner::run($this->caseThatThrowsIn()::class, 'testIt', 'Sample::testIt'));
    }

    public function testAFailedAssertionAndAnErrorAreToldApart(): void
    {
        $failed = new class () extends TestCase {
            public function testIt(): void
            {
                $this->assertSame(1, 2);
            }
        };
        $this->assertSame("FAIL  Sample::testIt\n      Expected 1, got 2.", TestRunner::run($failed::class, 'testIt', 'Sample::testIt'));

        $broken = (string) TestRunner::run($this->caseThatThrowsIn('test')::class, 'testIt', 'Sample::testIt');
        $this->assertTrue(str_starts_with($broken, "ERROR Sample::testIt\n      RuntimeException: test broke ("), $broken);
    }

    public function testAFailedAssertThrowsSaysWhatWasBeingChecked(): void
    {
        $nothing = $this->failureOf(fn () => $this->assertThrows(\RuntimeException::class, static fn () => null, 'No second row.'));
        $this->assertSame('No second row.: Expected RuntimeException to be thrown, but nothing was thrown.', $nothing);

        $other = $this->failureOf(fn () => $this->assertThrows(\RuntimeException::class, static fn () => throw new \LogicException('oops')));
        $this->assertSame('Expected RuntimeException, but LogicException was thrown: oops', $other);
    }

    /** It used to end the whole run with no report: tearDown() threw after setUp() had failed. */
    public function testWhenSetUpAndTearDownBothFailTheFirstErrorIsReported(): void
    {
        $report = (string) TestRunner::run($this->caseThatThrowsIn('setUp', 'tearDown')::class, 'testIt', 'Sample::testIt');

        $this->assertTrue(str_contains($report, 'setUp broke'), $report);
        $this->assertFalse(str_contains($report, 'tearDown broke'), $report);
    }

    public function testAnErrorInTearDownAloneFailsTheTest(): void
    {
        $report = (string) TestRunner::run($this->caseThatThrowsIn('tearDown')::class, 'testIt', 'Sample::testIt');

        $this->assertTrue(str_starts_with($report, 'ERROR Sample::testIt (in tearDown)'), $report);
    }

    /** The message a failing assertion fails with; '' when it passes. */
    private function failureOf(callable $assertion): string
    {
        try {
            $assertion();
        } catch (AssertionFailed $failure) {
            return $failure->getMessage();
        }

        return '';
    }

    /** A test case that throws "<part> broke" in the parts named: 'setUp', 'test', 'tearDown'. */
    private function caseThatThrowsIn(string ...$parts): TestCase
    {
        $case = new class () extends TestCase {
            /** @var list<string> kept for every object of the class: the runner makes its own */
            public static array $broken = [];

            public function setUp(): void
            {
                $this->reach('setUp');
            }

            public function testIt(): void
            {
                $this->reach('test');
            }

            public function tearDown(): void
            {
                $this->reach('tearDown');
            }

            private function reach(string $part): void
            {
                if (in_array($part, self::$broken, true)) {
                    throw new \RuntimeException("$part broke");
                }
            }
        };
        $case::$broken = $parts;

        return $case;
    }
}
