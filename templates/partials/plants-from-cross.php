<?php
/**
 * The Individual Plant Records that come from a Directional Cross or a Seed
 * Cross, through its Growouts (D47). Crosses carry no photos or reports of
 * their own; this list is the way from a cross to the plants that do.
 *
 * @var \SarrSelectReg\Core\View              $this
 * @var list<\SarrSelectReg\Plants\Plant>     $plants  the first of them, oldest first; removed plants already left out
 * @var array<int, \SarrSelectReg\Photos\Photo> $plantThumbs plant id => its main photo (PhotoReader::mainOfPlants()), as on the Plants list (D182)
 * @var \SarrSelectReg\Core\ShowMore          $more    how many of those plants are shown, and how many there are
 * @var array{path: string, query: array<string, scalar>} $moreLink what the "Show more" link starts from (partials/show-more.php)
 */
?>
<section class="card" id="<?= $this->e($more->name) ?>">
    <h2>Plants from this cross</h2>
    <p class="muted">The Individual Plant Records picked out of its Growouts.</p>
    <?php if ($plants === []): ?>
        <p class="muted">None yet.</p>
    <?php else: ?>
        <div class="table-scroll">
            <?php // .list-blocks: on a phone each plant is a block (R2-7, D188). ?>
            <table class="table list-blocks list-blocks--thumb">
                <thead>
                    <tr>
                        <th scope="col" class="table__thumb"><span class="visually-hidden">Photo</span></th>
                        <th scope="col">ID</th><th scope="col">Name</th><th scope="col">Stage</th><th scope="col">Growout</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($plants as $plant): ?>
                    <tr>
                        <td class="table__thumb"><?= $this->partial('partials/list-thumb', ['photo' => $plantThumbs[$plant->id] ?? null]) ?></td>
                        <td class="nowrap list-blocks__title"><a href="<?= $this->e($this->url($plant->path())) ?>"><?= $this->e($plant->code()) ?></a></td>
                        <td<?= $plant->name === null ? ' class="list-blocks__empty"' : '' ?>><?= $plant->name !== null ? $this->e($plant->name) : '<span class="muted">—</span>' ?></td>
                        <td><span class="stage-pill stage-pill--<?= $plant->stage->rank() ?>"><?= $this->e($plant->stage->label()) ?></span></td>
                        <td class="nowrap" data-label="Growout"><a href="<?= $this->e($this->url('/growouts/' . $plant->growoutCode())) ?>"><?= $this->e($plant->growoutCode()) ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/show-more', ['more' => $more, 'moreLink' => $moreLink]) ?>
    <?php endif; ?>
</section>
