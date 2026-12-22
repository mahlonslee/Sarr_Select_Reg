<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\GrowerSheets;

use SarrSelectReg\Collections\CopyReceipt;
use SarrSelectReg\GrowerSheets\CellReader;
use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\TraitState;
use SarrSelectReg\Tests\TestCase;

/** How one cell of a grower's sheet is read, and that nothing unsure is guessed. */
final class CellReaderTest extends TestCase
{
    public function testDatesInTheFormsGrowersWrite(): void
    {
        $expected = [
            '2024' => '2024', '2024-04' => '2024-04', '2024-04-05' => '2024-04-05', '2024-04-05 00:00:00' => '2024-04-05',
            '4/5/2024' => '2024-04-05', '4/5/24' => '2024-04-05', '4/2024' => '2024-04', 'Apr 2024' => '2024-04',
            'April 5, 2024' => '2024-04-05', '5 April 2024' => '2024-04-05', '5.4.2024' => '2024-04-05',
        ];
        foreach ($expected as $text => $date) {
            $this->assertSame($date, CellReader::date((string) $text, false)?->toStored(), (string) $text);
        }
        $this->assertSame('2024-05-04', CellReader::date('4/5/2024', true)?->toStored(), 'day first');
        $this->assertTrue(CellReader::date('c. 2019', false)?->approximate === true, '"c." is about');
    }

    public function testWhatIsNotADateIsNotGuessed(): void
    {
        foreach (['spring', '13/13/2024', '30/2/2024', '2024-02-30', '45000', 'before 2010', '2019-2020'] as $text) {
            $this->assertSame(null, CellReader::date($text, true), $text);
        }
    }

    public function testADayAboveTwelveShowsTheOrder(): void
    {
        $this->assertTrue(CellReader::showsDayFirst(['4/5/2024', '25/4/2024']));
        $this->assertFalse(CellReader::showsDayFirst(['4/5/2024', '4/25/2024', '2024']));
    }

    public function testSharesInPercentAndAsParts(): void
    {
        foreach (['50%' => 50.0, '50' => 50.0, '0.5' => 50.0, '1' => 100.0, '1%' => 1.0, '37,5 %' => 37.5, '0' => 0.0] as $text => $percent) {
            $this->assertSame($percent, CellReader::share((string) $text), (string) $text);
        }
        foreach (['120', 'half', '-5', '50/50'] as $text) {
            $this->assertSame(null, CellReader::share($text), $text);
        }
    }

    public function testTraitsClassesAndNumbers(): void
    {
        $this->assertSame(TraitState::Shows, CellReader::traitState('Homozygous'));
        $this->assertSame(TraitState::Carrier, CellReader::traitState('het'));
        $this->assertSame(TraitState::Possible66, CellReader::traitState('66%'));
        $this->assertSame(null, CellReader::traitState('1'), 'yes, or one copy of the gene');
        $this->assertSame(null, CellReader::traitState('yes'), 'does not say how many copies');

        $this->assertSame(HybridClass::PureSpecies, CellReader::hybridClass('pure'));
        $this->assertSame(HybridClass::ComplexHybrid, CellReader::hybridClass('Complex Hybrid'));
        $this->assertSame(null, CellReader::hybridClass('hybrid'));

        foreach (['F1' => 'f1', 'f 2' => 'f2', 'F6' => 'f4_or_later', 'BC1' => 'bc1', 'Backcross 2' => 'bc2', 'BC4' => 'bc3_or_later',
            'Backcross 1 (BC1)' => 'bc1', 'F4 or later' => 'f4_or_later'] as $text => $value) {
            $this->assertSame($value, CellReader::generation($text)?->value, $text);
        }
        foreach (['F0', 'F12', 'backcross', 'BC1 to Bog Star', 'hybrid', '1'] as $text) {
            $this->assertSame(null, CellReader::generation($text), $text);
        }

        $this->assertSame(3, CellReader::number('3'));
        $this->assertSame(3, CellReader::number('3.0'));
        foreach (['0', '2.5', 'a few', (string) (CopyReceipt::NUMBER_MAX + 1)] as $text) {
            $this->assertSame(null, CellReader::number($text), $text);
        }
        $this->assertSame('division', CellReader::receivedAs('Divisions', ['seed' => 'Seed', 'division' => 'Division']));
        $this->assertSame(null, CellReader::receivedAs('gift', ['seed' => 'Seed', 'division' => 'Division']));
    }
}
