<?php

declare(strict_types=1);

namespace SarrSelectReg\Core\Wiring;

use SarrSelectReg\Corrections\CorrectionCloser;
use SarrSelectReg\Corrections\CorrectionFields;
use SarrSelectReg\Corrections\CorrectionReader;
use SarrSelectReg\Corrections\CorrectionRepository;
use SarrSelectReg\Corrections\CorrectionService;

/**
 * The wiring of suggested corrections (DECISIONS D162): the fields a record
 * offers, what a page may show, the actions, and the closing of suggestions
 * that can no longer be decided.
 *
 * Part of Core\App, which uses this trait; it is not used anywhere else.
 * `$this` is always the App, so these methods call its other factories
 * (db(), changeLog(), and those of the other traits in this folder).
 */
trait CorrectionWiring
{
    public function correctionRepository(): CorrectionRepository
    {
        return new CorrectionRepository($this->db());
    }

    /** Which fields a record offers for a suggestion, and their values now. */
    public function correctionFields(): CorrectionFields
    {
        return new CorrectionFields(
            $this->plantRepository(),
            $this->directionalCrossRepository(),
            $this->seedCrossRepository(),
            $this->growoutRepository(),
            $this->fieldRepository(),
            $this->fieldValueService()
        );
    }

    /** What a page may show about suggestions, and the lists of them; reads only. */
    public function correctionReader(): CorrectionReader
    {
        return new CorrectionReader(
            $this->correctionRepository(),
            $this->correctionFields(),
            $this->plantService(),
            $this->directionalCrossService(),
            $this->seedCrossService(),
            $this->growoutService()
        );
    }

    public function correctionService(): CorrectionService
    {
        return new CorrectionService(
            $this->db(),
            $this->correctionRepository(),
            $this->correctionFields(),
            $this->correctionReader(),
            $this->changeLog()
        );
    }

    /** Closes open suggestions when a plant is removed or merged, or the suggester blocked. */
    public function correctionCloser(): CorrectionCloser
    {
        return new CorrectionCloser($this->correctionRepository(), $this->changeLog());
    }
}
