<?php
/**
 * Browse by classification (/classification, D194): the plants counted at
 * each level of the hierarchy the owner set out (D193), All plants > class >
 * species > variety > traits. Every label with a count is a link to the
 * Plants list narrowed to those plants, so the number here is the number
 * the list shows. "No variety recorded", "Class not recorded" and the
 * Primary Hybrid pairs are counts only: the list has no filter for them.
 *
 * One card per class. Under a class its species, under a species its
 * varieties; after each, the traits its plants show or carry. Traits are
 * counts, not branches: a plant may have several or none.
 *
 * Plain nested lists, no JavaScript: a phone reads them top to bottom.
 *
 * @var \SarrSelectReg\Core\View                   $this
 * @var \SarrSelectReg\Plants\ClassificationBranch $tree the root, "All plants" (ClassificationReader::tree())
 */
use SarrSelectReg\Core\Text;
use SarrSelectReg\Plants\ClassificationBranch;
use SarrSelectReg\Plants\HybridClass;

// A branch's label as a link to its list (or plain text when the list has no filter for it), then its count.
$named = function (ClassificationBranch $branch): string {
    $label = $this->e($branch->label);
    $name = $branch->query === null
        ? '<span class="classification__name">' . $label . '</span>'
        : '<a class="classification__name" href="' . $this->e($this->url('/plants', $branch->query)) . '">' . $label . '</a>';

    return $name . ' <span class="classification__count">' . $this->e(Text::number($branch->count)) . '</span>';
};

// The traits line of a branch: "Shows or carries: AF 4, Lidless 1", each a link to its list.
$traits = function (ClassificationBranch $branch) use ($named): string {
    if ($branch->traits === []) {
        return '';
    }

    return '<p class="classification__traits"><span class="muted">Shows or carries:</span> '
        . implode(', ', array_map($named, $branch->traits)) . '</p>';
};

// A list of branches, each with its traits and the next level down.
$branches = function (array $list, string $class) use (&$branches, $named, $traits): string {
    if ($list === []) {
        return '';
    }
    $items = '';
    foreach ($list as $branch) {
        $items .= '<li>' . $named($branch) . $traits($branch) . $branches($branch->children, 'classification__list') . '</li>';
    }

    return '<ul class="' . $class . '">' . $items . '</ul>';
};
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [['label' => 'Plants', 'path' => '/plants']]]) ?>

<h1>Browse by classification</h1>
<p class="muted">
    The plants on record by class, then by the species in their makeup, then by variety, with the traits
    their plants show or carry. Each name opens the Plants list narrowed to it. A plant with two species or
    two varieties is counted under each, so the counts of a level can add up to more than the level above.
</p>

<section class="card classification">
    <h2 class="classification__heading"><?= $named($tree) ?></h2>
    <?= $traits($tree) ?>
    <?php if ($tree->count === 0): ?>
        <p class="muted">No plants are recorded yet.</p>
    <?php endif; ?>
</section>

<?php foreach ($tree->children as $class): ?>
    <section class="card classification">
        <h2 class="classification__heading"><?= $named($class) ?></h2>
        <?= $traits($class) ?>
        <?php if ($class->children !== []): ?>
            <?php // Under Pure Species a plant is its species; under a hybrid, a species is one of several in it. ?>
            <h3><?= ($class->query['class'] ?? '') === HybridClass::PureSpecies->value ? 'By species' : 'By species in the makeup' ?></h3>
            <?= $branches($class->children, 'classification__list classification__list--top') ?>
        <?php endif; ?>
        <?php if ($class->pairs !== []): ?>
            <h3>By their two species</h3>
            <?= $branches($class->pairs, 'classification__list classification__list--top') ?>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
