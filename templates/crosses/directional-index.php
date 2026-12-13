<?php
/**
 * The crosses overview: Directional Crosses, newest first, a page at a time,
 * with a search box. Clicking a column heading sorts the whole list by it (D178).
 *
 * @var \SarrSelectReg\Core\View $this
 * @var list<array{cross: \SarrSelectReg\Crosses\DirectionalCross, seed_crosses: int, growouts: int}> $rows  this page's crosses
 * @var array<int, \SarrSelectReg\Photos\Photo> $thumbs  cross id => the photo for its first column
 * @var array<int, array{pod: ?\SarrSelectReg\Photos\Photo, pollen: ?\SarrSelectReg\Photos\Photo}> $parentThumbs
 *      cross id => its parents' thumbnails (PhotoReader::mainOfParents())
 * @var \SarrSelectReg\Core\Pagination $pagination
 * @var array{seed_crosses: list<\SarrSelectReg\Crosses\RecordMatch>, growouts: list<\SarrSelectReg\Crosses\RecordMatch>, more_seed_crosses: bool, more_growouts: bool} $idMatches
 *      the Seed Crosses and Growouts whose ID contains the digits searched for (CrossSearch::idMatchesOf())
 * @var bool        $plantsToo    true when the search could also name plants by ID, so /plants is offered
 * @var string      $query        the search text ('' when not searching)
 * @var \SarrSelectReg\Core\SortOrder $sort the order the list is in (CrossListOrder)
 * @var string|null $missingCode  a record ID that was searched for but does not exist
 * @var bool        $canAdd       true when someone is signed in
 */

// The search and the order each stay in the address when the other changes.
$searchQuery = $query === '' ? [] : ['q' => $query];
$sortText = $sort->toText();
$sortQuery = $sortText === '' ? [] : ['sort' => $sortText];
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
    <?php // data-suggest: search-suggest.js offers matching crosses as the visitor types (D171). ?>
    <input type="search" name="q" id="crosses-search" value="<?= $this->e($query) ?>" maxlength="150"
           placeholder="ID (DC-4, SC-4, GO-4, SARR-4) or parent name" autocomplete="off" data-suggest="crosses">
    <?php // A new search keeps the order the list is sorted in. ?>
    <?php foreach ($sortQuery as $name => $value): ?>
        <input type="hidden" name="<?= $this->e($name) ?>" value="<?= $this->e($value) ?>">
    <?php endforeach; ?>
    <button type="submit" class="btn">Search</button>
    <?php if ($query !== ''): ?>
        <a href="<?= $this->e($this->url('/crosses', $sortQuery)) ?>">Show all</a>
    <?php endif; ?>
</form>

<?php if ($idMatches['seed_crosses'] !== [] || $idMatches['growouts'] !== [] || $plantsToo): ?>
    <?php // An ID search also names Seed Crosses, Growouts and plants: linked here, the crosses are listed below (D171). ?>
    <section class="card id-matches" aria-labelledby="id-matches-heading">
        <h2 id="id-matches-heading">Other records with “<?= $this->e($query) ?>” in their ID</h2>
        <?php foreach (['Seed Crosses' => 'seed_crosses', 'Growouts' => 'growouts'] as $heading => $key): ?>
            <?php if ($idMatches[$key] !== []): ?>
                <h3><?= $this->e($heading) ?></h3>
                <ul class="id-matches__list">
                    <?php foreach ($idMatches[$key] as $match): ?>
                        <li><a href="<?= $this->e($this->url($match->path)) ?>"><?= $this->e($match->code) ?></a> <?= $this->e($match->label) ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($idMatches['more_' . $key]): ?>
                    <p class="muted">Only the first <?= $this->e((string) count($idMatches[$key])) ?> are shown. Type more of the ID to narrow them.</p>
                <?php endif; ?>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if ($plantsToo): ?>
            <p><a href="<?= $this->e($this->url('/plants', ['q' => $query])) ?>">Plants with “<?= $this->e($query) ?>” in their ID or name</a></p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="card">
    <?php if ($missingCode !== null): ?>
        <p>There is no record <?= $this->e($missingCode) ?>.</p>
    <?php elseif ($rows === [] && $query !== ''): ?>
        <p>No crosses have an ID or parent matching “<?= $this->e($query) ?>”.</p>
    <?php elseif ($rows === []): ?>
        <p class="muted">No crosses are recorded yet.</p>
    <?php endif; ?>
    <?php // After an ID that does not exist, the crosses whose ID contains its number are still listed (D171). ?>
    <?php if ($rows !== []): ?>
        <?php if ($query !== ''): ?>
            <p class="muted"><?= $this->e((string) $pagination->total) ?> <?= $pagination->total === 1 ? 'cross matches' : 'crosses match' ?> “<?= $this->e($query) ?>”.</p>
        <?php endif; ?>
        <?= $this->partial('partials/sort-line', [
            'sort' => $sort, 'path' => '/crosses', 'query' => $searchQuery, 'defaultWords' => 'Newest first',
        ]) ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr>
                        <?php
                        // Each sortable heading is a link that sorts by its column (D178). The photo has
                        // no order, and Reciprocal is a link to another cross.
                        $heading = fn (string $column, array $more = []): string => $this->partial(
                            'partials/sort-heading',
                            ['sort' => $sort, 'column' => $column, 'path' => '/crosses', 'query' => $searchQuery] + $more
                        );
                        ?>
                        <th class="table__thumb"><span class="visually-hidden">Photo</span></th>
                        <?= $heading('id') ?>
                        <?= $heading('parents', ['label' => 'Pod parent × pollen parent']) ?>
                        <th>Reciprocal</th>
                        <?= $heading('seed_crosses') ?>
                        <?= $heading('growouts') ?>
                        <?= $heading('added_by') ?>
                        <?= $heading('added') ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as ['cross' => $cross, 'seed_crosses' => $seedCrossCount, 'growouts' => $growoutCount]): ?>
                    <tr>
                        <td class="table__thumb"><?= $this->partial('partials/list-thumb', ['photo' => $thumbs[$cross->id] ?? null]) ?></td>
                        <td class="nowrap"><a href="<?= $this->e($this->url($cross->path())) ?>"><?= $this->e($cross->code()) ?></a></td>
                        <td><?= $this->partial('partials/list-parents', [
                            'pod' => $cross->podParent, 'pollen' => $cross->pollenLabel(), 'photos' => $parentThumbs[$cross->id] ?? null,
                        ]) ?></td>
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
            'pagination' => $pagination, 'path' => '/crosses', 'query' => $searchQuery + $sortQuery,
        ]) ?>
    <?php endif; ?>
</section>
