<?php
/**
 * The plant list: Individual Plant Records, newest first, a page at a time,
 * with a search box and filters for stage, hybrid class, species and trait
 * (D159, answer i). The filters work together and stay in the address, so a
 * filtered list can be linked to and paged.
 *
 * Clicking a column heading sorts the whole list by it, and clicking it again
 * reverses it; the columns clicked before break ties (D175). The order is the
 * address's sort= value, kept by the filter form and the page links. At phone
 * width, where each plant is a block, the sortable headings show as one line
 * of links above the list.
 *
 * Under each name stand the plant's class pill and trait pills, as in the
 * header of its page; the Makeup column gives its shares in short. At phone
 * width the three lesser columns (From, Added by, Added: .table__lesser) are
 * hidden, so the rest fits with less sideways scrolling; the parents stay
 * (D160, item 1).
 *
 * The search box, stage and class stand on one line; the species and trait
 * filters stand on a second line under them, always in view (D175, changing
 * D160 item 3, which folded them under "More filters").
 *
 * @var \SarrSelectReg\Core\View                         $this
 * @var list<\SarrSelectReg\Plants\Plant>                $plants       this page's plants
 * @var array<int, \SarrSelectReg\Photos\Photo>          $thumbs       plant id => its main photo, for the plants that have one
 * @var array<int, array{pod: ?\SarrSelectReg\Photos\Photo, pollen: ?\SarrSelectReg\Photos\Photo}> $parentThumbs
 *      plant id => its parents' thumbnails (PhotoReader::mainOfParents(), D176)
 * @var array<int, \SarrSelectReg\Plants\PlantMakeup>    $makeups      plant id => its makeup, for this page's plants
 * @var array<int, \SarrSelectReg\Plants\PlantTraits>    $traits       plant id => its traits, for this page's plants
 * @var \SarrSelectReg\Core\Pagination                   $pagination
 * @var \SarrSelectReg\Plants\PlantListFilter            $filter       what the list is narrowed by
 * @var list<\SarrSelectReg\Plants\Species>              $speciesList  the species filter's choices
 * @var list<\SarrSelectReg\Plants\PlantTrait>           $traitList    the trait filter's choices
 * @var string|null                                      $missingCode  a record ID that was searched for but does not exist
 * @var bool                                             $canAdd       true when someone is signed in
 */
use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Plants\TraitMatch;

// What the list is narrowed by, kept in the column headings' links, and in words for the line above the list.
$filters = $filter->withoutSort();
$narrowedBy = implode('; ', $filter->describe());
$sort = $filter->sort;
$selected = static fn (bool $isSelected): string => $isSelected ? ' selected' : '';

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
    <div class="inline-form plant-filters__row">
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
    </div>
    <div class="inline-form plant-filters__row">
        <label class="visually-hidden" for="plants-species">Has this species in its makeup</label>
        <select name="species" id="plants-species">
            <option value="">Any species</option>
            <?php foreach ($speciesList as $option): ?>
                <option value="<?= $this->e((string) $option->id) ?>"<?= $selected($option->id === $filter->species?->id) ?>>
                    With <?= $this->e($option->name) ?><?= $option->isActive ? '' : ' (retired)' ?>
                </option>
            <?php endforeach; ?>
        </select>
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
        <?php // A new search keeps the order the list is sorted in. ?>
        <?php foreach ($filter->sortQuery() as $name => $value): ?>
            <input type="hidden" name="<?= $this->e($name) ?>" value="<?= $this->e($value) ?>">
        <?php endforeach; ?>
        <button type="submit" class="btn">Search</button>
        <?php if ($filters !== []): ?>
            <a href="<?= $this->e($this->url('/plants', $filter->sortQuery())) ?>">Show all</a>
        <?php endif; ?>
    </div>
</form>

