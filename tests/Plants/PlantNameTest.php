<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Plants\PlantName;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Tests\TestCase;

/**
 * The full name of a plant, worked out from its parts or typed (D159, answer
 * a; PLANT_PAGE_PLAN.md step 4), and its quotation marks by stage (D166,
 * NAME_MARKS_PLAN.md section 1). PlantName needs no database.
 */
final class PlantNameTest extends TestCase
{
    public function testEachCombinationOfFilledPartsMakesItsPlainName(): void
    {
        $cases = [
            'Sarracenia flava var. atropurpurea Kimber Red Ruffles' => ['flava', 'var. atropurpurea', 'Kimber Red Ruffles'],
            'Sarracenia flava var. atropurpurea'                    => ['flava', 'var. atropurpurea', ''],
            'Sarracenia flava Kimber Red Ruffles'                   => ['flava', '', 'Kimber Red Ruffles'],
            'Sarracenia flava'                                      => ['flava', '', ''],
            'Sarracenia var. atropurpurea Kimber Red Ruffles'       => ['', 'var. atropurpurea', 'Kimber Red Ruffles'],
            'Sarracenia var. atropurpurea'                          => ['', 'var. atropurpurea', ''],
            'Sarracenia Kimber Red Ruffles'                         => ['', '', 'Kimber Red Ruffles'],
        ];
        foreach ($cases as $name => $parts) {
            $this->assertSame($name, PlantName::fromParts(...$parts));
        }
    }

    public function testNoPartFilledMakesNoName(): void
    {
        $this->assertSame(null, PlantName::fromParts('', '', ''));
        $this->assertSame(null, PlantName::full('', '', '', ''));
        $this->assertSame(null, PlantName::forStage(null, 'Big Red', Stage::RegisteredCultivar));
    }

    public function testThePartsPrintAsTyped(): void
    {
        // Nothing is put in capitals, abbreviated or given a hybrid sign.
        $this->assertSame('Sarracenia × moorei Hot Lips', PlantName::fromParts('× moorei', '', 'Hot Lips'));
        $this->assertSame('Sarracenia xMoorei', PlantName::fromParts('xMoorei', '', ''));
        $this->assertSame('Sarracenia FLAVA Atropurpurea', PlantName::fromParts('FLAVA', 'Atropurpurea', ''));
    }

    public function testATypedNameWinsOverTheParts(): void
    {
        $this->assertSame('Clone 3', PlantName::full('Clone 3', 'flava', 'var. ornata', 'Big Red'));
        $this->assertSame('Sarracenia flava Big Red', PlantName::full('', 'flava', '', 'Big Red'));
    }

    public function testSpacesAreTidiedAndMarksTakenOut(): void
    {
        $this->assertSame('a b', PlantName::clean("  a \t b\n"));
        $this->assertSame('', PlantName::clean("  \t "));
        foreach (['"Hot Lips"', "'Hot Lips'", '“Hot Lips”', '‘Hot Lips’', ' " Hot  Lips " ', '""Hot Lips""'] as $typed) {
            $this->assertSame('Hot Lips', PlantName::clean($typed), $typed);
        }
        // An apostrophe inside a word is kept; marks in any part go.
        $this->assertSame("Adrian Slack's Best", PlantName::clean("Adrian Slack's Best"));
        $this->assertSame('Big Red One', PlantName::clean('Big "Red" One'));
        $this->assertSame('MK F195', PlantName::clean("'MK F195'"));
    }

    public function testAMadeNameIsMarkedByStage(): void
    {
        $plain = 'Sarracenia flava Kimber Red Ruffles';
        foreach ([Stage::Individual, Stage::Candidate, Stage::Select] as $stage) {
            $this->assertSame($plain, PlantName::forStage($plain, 'Kimber Red Ruffles', $stage, true), $stage->value);
        }
        $this->assertSame("Sarracenia flava 'Kimber Red Ruffles'", PlantName::forStage($plain, 'Kimber Red Ruffles', Stage::Cultivar, true));
        $this->assertSame("Sarracenia flava 'Kimber Red Ruffles'", PlantName::forStage($plain, 'Kimber Red Ruffles', Stage::RegisteredCultivar, true));
    }

