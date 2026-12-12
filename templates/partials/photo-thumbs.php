<?php
/**
 * A row of photo thumbnails, each linked to the photo's own page, with its
 * caption, votes and details underneath. Draws nothing when there are no
 * photos.
 *
 * Build $items with PhotoReader::visibleTo(), which already leaves out what
 * the viewer may not see and puts the rest in order. An uploader's name links
 * to their own page (partials/grower-name) unless the photo is of a holding
 * that hides its name, which only its uploader and Moderators see named.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var list<array{photo: \SarrSelectReg\Photos\Photo, uploader: ?string, canChange: bool, canVote: bool, voted: bool, isNew: bool}> $items
 * @var bool $linkCopy    optional: true on the plant page, to link each photo to the grower's record it belongs to
 * @var bool $linkSubject optional: true on a cross's page, to link each photo to the plant or Growout it shows
 */
$linkCopy ??= false;
$linkSubject ??= false;
?>
<?php if ($items !== []): ?>
    <ul class="photo-strip">
        <?php foreach ($items as $item): ?>
            <?php $photo = $item['photo']; ?>
            <li class="photo-strip__item" id="photo-<?= $photo->id ?>">
                <figure>
                    <a href="<?= $this->e($this->url($photo->viewPath())) ?>">
                        <img src="<?= $this->e($this->url($photo->thumbPath(), $photo->thumbQuery())) ?>" alt="<?= $this->e($photo->altText()) ?>"
                             width="<?= $photo->thumbSide() ?>" height="<?= $photo->thumbSide() ?>" loading="lazy">
                    </a>
                    <figcaption class="small">
                        <?php if ($photo->caption !== null): ?>
                            <span class="photo-strip__caption"><?= $this->e($photo->caption) ?></span>
                        <?php endif; ?>
                        <?php if ($linkSubject): ?>
                            <?php if ($photo->plantCode() !== null): ?>
                                <a href="<?= $this->e($this->url('/plants/' . $photo->plantCode())) ?>"><?= $this->e($photo->plantCode()) ?></a> ·
                            <?php else: ?>
                                <a href="<?= $this->e($this->url($photo->parentPath())) ?>">Growout</a> ·
                            <?php endif; ?>
                        <?php endif; ?>
                        <span class="muted">
                            <?= $item['isNew'] ? '<span class="photo-tag">new</span>' : '' ?>
                            <?= $photo->votes ?> <?= $photo->votes === 1 ? 'vote' : 'votes' ?><?= $item['voted'] ? ' (yours too)' : '' ?> ·
                            <?= $photo->takenDate !== null ? $this->e($photo->takenDate->format()) . ' ·' : '' ?>
                            <?= $photo->cloneLabel !== null ? 'clone: ' . $this->e($photo->cloneLabel) . ' ·' : '' ?>
                            <?php if ($item['uploader'] === null): ?>
                                a member who does not show their name
                            <?php elseif ($photo->holderShown): ?>
                                <?= $this->partial('partials/grower-name', ['id' => $photo->uploadedBy, 'name' => $item['uploader']]) ?>

                            <?php else: ?>
                                <?= $this->e($item['uploader']) ?>
                            <?php endif; ?>
                            <?= $photo->isPublic ? '' : '· private' ?>
                        </span>
                        <?php if ($linkCopy && $photo->copyId !== null): ?>
                            · <a href="<?= $this->e($this->url($photo->parentPath())) ?>">their record</a>
                        <?php endif; ?>
                        <?php if ($item['canChange']): ?>
                            · <a href="<?= $this->e($this->url($photo->editPath())) ?>">Edit<span class="visually-hidden"> photo <?= $photo->id ?></span></a>
                        <?php endif; ?>
                    </figcaption>
                </figure>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
