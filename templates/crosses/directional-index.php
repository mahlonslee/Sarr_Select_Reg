<?php
/**
 * The crosses overview: Directional Crosses, newest first, a page at a time,
 * with a search box.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var list<array{cross: \SarrSelectReg\Crosses\DirectionalCross, seed_crosses: int, growouts: int}> $rows  this page's crosses
 * @var \SarrSelectReg\Core\Pagination|null $pagination  null when a record ID was searched for
 * @var string      $query        the search text ('' when not searching)
 * @var string|null $missingCode  a record ID that was searched for but does not exist
 * @var bool        $canAdd       true when someone is signed in
 */
?>
<div class="card__header">
    <h1>Directional Crosses</h1>
    <?php if ($canAdd): ?>
        <a class="btn" href="<?= $this->e($this->url('/crosses/new')) ?>">Record a cross</a>
    <?php endif; ?>
</div>
<p class="muted">
    A Directional Cross is one pod parent crossed with one pollen parent, in that direction, by anyone.
    A × B and B × A are separate crosses, linked as reciprocals. Each has Seed Crosses (one person's
    cross in one year), and each Seed Cross has Growouts (one grower's sowing).
</p>

<form method="get" action="<?= $this->e($this->url('/crosses')) ?>" class="inline-form" role="search">
    <label class="visually-hidden" for="crosses-search">Search crosses</label>
    <input type="search" name="q" id="crosses-search" value="<?= $this->e($query) ?>" maxlength="150"
           placeholder="ID (DC-4, SC-4, GO-4, SARR-4) or parent name">
    <button type="submit" class="btn">Search</button>
    <?php if ($query !== ''): ?>
        <a href="<?= $this->e($this->url('/crosses')) ?>">Show all</a>
    <?php endif; ?>
</form>

<section class="card">
    <?php if ($missingCode !== null): ?>
        <p>There is no record <?= $this->e($missingCode) ?>.</p>
    <?php elseif ($rows === [] && $query !== ''): ?>
        <p>No crosses have a parent matching “<?= $this->e($query) ?>”.</p>
    <?php elseif ($rows === []): ?>
        <p class="muted">No crosses are recorded yet.</p>
    <?php else: ?>
        <?php if ($query !== ''): ?>
            <p class="muted"><?= $this->e((string) $pagination->total) ?> <?= $pagination->total === 1 ? 'cross matches' : 'crosses match' ?> “<?= $this->e($query) ?>”.</p>
        <?php endif; ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr>
                        <th class="table__thumb"><span class="visually-hidden">Photo</span></th>
                        <th>ID</th>
                        <th>Pod parent × pollen parent</th>
                        <th>Reciprocal</th>
                        <th>Seed Crosses</th>
                        <th>Growouts</th>
                        <th>Added by</th>
                        <th>Added</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as ['cross' => $cross, 'seed_crosses' => $seedCrossCount, 'growouts' => $growoutCount]): ?>
                    <tr>
                        <td class="table__thumb"><?= $this->partial('partials/list-thumb', ['photo' => $thumbs[$cross->id] ?? null]) ?></td>
                        <td class="nowrap"><a href="<?= $this->e($this->url($cross->path())) ?>"><?= $this->e($cross->code()) ?></a></td>
                        <td><?= $this->e($cross->title()) ?></td>
                        <td class="nowrap">
                            <?php if ($cross->reciprocalCode() !== null): ?>
                                <a href="<?= $this->e($this->url('/crosses/' . $cross->reciprocalCode())) ?>"><?= $this->e($cross->reciprocalCode()) ?></a>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $this->e((string) $seedCrossCount) ?></td>
                        <td><?= $this->e((string) $growoutCount) ?></td>
                        <td class="nowrap"><?= $this->partial('partials/grower-name', ['id' => $cross->createdBy, 'name' => $cross->createdByName]) ?></td>
                        <td class="nowrap"><?= $this->e($this->localDate($cross->createdAt)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/pagination', [
            'pagination' => $pagination, 'path' => '/crosses', 'query' => $query === '' ? [] : ['q' => $query],
        ]) ?>
    <?php endif; ?>
</section>
