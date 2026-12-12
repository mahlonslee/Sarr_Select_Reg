<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\RecordIdSearch;
use SarrSelectReg\Tests\TestCase;

/**
 * Search text read as a record ID, whole or in part (D171).
 */
final class RecordIdSearchTest extends TestCase
{
    public function testDigitsAloneOrAfterAPrefixAreAnIdSearch(): void
    {
        $digits = RecordIdSearch::from(' 001 ');
        $this->assertSame(null, $digits->prefix);
        $this->assertSame('001', $digits->digits, 'Leading zeros are kept: they are part of what is looked for.');
        $this->assertSame(1, $digits->exactId());

        $prefixed = RecordIdSearch::from('sarr 17');
        $this->assertSame('SARR', $prefixed->prefix);
        $this->assertSame('17', $prefixed->digits);
        $this->assertSame('DC', RecordIdSearch::from('dc-004')->prefix);
        $this->assertSame('GO', RecordIdSearch::from('GO000003')->prefix);
    }

    public function testOtherTextIsNotAnIdSearch(): void
    {
        foreach (['', 'flava', 'SARR', 'SARR-', 'SAR-1', '1.5', '12 x 4', '1234567890', 'Red 4'] as $text) {
            $this->assertSame(null, RecordIdSearch::from($text), "“{$text}”");
        }
    }

    public function testThePrefixDecidesWhichKindsItCovers(): void
    {
        $this->assertTrue(RecordIdSearch::from('17')->covers('SARR'));
        $this->assertTrue(RecordIdSearch::from('17')->covers('GO'));
        $this->assertTrue(RecordIdSearch::from('sc17')->covers('SC'));
        $this->assertFalse(RecordIdSearch::from('sc17')->covers('DC'));
    }

    public function testTheExactCodeNeedsAPrefixAndANumber(): void
    {
        $this->assertSame('SC-000012', RecordIdSearch::from('sc 12')->exactCode());
        $this->assertSame(null, RecordIdSearch::from('12')->exactCode(), 'Digits alone could be any kind.');
        $this->assertSame(null, RecordIdSearch::from('DC-0')->exactCode());
        $this->assertSame(null, RecordIdSearch::from('000')->exactId());
    }

    public function testAnExactCodeIsTheNumberInAKindItCovers(): void
    {
        $digits = RecordIdSearch::from('01');
        $this->assertTrue($digits->isExactCode('SARR-000001'));
        $this->assertTrue($digits->isExactCode('GO-000001'));
        $this->assertFalse($digits->isExactCode('SARR-000010'));
        $this->assertFalse(RecordIdSearch::from('DC-1')->isExactCode('SC-000001'));
        $this->assertFalse(RecordIdSearch::from('0')->isExactCode('SARR-000000'));
    }

    public function testTheSqlComparesTheCodeAsItIsShown(): void
    {
        $db = $this->freshDatabase();
        $padded = static fn (int $id): string => (string) $db->fetchValue("SELECT printf('%06d', ?)", [$id]);

        $this->assertSame('000017', $padded(17));
        $this->assertSame('1234567', $padded(1234567), 'Past six digits the number is written whole.');
        $this->assertSame("printf('%06d', p.id) LIKE ?", RecordIdSearch::sqlMatch('p.id'));
        $this->assertSame('%001%', RecordIdSearch::from('001')->likePattern());
    }
}
