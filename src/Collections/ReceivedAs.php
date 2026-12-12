<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

use SarrSelectReg\Fields\OptionItem;
use SarrSelectReg\Fields\OptionList;
use SarrSelectReg\Fields\OptionListRepository;

/**
 * The choices of "Received as" (D160, item 21): the system list
 * OptionList::RECEIVED_AS, which an Admin keeps under Admin > Lists.
 *
 * grower_copies.received_as and copy_receipts.received_as store a choice's
 * key (option_items.system_key: 'division'), not its label, so an Admin can
 * reword a label and every record shows the new words. A retired choice is
 * no longer offered, but a record that has it keeps it and shows its label.
 * The list is read once, the first time it is needed.
 */
final class ReceivedAs
{
    /** @var list<OptionItem>|null every choice, retired ones too, in list order; null until read */
    private ?array $items = null;

    public function __construct(private readonly OptionListRepository $lists)
    {
    }

    /**
     * The choices a form offers: the active ones, and the record's own
     * choice when it has since been retired, marked "(retired)".
     *
     * @param string|null $current the key the record has now
     * @return array<string, string> key => label, in list order
     */
    public function choices(?string $current = null): array
    {
        $choices = [];
        foreach ($this->items() as $item) {
            if ($item->systemKey === null) {
                continue;
            }
            if ($item->isActive) {
                $choices[$item->systemKey] = $item->label;
            } elseif ($item->systemKey === $current) {
                $choices[$item->systemKey] = $item->label . ' (retired)';
            }
        }

        return $choices;
    }

    /** True when a form may save this key: an active choice, or the one the record already has. */
    public function allows(string $key, ?string $current = null): bool
    {
        return isset($this->choices($current)[$key]);
    }

    /**
     * The words for a stored key, retired choices included; the key itself
     * when no choice has it (a row older than the list), null when nothing is
     * recorded.
     */
    public function label(?string $stored): ?string
    {
        if ($stored === null) {
            return null;
        }
        foreach ($this->items() as $item) {
            if ($item->systemKey === $stored) {
                return $item->label;
            }
        }

        return $stored;
    }

    /** @return list<OptionItem> */
    private function items(): array
    {
        return $this->items ??= $this->lists->itemsOfSystemList(OptionList::RECEIVED_AS);
    }
}
