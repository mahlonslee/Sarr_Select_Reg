<?php
/**
 * A row of photo thumbnails, each linked to the photo's own page, with its
 * caption, votes and details underneath. Draws nothing when there are no
 * photos.
 *
 * Build $items with PhotoReader::visibleTo(), which already leaves out what
 * the viewer may not see and puts the rest in order. An uploader's name links
 * to their own page (partials/grower-name) unless the photo is of a holding
 * that hides its name, which only its uploader and Moderators see named;
 * anyone else reads "name hidden" (D182). The "new" tag is shown to a
 * signed-in member only (PhotoReader::isNewTo()).
 *
 * Under each picture: the votes, then the date and who added it, then the
 * photo's title last, so a photo with no title leaves no gap between the
 * picture and its votes (D189, R2-10).
 * A report's photos sit in one row that scrolls sideways ($oneRow, D189,
 * R2-6 b), so a report with many photos stays short.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var list<array{photo: \SarrSelectReg\Photos\Photo, uploader: ?string, canChange: bool, canVote: bool, voted: bool, isNew: bool}> $items
 * @var bool $linkCopy    optional: true on the plant page, to link each photo to the grower's record it belongs to
 * @var bool $linkSubject optional: true on a cross's page, to link each photo to the plant or Growout it shows
 * @var bool $oneRow      optional: true to keep the photos in one row that scrolls sideways (a report's photos)
 */
$linkCopy ??= false;
$linkSubject ??= false;
$oneRow ??= false;
?>
<?php if ($items !== []): ?>
    <ul class="photo-strip<?= $oneRow ? ' photo-strip--row' : '' ?>">
        <?php foreach ($items as $item): ?>
            <?php $photo = $item['photo']; ?>
            <li class="photo-strip__item" id="photo-<?= $photo->id ?>">
                <figure>
                    <a href="<?= $this->e($this->url($photo->viewPath())) ?>">
                        <img src="<?= $this->e($this->url($photo->thumbPath(), $photo->thumbQuery())) ?>" alt="<?= $this->e($photo->altText()) ?>"
                             width="<?= $photo->thumbSide() ?>" height="<?= $photo->thumbSide() ?>" loading="lazy">
                    </a>
                    <figcaption class="small">
                        <?php /* Three lines, the same on every photo so the captions line up (D182, W3-14):
                                 what the photo is of, "new" and the votes; the date, the clone and who added
                                 it; then the photo's title, cut to one line, last (D189). A photo without a
                                 title keeps that line, empty, below its details, where it leaves no gap. */ ?>
                        <span class="photo-strip__line">
                            <?php if ($linkSubject): ?>
                                <?php if ($photo->plantCode() !== null): ?>
                                    <a href="<?= $this->e($this->url('/plants/' . $photo->plantCode())) ?>"><?= $this->e($photo->plantCode()) ?></a> ·
                                <?php else: ?>
                                    <a href="<?= $this->e($this->url($photo->parentPath())) ?>">Growout</a> ·
                                <?php endif; ?>
                            <?php endif; ?>
                            <?= $item['isNew'] ? '<span class="photo-tag">new</span>' : '' ?>
                            <span class="muted"><?= $photo->votes ?> <?= $photo->votes === 1 ? 'vote' : 'votes' ?><?= $item['voted'] ? ' (yours too)' : '' ?></span>
                        </span>
                        <span class="photo-strip__line muted">
                            <?= $photo->takenDate !== null ? $this->e($photo->takenDate->format()) . ' ·' : '' ?>
                            <?= $photo->cloneLabel !== null ? 'clone: ' . $this->e($photo->cloneLabel) . ' ·' : '' ?>
                            <?php if ($item['uploader'] === null): ?>
                                name hidden
                            <?php elseif ($photo->holderShown): ?>
                                <?= $this->partial('partials/grower-name', ['id' => $photo->uploadedBy, 'name' => $item['uploader']]) ?>

                            <?php else: ?>
                                <?= $this->e($item['uploader']) ?>
                            <?php endif; ?>
                            <?= $photo->isPublic ? '' : '· private' ?>
                            <?php if ($linkCopy && $photo->copyId !== null): ?>
                                · <a href="<?= $this->e($this->url($photo->parentPath())) ?>">their record</a>
                            <?php endif; ?>
                            <?php if ($item['canChange']): ?>
                                · <a href="<?= $this->e($this->url($photo->editPath())) ?>">Edit<span class="visually-hidden"> photo <?= $photo->id ?></span></a>
                            <?php endif; ?>
                        </span>
                        <span class="photo-strip__caption"<?= $photo->caption !== null ? ' title="' . $this->e($photo->caption) . '"' : '' ?>><?= $photo->caption !== null ? $this->e($photo->caption) : '' ?></span>
                    </figcaption>
                </figure>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
