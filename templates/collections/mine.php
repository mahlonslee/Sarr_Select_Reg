<?php
/**
 * My collection: the plants the signed-in member holds, growing ones first,
 * then those no longer held, a page at a time.
 *
 * @var \SarrSelectReg\Core\View                          $this
 * @var list<\SarrSelectReg\Collections\GrowerCopy>       $copies     this page's copies
 * @var \SarrSelectReg\Core\Pagination                   $pagination
 * @var array<int, \SarrSelectReg\Photos\Photo>           $thumbs plant id => its main photo, for the plants that have one
 */
?>
<h1>My collection</h1>
<p class="muted">
    The plants you hold. To add one, open its page under
    <a href="<?= $this->e($this->url('/plants')) ?>">Plants</a> and choose "I grow this plant".
    A plant you pick out of your own Growout is added for you.
</p>

<section class="card">
    <?php if ($copies === []): ?>
        <p class="muted">Nothing here yet.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr><th class="table__thumb"><span class="visually-hidden">Photo</span></th><th>Plant</th><th>Name</th><th>Stage</th><th>Status</th><th>Acquired</th><th>Clones listed</th><th><span class="visually-hidden">Actions</span></th></tr>
                </thead>
                <tbody>
                <?php foreach ($copies as $copy): ?>
                    <tr<?= $copy->isGrowing() ? '' : ' class="is-retired"' ?>>
                        <td class="table__thumb"><?= $this->partial('partials/list-thumb', ['photo' => $thumbs[$copy->plantId] ?? null]) ?></td>
                        <td class="nowrap"><a href="<?= $this->e($this->url($copy->plantPath())) ?>"><?= $this->e($copy->plantCode()) ?></a></td>
                        <td><?= $copy->plantName !== null ? $this->e($copy->plantName) : '<span class="muted">—</span>' ?></td>
                        <td><span class="stage-pill stage-pill--<?= $copy->plantStage->rank() ?>"><?= $this->e($copy->plantStage->label()) ?></span></td>
                        <td><?= $copy->isGrowing() ? 'Growing' : 'No longer held, ' . $this->e($copy->endedDate->format()) ?></td>
                        <td class="nowrap"><?= $copy->acquiredDate !== null ? $this->e($copy->acquiredDate->format()) : '<span class="muted">—</span>' ?></td>
                        <td><?= $copy->growingClones > 0 ? $this->e((string) $copy->growingClones) : '<span class="muted">—</span>' ?></td>
                        <td class="nowrap"><a href="<?= $this->e($this->url($copy->path())) ?>">My record</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/pagination', ['pagination' => $pagination, 'path' => '/my/collection', 'query' => []]) ?>
    <?php endif; ?>
</section>
