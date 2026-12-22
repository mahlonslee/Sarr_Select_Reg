<?php
/**
 * The plant list: Individual Plant Records, newest first, a page at a time,
 * with a search box and filters for stage, hybrid class, species, variety,
 * trait and generation (D159, answer i; D194; D230). The filters work together and stay in
 * the address, so a filtered list can be linked to and paged; Browse by
 * classification (/classification) links here with them set.
 *
 * Clicking a column heading sorts the whole list by it, and clicking it again
 * reverses it; the columns clicked before break ties (D175). The order is the
 * address's sort= value, kept by the filter form and the page links. At phone
 * width, where each plant is a block and the headings are hidden, a "Sort by"
 * dropdown offers the same orders, every column included (D180,
 * partials/sort-select.php); it works without JavaScript.
 *
 * Under each name stand the plant's class pill and trait pills, as in the
 * header of its page; the Makeup column gives its shares in short.
 *
 * The table fits a desktop page (D180, D187): "Added by" is not a column (it is
 * on the plant's own page, and the list can still be sorted by it from the
 * dropdown); the Makeup column is left out when no plant of the page has shares
 * recorded; the stage pill may wrap onto two lines; and "Added" gives the month
 * only ("Dec 2026"). At phone width the two lesser columns (From, Added:
 * .table__lesser) are hidden; the parents stay (D160, item 1).
 *
 * The filters stand on two lines on one grid, so their boxes line up: the
 * search box, stage, class and the Search button; under them the species
 * (with its variety beside it once a species with varieties is chosen, D194)
 * and trait filters (D175, D180), and the generation. On a phone every box is the screen's width,
 * the second line is folded under "More filters" unless it is in use
 * (plant-filters.js; without JavaScript it stays open), and the Search button
 * stands after it, under the boxes it sends (D198).
 *
 * Under the filters a line says that the search box reads names and parents,
 * with a "Find by ancestry" link: to the species filter when the text names
 * one species, else to Browse by classification (D205). A text that is a
 * botanist's name of a species, variety or hybrid ("S. × moorei") gets a line
 * that says what it means here and links to those plants instead (D228). A
 * second species (?with=) comes from such a link or from Browse by
 * classification; its dropdown is shown only while it is in use. A variety that was
 * asked for but belongs to another species is said to be left out.
 *
 * @var \SarrSelectReg\Core\View                         $this
 * @var list<\SarrSelectReg\Plants\Plant>                $plants       this page's plants
 * @var array<int, \SarrSelectReg\Photos\Photo>          $thumbs       plant id => its main photo, for the plants that have one
 * @var array<int, array{pod: ?\SarrSelectReg\Photos\Photo, pollen: ?\SarrSelectReg\Photos\Photo}> $parentThumbs
 *      plant id => its parents' thumbnails (PhotoReader::mainOfParents(), D176)
 * @var array<int, \SarrSelectReg\Plants\PlantMakeup>    $makeups      plant id => its makeup, for this page's plants
 * @var bool                                             $makeupColumn true when a plant of this page has shares to show (PlantSearch::plantsListed())
 * @var array<int, \SarrSelectReg\Plants\PlantTraits>    $traits       plant id => its traits, for this page's plants
 * @var array<int, list<string>>                         $foundBy      plant id => the other names it was found by, when its own name does not match (D227)
 * @var \SarrSelectReg\Core\Pagination                   $pagination
 * @var \SarrSelectReg\Plants\PlantListFilter            $filter       what the list is narrowed by
 * @var list<\SarrSelectReg\Plants\Species>              $speciesList  the species filter's choices
 * @var list<\SarrSelectReg\Plants\Variety>              $varietyList  the variety filter's choices, each under its species (D194)
 * @var list<\SarrSelectReg\Plants\PlantTrait>           $traitList    the trait filter's choices
 * @var \SarrSelectReg\Plants\Species|null               $ancestry     the one species the search text names (PlantSearch::speciesNamedIn()), or null
 * @var array<string, list<\SarrSelectReg\Plants\ClassificationName>> $namedInSearch what the search text is another name of => those names (D228)
 * @var \SarrSelectReg\Cultivars\Cultivar|null           $cultivar     the cultivar the search text names, or null
 * @var string|null                                      $missingCode  a record ID that was searched for but does not exist
 * @var bool                                             $canAdd       true when someone is signed in
 */