    public function testInAMadeNameTheCloneNameIsTheEndEvenWhenItAppearsEarlier(): void
    {
        $this->assertSame("Sarracenia Flava 'Flava'", PlantName::forStage('Sarracenia Flava Flava', 'Flava', Stage::Cultivar, true));
    }

    public function testInATypedNameTheCloneNameFoundOnceIsMarkedAsTyped(): void
    {
        $this->assertSame("Flava MK F195 'Kimber Red Ruffles'", PlantName::forStage('Flava MK F195 Kimber Red Ruffles', 'Kimber Red Ruffles', Stage::Cultivar));
        // Capitals are ignored when finding it; the name keeps them as typed.
        $this->assertSame("xMoorei 'yellow HORNET' big", PlantName::forStage('xMoorei yellow HORNET big', 'Yellow Hornet', Stage::RegisteredCultivar));
        $this->assertSame("Flava 'Kimber's Sister'", PlantName::forStage("Flava Kimber's Sister", "Kimber's Sister", Stage::Cultivar));
        $this->assertSame("(Flava 'Pastel' x Alata)", PlantName::forStage('(Flava Pastel x Alata)', 'Pastel', Stage::Cultivar));
    }

    public function testATypedNameWhereTheCloneNameCannotBePlacedIsShownAsTyped(): void
    {
        // Twice, not at all, or only inside another word: the site never guesses.
        $this->assertSame('Flava Pastel x Pastel', PlantName::forStage('Flava Pastel x Pastel', 'Pastel', Stage::Cultivar));
        $this->assertSame('Flava Goldie', PlantName::forStage('Flava Goldie', 'Pastel', Stage::Cultivar));
        $this->assertSame('Flava Pastels', PlantName::forStage('Flava Pastels', 'Pastel', Stage::Cultivar));
        $this->assertSame('Flava Goldie', PlantName::forStage('Flava Goldie', '', Stage::Cultivar));
        $this->assertSame(2, PlantName::cloneCount('Flava Pastel x pastel', 'Pastel'));
        $this->assertSame(0, PlantName::cloneCount('Flava Pastels', 'Pastel'));
    }

    public function testThePlainNameAndTheKeyIgnoreTheMarks(): void
    {
        $this->assertSame('Sarracenia flava Big Red', PlantName::plain('Sarracenia flava "Big Red"'));
        $this->assertSame(PlantName::key("Flava 'Pastel'"), PlantName::key('Flava Pastel'));
        $this->assertSame(PlantName::key('Flava "Pastel"'), PlantName::key('FLAVA  pastel'));
        $this->assertSame('flava pastel', PlantName::key("Flava 'Pastel'"));
        $this->assertSame(null, PlantName::key(null));
    }

    public function testMarkingAndStrippingGoBackToThePlainName(): void
    {
        foreach (["Flava Kimber's Sister", 'Flava Pastel, red', '(Alata Night x Flava Pastel)', 'x Dragon Queen'] as $plain) {
            foreach ([Stage::Cultivar, Stage::RegisteredCultivar] as $stage) {
                $clone = $plain === 'x Dragon Queen' ? 'Dragon Queen' : ($plain === "Flava Kimber's Sister" ? "Kimber's Sister" : 'Pastel');
                $marked = (string) PlantName::forStage($plain, $clone, $stage);
                $this->assertTrue($marked !== $plain, $marked);
                $this->assertSame($plain, PlantName::plain($marked), $marked);
            }
        }
    }

    public function testTheFourPartsAreTheseInThisOrder(): void
    {
        $this->assertSame(
            ['species_or_hybrid' => 'Species or hybrid', 'variety' => 'Variety', 'clone_name' => 'Clone name', 'breeder_code' => 'Breeder code'],
            PlantName::PARTS
        );
    }
}
