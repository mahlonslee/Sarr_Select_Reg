<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Corrections;

use SarrSelectReg\Corrections\CorrectionReader;
use SarrSelectReg\Corrections\CorrectionService;
use SarrSelectReg\Corrections\CorrectionSuggestion;
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * Shared set-up for the tests of suggested corrections (DECISIONS D162):
 * SARR-1 "Big Red", picked out of GO-1 by $grower, who therefore is its
 * creator; $otherGrower cannot edit it and suggests. $thirdGrower is a
 * member who has nothing to do with it.
 */
abstract class CorrectionTestCase extends ControllerTestCase
{
    protected CorrectionService $corrections;
    protected CorrectionReader $reader;
    protected Plant $plant;
    protected User $thirdGrower;

    public function setUp(): void
    {
        parent::setUp();
        $this->corrections = $this->app()->correctionService();
        $this->reader = $this->app()->correctionReader();
        $this->plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $users = new UserRepository($this->db);
        $this->thirdGrower = $users->findById($users->create('Tess Third', 'tess@example.org', self::unusedPasswordHash(), Role::Grower));
    }

    /** $otherGrower suggests a new name for SARR-1. */
    protected function suggestName(string $name = 'Big Red Sunset', ?User $by = null): CorrectionSuggestion
    {
        return $this->corrections->suggest(
            $by ?? $this->otherGrower,
            CorrectionTarget::Plant,
            $this->plant->id,
            'name',
            $name,
            'The label on the pot says so.'
        );
    }

    /** The record of SARR-1, as the reader and service see it. */
    protected function plantRecord(): \SarrSelectReg\Corrections\CorrectionRecord
    {
        return $this->app()->correctionFields()->find(CorrectionTarget::Plant, $this->plant->id);
    }

    /** The change log's actions about suggestions, oldest first. */
    protected function loggedActions(): array
    {
        return $this->db->fetchColumn("SELECT action FROM change_log WHERE entity_type = 'correction_suggestion' ORDER BY id");
    }
}
