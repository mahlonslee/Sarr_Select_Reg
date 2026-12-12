<?php

declare(strict_types=1);

namespace SarrSelectReg\Core\Wiring;

use SarrSelectReg\Fields\FieldDefinitionService;
use SarrSelectReg\Fields\FieldRepository;
use SarrSelectReg\Fields\FieldValueRepository;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\OptionItemService;
use SarrSelectReg\Fields\OptionListRepository;
use SarrSelectReg\Fields\OptionListService;

/**
 * The wiring of custom fields and dropdown lists (Admin > Fields, Admin >
 * Dropdown lists, and the values members fill in on records).
 *
 * Part of Core\App, which uses this trait; it is not used anywhere else.
 * `$this` is always the App, so these methods call its other factories
 * (db(), changeLog(), and those of the other traits in this folder).
 */
trait FieldWiring
{
    public function fieldRepository(): FieldRepository
    {
        return new FieldRepository($this->db());
    }

    public function optionListRepository(): OptionListRepository
    {
        return new OptionListRepository($this->db());
    }

    public function fieldDefinitionService(): FieldDefinitionService
    {
        return new FieldDefinitionService($this->db(), $this->fieldRepository(), $this->optionListRepository(), $this->changeLog());
    }

    public function optionListService(): OptionListService
    {
        return new OptionListService($this->db(), $this->optionListRepository(), $this->fieldRepository(), $this->changeLog());
    }

    public function optionItemService(): OptionItemService
    {
        return new OptionItemService($this->db(), $this->optionListRepository(), $this->changeLog());
    }

    public function fieldValueService(): FieldValueService
    {
        return new FieldValueService(
            $this->db(),
            $this->fieldRepository(),
            $this->optionListRepository(),
            new FieldValueRepository($this->db()),
            $this->changeLog()
        );
    }
}