<section class="card">
    <?php if ($missingCode !== null): ?>
        <p>There is no record <?= $this->e($missingCode) ?>.</p>
    <?php elseif ($plants === [] && $filters !== []): ?>
        <p>No plants match: <?= $this->e($narrowedBy) ?>.</p>
    <?php elseif ($plants === []): ?>
        <p class="muted">No plants are recorded yet.</p>
    <?php endif; ?>
    <?php // After an ID that does not exist, the plants whose ID contains its number are still listed (D171). ?>
    <?php if ($plants !== []): ?>
        <?php if ($filters !== []): ?>
            <p class="muted"><?= $this->e((string) $pagination->total) ?> <?= $pagination->total === 1 ? 'plant matches' : 'plants match' ?>: <?= $this->e($narrowedBy) ?>.</p>
        <?php endif; ?>
        <p class="muted plant-list__sorting">
            <?php if ($sort->isDefault()): ?>
                Newest first. Click a column heading to sort by it, and again to reverse it.
            <?php else: ?>
                Sorted by <?= $this->e(implode(', then ', $sort->describe())) ?>.
                <a href="<?= $this->e($this->url('/plants', $filters)) ?>">Newest first</a>
            <?php endif; ?>
        </p>
        <?php
        // .plant-list: at phone width each plant is a block (photo beside ID, name, makeup,
        // parents and stage) instead of a row of columns, so the list never scrolls sideways.
        // It stays a table in the markup: the column headings are hidden from view but read out.
        ?>
        <div class="table-scroll">
            <table class="table plant-list">
                <thead>
                    <tr>
                        <?php
                        // Each sortable heading is a link that sorts by its column (D175). Photo and
                        // Makeup have no order to sort by.
                        $heading = fn (string $column, array $more = []): string => $this->partial(
                            'partials/sort-heading',
                            ['sort' => $sort, 'column' => $column, 'path' => '/plants', 'query' => $filters] + $more
                        );
                        ?>
                        <th class="table__thumb"><span class="visually-hidden">Photo</span></th>
                        <?= $heading('id') ?>
                        <?= $heading('name') ?>
                        <th>Makeup</th>
                        <?= $heading('parents', ['label' => 'Pod parent × pollen parent']) ?>
                        <?= $heading('from', ['class' => 'table__lesser']) ?>
                        <?= $heading('stage') ?>
                        <?= $heading('added_by', ['class' => 'table__lesser']) ?>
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
                        $nameEmpty = $plant->name === null && $makeup?->class === null && $pills === [];
                        $short = $makeup?->shortLine() ?? '';
                        ?>
                        <td<?= $nameEmpty ? ' class="plant-list__empty"' : '' ?>>
                            <?= $plant->name !== null ? $this->e($plant->name) : '<span class="muted plant-list__none">—</span>' ?>
                            <?php if ($makeup?->class !== null || $pills !== []): ?>
                                <?php // The same pills as the header of the plant's page. ?>
                                <span class="plant-list__pills">
                                    <?php if ($makeup?->class !== null): ?>
                                        <span class="class-pill"><?= $this->e($makeup->class->label()) ?></span>
                                    <?php endif; ?>
                                    <?php foreach ($pills as $pill): ?>
                                        <span class="trait-pill"><?= $this->e($pill) ?></span>
                                    <?php endforeach; ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td<?= $short === '' ? ' class="plant-list__empty"' : '' ?>>
                            <?php if ($short !== ''): ?>
                                <?php // The full line as a tooltip, for the shortened species names. ?>
                                <span title="<?= $this->e($makeup->line()) ?>"><?= $this->e($short) ?></span>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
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
                        <td><?= $this->partial('partials/stage-pill', ['plant' => $plant]) ?></td>
                        <td class="table__lesser"><?= $this->partial('partials/grower-name', ['id' => $plant->createdBy, 'name' => $plant->createdByName]) ?></td>
                        <td class="table__lesser nowrap"><?= $this->e($this->localDate($plant->createdAt)) ?></td>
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
