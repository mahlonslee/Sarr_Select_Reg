<?php
/**
 * Change a photo's caption, date, clone and privacy, choose the square its
 * thumbnail shows, or take it down. For its uploader, Moderators and Admins.
 *
 * @var \SarrSelectReg\Core\View      $this
 * @var \SarrSelectReg\Photos\Photo   $photo
 * @var list<\SarrSelectReg\Collections\GrowerCopyClone> $clones
 * @var array<string, mixed>          $input
 * @var array<string, string>         $errors       'remove_reason' belongs to the "take down" form, 'frame' and 'frame_reason' to the thumbnail form
 * @var bool                          $needsReason  true for a Moderator or Admin on someone else's photo (D61)
 */
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [
    ['label' => 'Back to the record', 'path' => $photo->parentPath()],
    ['label' => 'The photo’s page', 'path' => $photo->viewPath()],
]]) ?>
<h1>Photo details</h1>

<section class="card">
    <p>
        <a href="<?= $this->e($this->url($photo->path())) ?>">
            <img class="photo-preview" src="<?= $this->e($this->url($photo->thumbPath(), $photo->thumbQuery())) ?>" alt="<?= $this->e($photo->altText()) ?>"
                 width="<?= $photo->thumbSide() ?>" height="<?= $photo->thumbSide() ?>">
        </a>
    </p>
    <p class="muted small">
        Uploaded by <?= $this->e($photo->uploaderName) ?>, <?= $this->e($this->localDate($photo->createdAt)) ?>.
        <?= $photo->watermarked ? 'The uploader’s name is drawn into the picture.' : '' ?>
        The picture itself cannot be changed: take it down and add another.
    </p>

    <form method="post" action="<?= $this->e($this->url($photo->editPath())) ?>" class="form-stack">
        <?= $this->csrfField() ?>
        <?= $this->partial('partials/photo-details-fields', ['input' => $input, 'errors' => $errors, 'clones' => $clones]) ?>
        <?= $this->partial('partials/moderator-reason', [
            'needed' => $needsReason, 'value' => (string) ($input['reason'] ?? ''), 'error' => $errors['reason'] ?? null,
        ]) ?>
        <div class="button-row">
            <button type="submit" class="btn">Save</button>
            <a class="btn btn--outline" href="<?= $this->e($this->url($photo->parentPath())) ?>">Cancel</a>
        </div>
    </form>
</section>

<section class="card">
    <h2>Thumbnail</h2>
    <p class="muted">
        The small square picture shown in lists. It is the middle of the photo until you choose another part:
        click or drag on the picture, or move the sliders, then save.
    </p>
    <form method="post" action="<?= $this->e($this->url('/photos/' . $photo->id . '/frame')) ?>" class="form-stack" data-photo-frame>
        <?= $this->csrfField() ?>
        <div class="photo-frame" data-frame-stage hidden>
            <img data-frame-picture src="<?= $this->e($this->url($photo->path())) ?>" alt="" draggable="false">
            <div class="photo-frame__square" data-frame-square></div>
        </div>
        <?php $frameState = $this->fieldState('field-frame', $errors['frame'] ?? null); ?>
        <?= $this->partial('partials/field-error', ['id' => 'field-frame', 'error' => $errors['frame'] ?? null]) ?>
        <div class="form-field">
            <label for="field-frame-x">Across: left to right</label>
            <input type="range" id="field-frame-x" name="frame_x" min="0" max="1" step="0.01" value="<?= $this->e((string) ($photo->frameX ?? 0.5)) ?>" <?= $frameState ?>>
        </div>
        <div class="form-field">
            <label for="field-frame-y">Down: top to bottom</label>
            <input type="range" id="field-frame-y" name="frame_y" min="0" max="1" step="0.01" value="<?= $this->e((string) ($photo->frameY ?? 0.5)) ?>" <?= $frameState ?>>
        </div>
        <div class="form-field">
            <label for="field-frame-zoom">Zoom: whole width to four times closer</label>
            <input type="range" id="field-frame-zoom" name="frame_zoom" min="1" max="4" step="0.05" value="<?= $this->e((string) ($photo->frameZoom ?? 1)) ?>" <?= $frameState ?>>
        </div>
        <?= $this->partial('partials/moderator-reason', [
            'needed' => $needsReason, 'id' => 'field-frame-reason', 'error' => $errors['frame_reason'] ?? null,
        ]) ?>
        <div><button type="submit" class="btn">Save the thumbnail</button></div>
    </form>
</section>

<section class="card">
    <h2>Take this photo down</h2>
    <p class="muted">
        The picture is deleted from the site for good and cannot be brought back. The site keeps a line saying
        who uploaded it and who took it down.
    </p>
    <form method="post" action="<?= $this->e($this->url('/photos/' . $photo->id . '/remove')) ?>" class="form-stack">
        <?= $this->csrfField() ?>
        <?= $this->partial('partials/moderator-reason', [
            'needed' => $needsReason, 'id' => 'field-remove-reason', 'error' => $errors['remove_reason'] ?? null,
        ]) ?>
        <div><button type="submit" class="btn btn--outline">Take down and delete</button></div>
    </form>
</section>
<script type="module" src="<?= $this->e($this->asset('js/photo-frame.js')) ?>"></script>
