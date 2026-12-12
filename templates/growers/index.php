<?php
/**
 * The Growers list: members with something public under their name, by name,
 * a page at a time, with a search box. Open to everyone.
 *
 * Each name links to the grower's own page (/growers/<number>).
 *
 * @var \SarrSelectReg\Core\View                         $this
 * @var list<\SarrSelectReg\Growers\GrowerListing>       $growers     this page's members
 * @var \SarrSelectReg\Core\Pagination                   $pagination
 * @var string                                           $query       the search text ('' when not searching)
 */
?>
<h1>Growers</h1>
<p class="muted">
    Members who have added records, hold plants with their name shown, or have shared public reports or photos.
    A member can leave this list on their My account page.
</p>

<form method="get" action="<?= $this->e($this->url('/growers')) ?>" class="inline-form" role="search">
    <label class="visually-hidden" for="growers-search">Search growers by name</label>
    <input type="search" name="q" id="growers-search" value="<?= $this->e($query) ?>" maxlength="60" placeholder="Name">
    <button type="submit" class="btn">Search</button>
    <?php if ($query !== ''): ?>
        <a href="<?= $this->e($this->url('/growers')) ?>">Show all</a>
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
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Growing zone</th>
                        <th>Where they grow</th>
                        <th>Joined</th>
                        <th>Records added</th>
                        <th>Plants held</th>
                        <th>Reports</th>
                        <th>Photos</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($growers as $grower): ?>
                    <tr>
                        <td><a href="<?= $this->e($this->url($grower->path())) ?>"><?= $this->e($grower->displayName) ?></a></td>
                        <td><?= $grower->growingZone !== null ? $this->e($grower->growingZone) : '<span class="muted">—</span>' ?></td>
                        <td><?= $grower->location !== null ? $this->e($grower->location) : '<span class="muted">—</span>' ?></td>
                        <td class="nowrap"><?= $this->e($grower->joinedMonth()) ?></td>
                        <td><?= $this->e((string) $grower->records) ?></td>
                        <td><?= $this->e((string) $grower->holdings) ?></td>
                        <td><?= $this->e((string) $grower->reports) ?></td>
                        <td><?= $this->e((string) $grower->photos) ?></td>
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
            'pagination' => $pagination, 'path' => '/growers', 'query' => $query === '' ? [] : ['q' => $query],
        ]) ?>
    <?php endif; ?>
</section>
