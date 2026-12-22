<?php
/**
 * The Cultivars list: every cultivar name on record, by name, a page at a
 * time, with a search box. Open to everyone (D249).
 *
 * A name is here because a plant on this site reached Cultivar, or because an
 * Admin added it; the second kind may have no plant.
 *
 * @var \SarrSelectReg\Core\View       $this
 * @var list<array{cultivar: \SarrSelectReg\Cultivars\Cultivar, plant: ?\SarrSelectReg\Plants\Plant, labelled: int}> $rows
 * @var \SarrSelectReg\Core\Pagination $pagination
 * @var string                         $query  the search text ('' when not searching)
 * @var bool                           $canAdd true for an Admin
 */

use SarrSelectReg\Core\Text;
use SarrSelectReg\Crosses\CrossSearch;

$dash = '<span class="muted">—</span>';
?>
<div class="card__header">
    <h1>Cultivars</h1>
    <?php if ($canAdd): ?>
        <a class="btn" href="<?= $this->e($this->url('/cultivars/new')) ?>">Add a cultivar</a>
    <?php endif; ?>
</div>
<p class="muted">
    One record for each cultivar name, with a permanent CV- ID. A plant that reaches Cultivar gets one by itself.
    A name can also be here before anyone on this site has the plant.
</p>

<form method="get" action="<?= $this->e($this->url('/cultivars')) ?>" class="inline-form" role="search">
    <label class="visually-hidden" for="cultivars-search">Search cultivars by name or ID</label>
    <?php // data-suggest: search-suggest.js offers matching cultivars as the visitor types (D171). ?>
    <input type="search" name="q" id="cultivars-search" value="<?= $this->e($query) ?>" maxlength="<?= CrossSearch::QUERY_MAX ?>"
           placeholder="Name or ID (CV-4)" autocomplete="off" data-suggest="cultivars">
    <button type="submit" class="btn">Search</button>
    <?php if ($query !== ''): ?>
        <a href="<?= $this->e($this->url('/cultivars')) ?>">Show all</a>
    <?php endif; ?>
</form>

<section class="card">
    <?php if ($rows === [] && $query !== ''): ?>
        <p>
            No cultivar matches “<?= $this->e($query) ?>”. A plant below Cultivar can have the name too:
            <a href="<?= $this->e($this->url('/plants', ['q' => $query])) ?>">search the plants for it</a>.
        </p>
    <?php elseif ($rows === []): ?>
        <p class="muted">No cultivars are recorded yet.</p>
    <?php else: ?>
        <?php if ($query !== ''): ?>
            <p class="muted"><?= $this->e(Text::number($pagination->total)) ?> <?= $pagination->total === 1 ? 'cultivar matches' : 'cultivars match' ?> “<?= $this->e($query) ?>”.</p>
        <?php endif; ?>
        <div class="table-scroll">
            <table class="table list-blocks">
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">ID</th>
                        <th scope="col">Registered</th>
                        <th scope="col">The plant</th>
                        <th scope="col">Labelled as this</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as ['cultivar' => $cultivar, 'plant' => $plant, 'labelled' => $labelled]): ?>
                    <?php $labels = $this->partial('cultivars/registration-labels', ['cultivar' => $cultivar, 'plant' => $plant]); ?>
                    <tr>
                        <td class="list-blocks__title">
                            <a href="<?= $this->e($this->url($cultivar->path())) ?>"><?= $this->e($cultivar->quotedName()) ?></a>
                            <?php if ($cultivar->icpsNameDiffers()): ?>
                                <span class="muted small">(ICPS: <?= $this->e((string) $cultivar->icpsName) ?>)</span>
                            <?php endif; ?>
                        </td>
                        <td class="nowrap" data-label="ID"><?= $this->e($cultivar->code()) ?></td>
                        <?php // In a phone's block a line with nothing to say is left out (.list-blocks__empty). ?>
                        <td<?= trim($labels) === '' ? ' class="list-blocks__empty"' : '' ?> data-label="Registered"><?= trim($labels) === '' ? $dash : $labels ?></td>
                        <td data-label="The plant">
                            <?php if ($plant !== null): ?>
                                <a class="nowrap" href="<?= $this->e($this->url($plant->path())) ?>"><?= $this->e($plant->code()) ?></a>
                            <?php else: ?>
                                <span class="muted">None confirmed yet</span>
                            <?php endif; ?>
                        </td>
                        <td<?= $labelled === 0 ? ' class="list-blocks__empty"' : '' ?> data-label="Labelled as this"><?= $labelled === 0 ? $dash : $this->e(Text::number($labelled)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/pagination', [
            'pagination' => $pagination, 'path' => '/cultivars', 'query' => $query === '' ? [] : ['q' => $query],
        ]) ?>
    <?php endif; ?>
</section>