use SarrSelectReg\Core\Text;
use SarrSelectReg\Crosses\RecordMatch;
use SarrSelectReg\Plants\ClassificationNames;
use SarrSelectReg\Plants\Generation;
use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Plants\TraitMatch;

// What the list is narrowed by, kept in the column headings' links, and in words for the line above the list.
$filters = $filter->withoutSort();
$narrowedBy = implode('; ', $filter->describe());
$sort = $filter->sort;
$selected = static fn (bool $isSelected): string => $isSelected ? ' selected' : '';
// Each variety's species by id, for the variety's words without JavaScript: "Venosa (Purpurea)".
$speciesNames = [];
foreach ($speciesList as $option) {
    $speciesNames[$option->id] = $option->name;
}
// "Find by ancestry" keeps the other filters and the order; the species takes the place of the search text.
$ancestryQuery = $ancestry === null
    ? []
    : ['species' => (string) $ancestry->id] + array_diff_key($filter->toQuery(), ['q' => true]);
$droppedVariety = $filter->droppedVarietyNote($speciesList);

?>
<div class="card__header">
    <h1>Plants</h1>
    <?php if ($canAdd): ?>
        <a class="btn" href="<?= $this->e($this->url('/plants/new')) ?>">Add a plant</a>
    <?php endif; ?>
