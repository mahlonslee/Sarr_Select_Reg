<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Crosses\ParentName;
use SarrSelectReg\Tests\TestCase;

final class ParentNameAndCodeTest extends TestCase
{
    public function testCleanTidiesSpacesOnly(): void
    {
        $this->assertSame("S. flava 'Copper Top'", ParentName::clean("  S.   flava\t'Copper Top' "));
    }

    public function testKeyIgnoresCaseSpacesAndHybridSign(): void
    {
        $this->assertSame(ParentName::key('S. flava'), ParentName::key('s.  FLAVA'));
        $this->assertSame(ParentName::key('(leucophylla × purpurea)'), ParentName::key('( Leucophylla x purpurea )'));
    }

    public function testKeyLeavesLettersXInsideWordsAlone(): void
    {
        $this->assertSame('alexis', ParentName::key('Alexis'));
        $this->assertTrue(ParentName::key('Max x Rex') === 'max × rex');
    }

    public function testRecordCodeRoundTrip(): void
    {
        $this->assertSame('DC-000004', RecordCode::format('DC', 4));
        $this->assertSame(4, RecordCode::parse('DC', 'DC-000004'));
        $this->assertSame(4, RecordCode::parse('DC', ' dc-4 '));
        $this->assertSame(null, RecordCode::parse('DC', 'SC-000004'), 'wrong prefix');
        $this->assertSame(null, RecordCode::parse('DC', 'DC-000000'), 'id 0 does not exist');
        $this->assertSame(null, RecordCode::parse('DC', 'new'));
    }
}
