<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Fields;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Fields\FieldDefinition;
use SarrSelectReg\Fields\FieldDefinitionService;
use SarrSelectReg\Fields\FieldRepository;
use SarrSelectReg\Fields\FieldValueRepository;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\OptionItem;
use SarrSelectReg\Fields\OptionItemService;
use SarrSelectReg\Fields\OptionList;
use SarrSelectReg\Fields\OptionListRepository;
use SarrSelectReg\Fields\OptionListService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Tests\TestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * Shared set-up for the field builder tests: a fresh database, the services,
 * an Admin and a Grower, and short helpers to make lists and fields.
 */
abstract class FieldsTestCase extends TestCase
{
    protected Database $db;
    protected FieldRepository $fieldRepository;
    protected OptionListRepository $listRepository;
    protected OptionListService $lists;
    protected OptionItemService $listItems;
    protected FieldDefinitionService $fields;
    protected FieldValueService $values;
    protected User $admin;
    protected User $grower;

    public function setUp(): void
    {
        $this->db = $this->freshDatabase();
        $changeLog = new ChangeLog($this->db);
        $this->fieldRepository = new FieldRepository($this->db);
        $this->listRepository = new OptionListRepository($this->db);
        $this->lists = new OptionListService($this->db, $this->listRepository, $this->fieldRepository, $changeLog);
        $this->listItems = new OptionItemService($this->db, $this->listRepository, $changeLog);
        $this->fields = new FieldDefinitionService($this->db, $this->fieldRepository, $this->listRepository, $changeLog);
        $this->values = new FieldValueService(
            $this->db,
            $this->fieldRepository,
            $this->listRepository,
            new FieldValueRepository($this->db),
            $changeLog
        );

        $users = new UserRepository($this->db);
        $this->admin = $users->findById($users->create('Ada Admin', 'ada@example.org', self::unusedPasswordHash(), Role::Admin));
        $this->grower = $users->findById($users->create('Gus Grower', 'gus@example.org', self::unusedPasswordHash(), Role::Grower));
    }

    /**
     * A list with the given choices. Returns the list and its items by label.
     *
     * @param list<string> $labels
     * @return array{0: OptionList, 1: array<string, OptionItem>}
     */
    protected function makeList(string $name, array $labels, ?OptionList $parent = null, ?OptionItem $parentItem = null): array
    {
        $list = $this->lists->createList($this->admin, $name, '', $parent?->id);
        if ($labels !== []) {
            $this->listItems->addItems($this->admin, $list->id, implode("\n", $labels), $parentItem?->id);
        }

        return [$list, $this->itemsByLabel($list)];
    }

    /** @return array<string, OptionItem> */
    protected function itemsByLabel(OptionList $list): array
    {
        $items = [];
        foreach ($this->listRepository->items($list->id, false) as $item) {
            $items[$item->label] = $item;
        }

        return $items;
    }

    /** @param array<string, mixed> $overrides */
    protected function makeField(RecordType $type, string $label, string $inputType, array $overrides = []): FieldDefinition
    {
        return $this->fields->create($this->admin, $type, $overrides + [
            'label'               => $label,
            'help_text'           => '',
            'input_type'          => $inputType,
            'option_list_id'      => null,
            'depends_on_field_id' => null,
            'section'             => '',
            'is_required'         => false,
            'is_public'           => true,
        ]);
    }
}
