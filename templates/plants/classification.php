<?php
/**
 * Browse by classification (/classification, D194): the plants counted at
 * each level of the hierarchy the owner set out (D193), All plants > class >
 * species > variety > traits. Every label with a count is a link to the
 * Plants list narrowed to those plants, so the number here is the number
 * the list shows. "No variety recorded" and "Class not recorded" are counts
 * only: the list has no filter for them. Under a species, a variety or a pair
 * stand the names others use for it, and who does (D228).
 *
 * One card per class, with links to them at the top. Under a class its
 * species, under a species its varieties; after each, the traits its plants
 * show or carry. Traits are counts, not branches: a plant may have several
 * or none.
 *
 * Kept short (D197): what is under each species (its varieties and traits)
 * is folded into a closed <details> under the species' name and count; the
 * class cards and their trait lines stay open. Traits are written by their short names
 * (AF, VL, WDwarf), explained once at the top (plants/trait-key.php). On a
 * desktop the species of a class stand in two columns and the pairs in
 * three (site.css, "Browse by classification").
 *
 * Plain HTML, no JavaScript: a phone reads it top to bottom.
 *
 * @var \SarrSelectReg\Core\View                   $this
 * @var \SarrSelectReg\Plants\ClassificationBranch $tree the root, "All plants" (ClassificationReader::tree())
 */
use SarrSelectReg\Core\Text;
use SarrSelectReg\Plants\ClassificationBranch;
use SarrSelectReg\Plants\HybridClass;

// A branch's label as a link to its list (or plain text when the list has no filter for it), then its count.
// A trait shows its short name, its full name the title and what a screen reader says, as on the pills (D193).
$named = function (ClassificationBranch $branch): string {
    $short = $branch->trait?->shortName() ?? $branch->label;
    $label = $short === $branch->label
        ? $this->e($branch->label)
        : '<span aria-hidden="true">' . $this->e($short) . '</span><span class="visually-hidden">' . $this->e($branch->label) . '</span>';
    $title = $short === $branch->label ? '' : ' title="' . $this->e($branch->label) . '"';
    $name = $branch->query === null
        ? '<span class="classification__name"' . $title . '>' . $label . '</span>'
        : '<a class="classification__name" href="' . $this->e($this->url('/plants', $branch->query)) . '"' . $title . '>' . $label . '</a>';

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

// What others call a branch, a line each: "Kew: Sarracenia jonesii, a species".
$otherNames = function (ClassificationBranch $branch): string {
    return implode('', array_map(
        fn (string $line): string => '<p class="classification__names muted small">' . $this->e($line) . '</p>',
        $branch->names
    ));
};

// A list of branches, each with its traits and the next level down. With $fold, what is under a
// branch is folded into a closed <details> under its name: "Varieties and traits", "Varieties" or
// "Traits". The name's link stays outside the summary, which is a control of its own.
$branches = function (array $list, string $class, bool $fold = false) use (&$branches, $named, $traits, $otherNames): string {
    if ($list === []) {
        return '';
    }
    $items = '';
    foreach ($list as $branch) {
        $inside = $traits($branch) . $branches($branch->children, 'classification__list');
        if ($fold && $inside !== '') {
            $what = match (true) {
                $branch->children === [] => 'Traits',
                $branch->traits === []   => 'Varieties',
                default                  => 'Varieties and traits',
            };
            $inside = '<details class="classification__fold"><summary>' . $what
                . '<span class="visually-hidden"> of ' . $this->e($branch->label) . '</span></summary>' . $inside . '</details>';
        }
        $items .= '<li>' . $named($branch) . $otherNames($branch) . $inside . '</li>';
    }

    return '<ul class="' . $class . '">' . $items . '</ul>';
};

// The id of a class's card, for the links at the top: "class-pure_species", "class-none".
$cardId = static fn (ClassificationBranch $class): string => 'class-' . ($class->query['class'] ?? 'none');
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [['label' => 'Plants', 'path' => '/plants']]]) ?>

<h1>Browse by classification</h1>
<p class="muted">
    The plants on record by class, then by the species in their makeup, then by variety, with the traits
    their plants show or carry. Each name opens the Plants list narrowed to it; open a species to see its
    varieties and traits. A plant with two species or two varieties is counted under each, so the counts of
    a level can add up to more than the level above.
</p>
<?= $this->partial('plants/trait-key', [
    'lead'   => 'Traits are written short:',
    'traits' => array_values(array_filter(array_map(
        static fn (ClassificationBranch $trait) => $trait->trait,
        $tree->traits
    ))),
]) ?>

<section class="card classification">
    <h2 class="classification__heading"><?= $named($tree) ?></h2>
    <?= $traits($tree) ?>
    <?php if ($tree->count === 0): ?>
        <p class="muted">No plants are recorded yet.</p>
    <?php else: ?>
        <nav class="classification__jump" aria-label="Classes">
            <ul>
                <?php foreach ($tree->children as $class): ?>
                    <li><a href="#<?= $this->e($cardId($class)) ?>"><?= $this->e($class->label) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </nav>
    <?php endif; ?>
</section>

<?php foreach ($tree->children as $class): ?>
    <section class="card classification" id="<?= $this->e($cardId($class)) ?>">
        <h2 class="classification__heading"><?= $named($class) ?></h2>
        <?= $traits($class) ?>
        <?php if ($class->children !== []): ?>
            <?php // Under Pure Species a plant is its species; under a hybrid, a species is one of several in it. ?>
            <h3><?= ($class->query['class'] ?? '') === HybridClass::PureSpecies->value ? 'By species' : 'By species in the makeup' ?></h3>
            <?= $branches($class->children, 'classification__list classification__list--top classification__list--species', true) ?>
        <?php endif; ?>
        <?php if ($class->pairs !== []): ?>
            <h3>By their two species</h3>
            <?= $branches($class->pairs, 'classification__list classification__list--top classification__list--pairs') ?>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