</div>
<p class="muted">
    An Individual Plant Record is one unique plant with a permanent SARR- ID. A plant is picked out of a
    Growout (from that Growout's page), or added here directly when it has no recorded Growout.
</p>

<form method="get" action="<?= $this->e($this->url('/plants')) ?>" class="plant-filters" role="search">
    <?php // Both lines use the same columns (site.css, .plant-filters__line), so the boxes line up. ?>
    <div class="plant-filters__line">
        <label class="visually-hidden" for="plants-search">Search plants</label>
        <?php // data-suggest: search-suggest.js offers matching plants as the visitor types (D171). ?>
        <input type="search" name="q" id="plants-search" value="<?= $this->e($filter->query) ?>" maxlength="150"
               placeholder="ID (SARR-4 or 4), name or parent" autocomplete="off" data-suggest="plants">
        <label class="visually-hidden" for="plants-stage">Stage</label>
        <select name="stage" id="plants-stage">
            <option value="">Any stage</option>
            <?php foreach (Stage::cases() as $option): ?>
                <option value="<?= $this->e($option->value) ?>"<?= $selected($option === $filter->stage) ?>><?= $this->e($option->label()) ?></option>
            <?php endforeach; ?>
        </select>
        <label class="visually-hidden" for="plants-class">Hybrid class</label>
        <select name="class" id="plants-class">
            <option value="">Any class</option>
            <?php foreach (HybridClass::cases() as $option): ?>
                <option value="<?= $this->e($option->value) ?>"<?= $selected($option === $filter->class) ?>><?= $this->e($option->label()) ?></option>
            <?php endforeach; ?>
        </select>
        <?php // A new search keeps the order the list is sorted in. ?>
        <?php foreach ($filter->sortQuery() as $name => $value): ?>
            <input type="hidden" name="<?= $this->e($name) ?>" value="<?= $this->e($value) ?>">
        <?php endforeach; ?>
        <?php // On a phone this button is hidden and the one after "More filters" is shown (D198). ?>
        <button type="submit" class="btn plant-filters__submit">Search</button>
    </div>
    <?php
    // The second line. Open everywhere; on a phone plant-filters.js folds it when it is not in
    // use (data-fold-on-phone), and its "More filters" opens it. On a wider screen the summary
    // is hidden and the line always shows (site.css).
    ?>
    <details class="plant-filters__more" open<?= $filter->usesSecondLine() ? '' : ' data-fold-on-phone' ?>>
        <summary>More filters</summary>
        <div class="plant-filters__line">
            <?php
            // The species and its variety share the species' column (site.css, .plant-filters__species).
            // The variety dropdown offers only the varieties of the species chosen and is hidden while
            // that species has none, or none is chosen (dependent-select.js, data-hide-when-empty, D194);
            // it then names each variety alone, "Venosa" (data-short-label, D198). Without JavaScript
            // every variety is listed with its species' name, "Venosa (Purpurea)", and a variety of
            // another species is ignored (PlantListFilter::fromQuery()).
            ?>
            <div class="plant-filters__species">
                <label class="visually-hidden" for="plants-species">Has this species in its makeup</label>
                <select name="species" id="plants-species">
                    <option value="">Any species</option>
                    <?php foreach ($speciesList as $option): ?>
                        <option value="<?= $this->e((string) $option->id) ?>"<?= $selected($option->id === $filter->species?->id) ?>>
                            With <?= $this->e($option->name) ?><?= $option->isActive ? '' : ' (retired)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="plant-filters__variety" data-hide-when-empty>
                    <label class="visually-hidden" for="plants-variety">Variety of that species</label>
                    <select name="variety" id="plants-variety" data-depends-on="plants-species">
                        <option value="">Any variety</option>
                        <?php foreach ($varietyList as $option): ?>
                            <?php $retired = $option->isActive ? '' : ' (retired)'; ?>
                            <option value="<?= $this->e((string) $option->id) ?>" data-parent="<?= $this->e((string) $option->speciesId) ?>" data-short-label="<?= $this->e($option->name . $retired) ?>"<?= $selected($option->id === $filter->variety?->id) ?>>
                                <?= $this->e($option->name) ?><?= isset($speciesNames[$option->speciesId]) ? ' (' . $this->e($speciesNames[$option->speciesId]) . ')' : '' ?><?= $this->e($retired) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </span>
                <?php // The second species of a hybrid (D228), only while the list is narrowed to one. ?>
                <?php if ($filter->crossedWith !== null): ?>
                    <label class="visually-hidden" for="plants-with">Crossed with, and no other species</label>
                    <select name="with" id="plants-with" class="plant-filters__with">
                        <option value="">Any other species</option>
                        <?php if ($filter->crossedWith->variety !== null): ?>
                            <option value="<?= $filter->crossedWith->id() ?>" selected>× <?= $this->e($filter->crossedWith->name()) ?></option>
                        <?php endif; ?>
                        <?php foreach ($speciesList as $option): ?>
                            <option value="<?= $option->id ?>"<?= $selected($option->id === $filter->crossedWith->id()) ?>>× <?= $this->e($option->name) ?><?= $option->isActive ? '' : ' (retired)' ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>
            <?php // The trait and how it is held: "Lidless" + "shows" lists the plants that show it. ?>
            <label class="visually-hidden" for="plants-trait">Trait</label>
            <select name="trait" id="plants-trait">
                <option value="">Any trait</option>
                <?php foreach ($traitList as $option): ?>
                    <option value="<?= $this->e((string) $option->id) ?>"<?= $selected($option->id === $filter->trait?->id) ?>>
                        <?= $this->e($option->name) ?><?= $option->isActive ? '' : ' (retired)' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <label class="visually-hidden" for="plants-trait-is">Shows, carries or lacks the trait</label>
            <select name="trait_is" id="plants-trait-is">
                <?php foreach (TraitMatch::cases() as $option): ?>
                    <option value="<?= $this->e($option->value) ?>"<?= $selected($option === $filter->traitMatch) ?>><?= $this->e($option->label()) ?></option>
                <?php endforeach; ?>
            </select>
            <?php // A plant from a Growout is of its cross's generation (D230). ?>
            <label class="visually-hidden" for="plants-generation">Generation</label>
            <select name="generation" id="plants-generation" class="plant-filters__generation">
                <option value="">Any generation</option>
                <?php foreach (Generation::cases() as $option): ?>
                    <option value="<?= $this->e($option->value) ?>"<?= $selected($option === $filter->generation) ?>><?= $this->e($option->label()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </details>
    <?php
    // The Search button for a phone, under "More filters", so a member who chose a species and
    // variety in the fold needs not scroll back up (D198). Hidden on a wider screen (site.css).
    // Pressing Enter in the search box still uses the first button.
    ?>
    <button type="submit" class="btn plant-filters__submit--phone">Search</button>
</form>
<script src="<?= $this->e($this->asset('js/plant-filters.js')) ?>" defer></script>
<?php if ($cultivar !== null): ?>
    <p class="muted small">
        <?= $this->e($cultivar->quotedName()) ?> is a cultivar on record:
        <a href="<?= $this->e($this->url($cultivar->path())) ?>"><?= $this->e($cultivar->code()) ?></a>.
    </p>
<?php endif; ?>
<?php if ($namedInSearch !== []): ?>
    <?php foreach ($namedInSearch as $meaning => $names): ?>
        <p class="muted small">
            <?= $this->e(ClassificationNames::inWords($names)) ?> is another name for <?= $this->e($meaning) ?>. For those plants by their makeup:
            <a href="<?= $this->e($this->url('/plants', $names[0]->toQuery() + array_diff_key($filter->toQuery(), ['q' => true]))) ?>">Find by ancestry<span class="visually-hidden">, <?= $this->e($meaning) ?></span></a>.
        </p>
    <?php endforeach; ?>
<?php elseif ($ancestry !== null): ?>
    <p class="muted small">
        The search box looks in names and parents. For every plant with <?= $this->e($ancestry->name) ?> in its makeup:
        <a href="<?= $this->e($this->url('/plants', $ancestryQuery)) ?>">Find by ancestry</a>.
    </p>
<?php elseif ($filter->species === null): ?>
    <p class="muted small">
        The search box looks in names and parents. For plants by the species in their makeup:
        <a href="<?= $this->e($this->url('/classification')) ?>">Find by ancestry</a>.
    </p>
<?php endif; ?>
<?php if ($droppedVariety !== null): ?>
    <p class="flash flash--warning" role="note"><?= $this->e($droppedVariety) ?></p>
<?php endif; ?>

<section class="card">
    <?php if ($missingCode !== null): ?>
        <p>There is no record <?= $this->e($missingCode) ?>.</p>
    <?php elseif ($plants === [] && $filters !== []): ?>
        <p>No plants match: <?= $this->e($narrowedBy) ?>. <a href="<?= $this->e($this->url('/plants', $filter->sortQuery())) ?>">Show all</a></p>
    <?php elseif ($plants === []): ?>
        <p class="muted">No plants are recorded yet.</p>
    <?php endif; ?>
    <?php // After an ID that does not exist, the plants whose ID contains its number are still listed (D171). ?>
    <?php if ($plants !== []): ?>
        <?php if ($filters !== []): ?>
            <?php // "Show all" clears the filters and keeps the order. ?>
            <p class="muted"><?= $this->e(Text::number($pagination->total)) ?> <?= $pagination->total === 1 ? 'plant matches' : 'plants match' ?>: <?= $this->e($narrowedBy) ?>.
                <a href="<?= $this->e($this->url('/plants', $filter->sortQuery())) ?>">Show all</a></p>
        <?php endif; ?>
        <?= $this->partial('partials/sort-line', [
            'sort' => $sort, 'path' => '/plants', 'query' => $filters, 'defaultWords' => 'Newest first',
        ]) ?>
        <?php // Shown on a phone only, where the column headings are hidden (site.css). ?>
        <?= $this->partial('partials/sort-select', [
            'sort' => $sort, 'path' => '/plants', 'query' => $filters, 'id' => 'plants-sort',
        ]) ?>
        <?php
        // .plant-list: at phone width each plant is a block (photo beside ID, name, makeup,
        // parents and stage) instead of a row of columns, so the list never scrolls sideways.
        // It stays a table in the markup: the column headings are hidden from view there but read out.
        ?>
        <div class="table-scroll">
            <table class="table table--sort-select plant-list">
                <thead>
                    <tr>
                        <?php
                        // Each sortable heading is a link that sorts by its column (D175). Photo and
                        // Makeup have no order to sort by. "Added by" has no column (D180).
                        $heading = fn (string $column, array $more = []): string => $this->partial(
                            'partials/sort-heading',
                            ['sort' => $sort, 'column' => $column, 'path' => '/plants', 'query' => $filters] + $more
                        );
                        ?>
                        <th scope="col" class="table__thumb"><span class="visually-hidden">Photo</span></th>
                        <?= $heading('id') ?>
                        <?= $heading('name') ?>
                        <?php if ($makeupColumn): ?>
                            <th scope="col">Makeup</th>
                        <?php endif; ?>
                        <?php // The one long heading may wrap, so it does not set the column's width (site.css, D187). ?>
                        <?= $heading('parents', ['label' => 'Pod parent × pollen parent', 'class' => 'table__wrap-heading']) ?>
                        <?= $heading('from', ['class' => 'table__lesser']) ?>
                        <?= $heading('stage') ?>
                        <?= $heading('added', ['class' => 'table__lesser']) ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($plants as $plant): ?>
                    <?php
                    $makeup = $makeups[$plant->id] ?? null;
                    $pills = isset($traits[$plant->id]) ? $traits[$plant->id]->pills() : [];
                    ?>
                    <tr>
                        <td class="table__thumb"><?= $this->partial('partials/list-thumb', ['photo' => $thumbs[$plant->id] ?? null]) ?></td>
                        <td class="nowrap"><a href="<?= $this->e($this->url($plant->path())) ?>"><?= $this->e($plant->code()) ?></a></td>
                        <?php
                        // A cell with nothing to say holds a dash, so the columns line up on a wide
                        // screen. In a phone's block the dash would be a line of its own saying
                        // nothing: .plant-list__empty (the whole cell) and .plant-list__none (the
                        // dash before the pills) are hidden there (site.css, phone block).
                        $nameEmpty = $plant->name === null && $makeup?->class === null && $pills === [] && !isset($foundBy[$plant->id]);
                        $short = $makeup?->shortLine() ?? '';
                        ?>
                        <td class="plant-list__name<?= $nameEmpty ? ' plant-list__empty' : '' ?>">
                            <?= $plant->name !== null ? $this->e($plant->name) : '<span class="muted plant-list__none">—</span>' ?>
                            <?php if (isset($foundBy[$plant->id])): ?>
                                <span class="muted small"><?= $this->e(RecordMatch::foundByWords($foundBy[$plant->id])) ?></span>
                            <?php endif; ?>
                            <?php if ($makeup?->class !== null || $pills !== []): ?>
                                <?php // The same pills as the header of the plant's page. ?>
                                <span class="plant-list__pills">
                                    <?php if ($makeup?->class !== null): ?>
                                        <span class="class-pill"><?= $this->e($makeup->class->label()) ?></span>
                                    <?php endif; ?>
                                    <?= $this->partial('plants/trait-pills', ['pills' => $pills]) ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <?php if ($makeupColumn): ?>
                            <td<?= $short === '' ? ' class="plant-list__empty"' : '' ?>>
                                <?php if ($short !== ''): ?>
                                    <?php // The full line as a tooltip, for the shortened species names. ?>
                                    <span title="<?= $this->e($makeup->line()) ?>"><?= $this->e($short) ?></span>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                        <td>
                            <?php if ($plant->hasParents()): ?>
                                <?= $this->partial('partials/list-parents', [
                                    'pod' => $plant->podParent(), 'pollen' => $plant->pollenParent(), 'photos' => $parentThumbs[$plant->id] ?? null,
                                ]) ?>
                            <?php else: ?>
                                <span class="muted">Not from a recorded cross</span>
                            <?php endif; ?>
                        </td>
                        <td class="table__lesser nowrap">
                            <?php if ($plant->isFromGrowout()): ?>
                                <a href="<?= $this->e($this->url('/growouts/' . $plant->growoutCode())) ?>"><?= $this->e($plant->growoutCode()) ?></a>
                            <?php else: ?>
                                <span class="muted">Direct entry</span>
                            <?php endif; ?>
                        </td>
                        <?php // .plant-list__stage: the pill may wrap here, "Individual Plant Record" onto two lines (site.css). ?>
                        <td class="plant-list__stage"><?= $this->partial('partials/stage-pill', ['plant' => $plant]) ?></td>
                        <?php // The month is enough in a list; the plant's page has the day. ?>
                        <td class="table__lesser nowrap"><?= $this->e($this->localMonth($plant->createdAt)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/pagination', [
            'pagination' => $pagination, 'path' => '/plants', 'query' => $filter->toQuery(),
        ]) ?>
    <?php endif; ?>
</section>
