<?php
/**
 * My collection: the plants the signed-in member holds, growing ones first,
 * then those no longer held, a page at a time.
 *
 * @var \SarrSelectReg\Core\View                          $this
 * @var list<\SarrSelectReg\Collections\GrowerCopy>       $copies     this page's copies
 * @var bool                                             $canImport  may the member import a spreadsheet (D235)?
 * @var \SarrSelectReg\Core\Pagination                   $pagination
 * @var array<int, \SarrSelectReg\Photos\Photo>           $thumbs plant id => its main photo, for the plants that have one
 */

use SarrSelectReg\Core\Text;
?>
<h1>My collection</h1>
<p class="muted">
    The plants you hold. To add one, open its page under
    <a href="<?= $this->e($this->url('/plants')) ?>">Plants</a> and choose "I grow this plant".
    A plant you pick out of your own Growout is added for you.
</p>
<?php if ($canImport): ?>
    <p>
        <a class="btn btn--outline" href="<?= $this->e($this->url('/my/collection/import')) ?>">Import a spreadsheet</a>
    </p>
<?php endif; ?>

<section class="card">
    <?php if ($copies === []): ?>
        <p class="muted">Nothing here yet.</p>
    <?php else: ?>
        <div class="table-scroll">
            <?php
            // .list-blocks: on a phone each plant is a block (R2-8, D188). "My record", what a member
            // opens this page for, is the block's main link, on its first line beside the plant's ID.
            ?>
            <table class="table list-blocks list-blocks--thumb collection-list">
                <thead>
                    <tr><th scope="col" class="table__thumb"><span class="visually-hidden">Photo</span></th><th scope="col">Plant</th><th scope="col">Name</th><th scope="col">Stage</th><th scope="col">Status</th><th scope="col">Acquired</th><th scope="col">Clones listed</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr>
                </thead>
                <tbody>
                <?php foreach ($copies as $copy): ?>
                    <tr<?= $copy->isGrowing() ? '' : ' class="is-retired"' ?>>
                        <td class="table__thumb"><?= $this->partial('partials/list-thumb', ['photo' => $thumbs[$copy->plantId] ?? null]) ?></td>
                        <td class="nowrap list-blocks__title"><a href="<?= $this->e($this->url($copy->plantPath())) ?>"><?= $this->e($copy->plantCode()) ?></a></td>
                        <td<?= $copy->plantName === null ? ' class="list-blocks__empty"' : '' ?>><?= $copy->plantName !== null ? $this->e($copy->plantName) : '<span class="muted">—</span>' ?></td>
                        <td><span class="stage-pill stage-pill--<?= $copy->plantStage->rank() ?>"><?= $this->e($copy->plantStage->label()) ?></span></td>
                        <td><?= $copy->isGrowing() ? 'Growing' : 'No longer held, ' . $this->e($copy->endedDate->format()) ?></td>
                        <?php if ($copy->acquiredDate !== null): ?>
                            <td class="nowrap list-blocks__count" data-label="Acquired"><?= $this->e($copy->acquiredDate->format()) ?></td>
                        <?php else: ?>
                            <td class="list-blocks__empty"><span class="muted">—</span></td>
                        <?php endif; ?>
                        <?php if ($copy->growingClones > 0): ?>
                            <td class="list-blocks__count" data-label="Clones listed"><?= $this->e(Text::number($copy->growingClones)) ?></td>
                        <?php else: ?>
                            <td class="list-blocks__empty"><span class="muted">—</span></td>
                        <?php endif; ?>
                        <td class="nowrap list-blocks__main"><a href="<?= $this->e($this->url($copy->path())) ?>" aria-label="My record of <?= $this->e($copy->plantCode()) ?>">My record</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/pagination', ['pagination' => $pagination, 'path' => '/my/collection', 'query' => []]) ?>
    <?php endif; ?>
</section>
