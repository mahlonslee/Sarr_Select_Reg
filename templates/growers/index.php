<?php
/**
 * The Growers list: members with something public under their name, by name,
 * a page at a time, with a search box. Open to everyone. Clicking a column
 * heading sorts the whole list by it (D178); on a phone, where each member is
 * a block, a "Sort by" dropdown does (D187).
 *
 * Each name links to the grower's own page (/growers/<number>).
 *
 * @var \SarrSelectReg\Core\View                         $this
 * @var list<\SarrSelectReg\Growers\GrowerListing>       $growers     this page's members
 * @var \SarrSelectReg\Core\Pagination                   $pagination
 * @var string                                           $query       the search text ('' when not searching)
 * @var \SarrSelectReg\Core\SortOrder                    $sort        the order the list is in (GrowerListOrder)
 */

use SarrSelectReg\Core\Text;

// The search and the order each stay in the address when the other changes.
$searchQuery = $query === '' ? [] : ['q' => $query];
$sortText = $sort->toText();
$sortQuery = $sortText === '' ? [] : ['sort' => $sortText];
?>
<h1>Growers</h1>
<p class="muted">
    Members who have added records, hold plants with their name shown, or have shared public reports or photos.
    A member can leave this list on their My account page.
</p>

<form method="get" action="<?= $this->e($this->url('/growers')) ?>" class="inline-form" role="search">
    <label class="visually-hidden" for="growers-search">Search growers by name</label>
    <input type="search" name="q" id="growers-search" value="<?= $this->e($query) ?>" maxlength="60" placeholder="Name">
    <?php // A new search keeps the order the list is sorted in. ?>
    <?php foreach ($sortQuery as $name => $value): ?>
        <input type="hidden" name="<?= $this->e($name) ?>" value="<?= $this->e($value) ?>">
    <?php endforeach; ?>
    <button type="submit" class="btn">Search</button>
    <?php if ($query !== ''): ?>
        <a href="<?= $this->e($this->url('/growers', $sortQuery)) ?>">Show all</a>
    <?php endif; ?>
</form>

<section class="card">
    <?php if ($growers === [] && $query !== ''): ?>
        <p>No listed grower has a name matching “<?= $this->e($query) ?>”.</p>
    <?php elseif ($growers === []): ?>
        <p class="muted">No growers are listed yet.</p>
    <?php else: ?>
        <?php if ($query !== ''): ?>
            <p class="muted"><?= $this->e((string) $pagination->total) ?> <?= $pagination->total === 1 ? 'grower matches' : 'growers match' ?> “<?= $this->e($query) ?>”.</p>
        <?php endif; ?>
        <?= $this->partial('partials/sort-line', [
            'sort' => $sort, 'path' => '/growers', 'query' => $searchQuery, 'defaultWords' => 'By name',
        ]) ?>
        <?php // Shown on a phone only, where the column headings are hidden (site.css). ?>
        <?= $this->partial('partials/sort-select', [
            'sort' => $sort, 'path' => '/growers', 'query' => $searchQuery, 'id' => 'growers-sort',
        ]) ?>
        <?php
        // A cell's label, for the phone layout, where the headings are hidden and each
        // row is a block (.list-blocks, D181).
        $label = fn (string $column): string => $sort->column($column)->label;
        $dash = '<span class="muted">—</span>';
        ?>
        <div class="table-scroll">
            <table class="table table--sort-select list-blocks">
                <thead>
                    <tr>
                        <?php // Every column is sortable, in the order GrowerListOrder names them; each heading is a link (D178). ?>
                        <?php // A heading of two words may wrap, so the list fits a tablet held upright (768 px, D201). ?>
                        <?php foreach ($sort->offered() as $column): ?>
                            <?= $this->partial('partials/sort-heading', [
                                'sort' => $sort, 'column' => $column->name, 'path' => '/growers', 'query' => $searchQuery,
                                'class' => 'table__wrap-heading',
                            ]) ?>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($growers as $grower): ?>
                    <tr>
                        <td class="list-blocks__title"><a href="<?= $this->e($this->url($grower->path())) ?>"><?= $this->e($grower->displayName) ?></a></td>
                        <?php // A dash keeps the columns in line on a wide screen; in a phone's block its line is left out. ?>
                        <td<?= $grower->growingZone === null ? ' class="list-blocks__empty"' : '' ?> data-label="<?= $this->e($label('zone')) ?>"><?= $grower->growingZone !== null ? $this->e($grower->growingZone) : $dash ?></td>
                        <td<?= $grower->location === null ? ' class="list-blocks__empty"' : '' ?> data-label="<?= $this->e($label('location')) ?>"><?= $grower->location !== null ? $this->e($grower->location) : $dash ?></td>
                        <td class="nowrap" data-label="<?= $this->e($label('joined')) ?>"><?= $this->e($grower->joinedMonth()) ?></td>
                        <?php // The four numbers share one line in a phone's block. ?>
                        <?php foreach (['records' => $grower->records, 'holdings' => $grower->holdings, 'reports' => $grower->reports, 'photos' => $grower->photos] as $column => $count): ?>
                            <td class="list-blocks__count" data-label="<?= $this->e($label($column)) ?>"><?= $this->e(Text::number($count)) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="muted small">
            Counted: the crosses, Growouts and plant records a member added, the plants they hold with their name
            shown, and their public reports and photos, except those about a plant they no longer hold. Nothing
            private is counted.
        </p>
        <?= $this->partial('partials/pagination', [
            'pagination' => $pagination, 'path' => '/growers', 'query' => $searchQuery + $sortQuery,
        ]) ?>
    <?php endif; ?>
</section>
