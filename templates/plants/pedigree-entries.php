<?php
/**
 * The parents of one plant on the Pedigree page, as list items. Under each
 * parent with a plant record it draws itself again for that plant's parents.
 *
 * @var \SarrSelectReg\Core\View                  $this
 * @var \SarrSelectReg\Plants\Plant               $child   the plant whose parents these are
 * @var list<\SarrSelectReg\Plants\PedigreeEntry> $entries
 * @var array<int, \SarrSelectReg\Plants\PlantMakeup> $makeups
 * @var array<int, list<\SarrSelectReg\Plants\PlantOtherName>> $otherNames
 * @var list<int>                                 $editableIds the plants on the page this viewer may edit
 */
use SarrSelectReg\Plants\PedigreeState;
?>
<?php foreach ($entries as $entry): ?>
    <?php
    $plant = $entry->plant;
    $isWrittenOut = $entry->state === PedigreeState::Linked && $plant !== null;

    // What the line says after the parent's name, in order; each is HTML.
    $details = [];
    if ($plant !== null) {
        $details[] = '<a href="' . $this->e($this->url($plant->path())) . '">' . $this->e($plant->code()) . '</a>'
            . ($entry->recordName() === null ? '' : ' (' . $this->e($entry->recordName()) . ')');
    }
    if ($isWrittenOut) {
        $names = $entry->furtherNames($otherNames[$plant->id] ?? []);
        $details[] = $this->e($makeups[$plant->id]->class?->label() ?? '');
        $details[] = $this->e($plant->generation?->phrase() ?? '');
        $details[] = $names === [] ? '' : '<span class="muted">also known as ' . $this->e(implode('; ', $names)) . '</span>';
    }
    $details[] = match ($entry->state) {
        PedigreeState::ShownAbove => '<a href="#' . $this->e((string) $plant?->code()) . '">shown above</a>',
        PedigreeState::ShownBelow => '<a href="#' . $this->e((string) $plant?->code()) . '">shown below</a>',
        PedigreeState::Removed    => '<span class="muted">record removed</span>',
        PedigreeState::NameOnly   => '<span class="muted">no plant record linked</span>',
        default                   => '',
    };
    if ($entry->state === PedigreeState::NameOnly && in_array($child->id, $editableIds, true)) {
        // The Origin card holds the form, or says on which cross's page it is.
        $details[] = '<a href="' . $this->e($this->url($child->path())) . '#origin">Link its record'
            . '<span class="visually-hidden"> (' . $this->e($entry->name()) . ')</span></a>';
    }
    ?>
    <li<?= $isWrittenOut ? ' id="' . $this->e($plant->code()) . '"' : '' ?>>
        <span class="pedigree__line"><strong><?= $this->e($entry->side->label()) ?>:</strong>
            <?= $this->e($entry->name()) ?><?php foreach (array_filter($details) as $detail): ?> · <?= $detail ?><?php endforeach; ?></span>
        <?php if ($isWrittenOut): ?>
            <ul>
                <?php if ($entry->goesFurther()): ?>
                    <li><a href="<?= $this->e($this->url($plant->path() . '/pedigree')) ?>">Its own pedigree<span class="visually-hidden"> (<?= $this->e($plant->code()) ?>)</span></a> <span class="muted">goes further back</span></li>
                <?php elseif ($entry->parents === []): ?>
                    <li>
                        <span class="muted">Parents not recorded</span>
                        <?php if (in_array($plant->id, $editableIds, true)): ?>
                            · <a href="<?= $this->e($this->url($plant->path() . '/edit')) ?>">Add them<span class="visually-hidden"> (the parents of <?= $this->e($plant->code()) ?>)</span></a>
                        <?php endif; ?>
                    </li>
                <?php else: ?>
                    <?= $this->partial('plants/pedigree-entries', [
                        'child' => $plant, 'entries' => $entry->parents,
                        'makeups' => $makeups, 'otherNames' => $otherNames, 'editableIds' => $editableIds,
                    ]) ?>
                <?php endif; ?>
            </ul>
        <?php endif; ?>
    </li>
<?php endforeach; ?>
