<?php
/**
 * Add photos to a grower copy, a note or grow report, or a Growout.
 *
 * public/assets/js/photo-upload.js converts iPhone HEIC photos to JPEG in the
 * browser before the form is sent (DECISIONS D45). Without JavaScript the form
 * still works for JPEG, PNG and WebP photos.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var string                   $action   where the form is sent
 * @var string                   $backPath the page the photos will be shown on
 * @var string                   $about    what the photos are added to, e.g. "SARR-000017 · Big Red"
 * @var \SarrSelectReg\Collections\GrowerCopy|null $copy the collection record they are added to, or null
 * @var \SarrSelectReg\Users\User|null $currentUser (shared) the signed-in member, or null
 * @var list<\SarrSelectReg\Collections\GrowerCopyClone> $clones
 * @var array<string, mixed>     $input
 * @var array<string, string>    $errors
 * @var int                      $maxFiles
 * @var int                      $maxBytes
 * @var int|null                 $leftToday  photos the member may still add in 24 hours; null = no limit for them
 * @var int                      $dailyLimit the limit of photos a day (D202)
 */
$megabytes = (int) ($maxBytes / 1024 / 1024);
// The file box can have two messages: about the files, and about the dates sent beside them.
$datesError = isset($errors['photo_dates']) ? $errors['photo_dates'] . ' Please choose the photos again.' : null;
$filesError = $errors['photos'] ?? null;
$filesDescribedBy = 'field-photos-help' . ($datesError !== null ? ' field-photo_dates-error' : '') . ($filesError !== null ? ' field-photos-error' : '');
?>
<?php // A collection record's photos: the trail of its other pages (R2-19). ?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => $copy !== null
    ? \SarrSelectReg\Collections\CopyBreadcrumb::throughRecord($copy, $currentUser?->id)
    : [['label' => $about, 'path' => $backPath]],
]) ?>
<h1>Add photos</h1>

<section class="card">
    <form method="post" action="<?= $this->e($this->url($action)) ?>" enctype="multipart/form-data" class="form-stack"
          data-photo-upload data-max-files="<?= $maxFiles ?>" data-max-bytes="<?= $maxBytes ?>">
        <?= $this->csrfField() ?>

        <div class="form-field<?= isset($errors['photos']) ? ' has-error' : '' ?>">
            <label for="field-photos">Photos</label>
            <div class="form-field__help" id="field-photos-help">
                Up to <?= $maxFiles ?> at once, each at most <?= $megabytes ?> MB: JPEG, PNG, WebP, or iPhone HEIC
                (a HEIC photo is converted to JPEG on this page before it is sent).
                The site keeps a copy up to 2000 pixels wide or high, not your original file, and leaves out the
                hidden data a camera adds, such as where the photo was taken. Only the date it was taken is read
                from each photo and put in a box beside it, for you to keep, change or empty.
                <?php if ($leftToday !== null): ?>
                    A member can add up to <?= $dailyLimit ?> photos in 24 hours; you can add <?= $leftToday ?> more now.
                <?php endif; ?>
            </div>
            <input type="file" name="photos[]" id="field-photos" multiple required aria-describedby="<?= $filesDescribedBy ?>"
                   accept="image/jpeg,image/png,image/webp,image/heic,image/heif,.heic,.heif"
                   <?= $datesError !== null || $filesError !== null ? 'aria-invalid="true"' : '' ?>>
            <div class="form-field__status" data-photo-status role="status" hidden></div>
            <?= $this->partial('partials/field-error', ['id' => 'field-photo_dates', 'error' => $datesError]) ?>
            <ul class="photo-dates" data-photo-dates hidden></ul>
            <?= $this->partial('partials/field-error', ['id' => 'field-photos', 'error' => $filesError]) ?>
        </div>

        <?= $this->partial('partials/photo-details-fields', [
            'input' => $input, 'errors' => $errors, 'clones' => $clones, 'several' => true,
        ]) ?>

        <div class="form-field">
            <label class="form-field__check">
                <input type="checkbox" name="watermark" value="1" <?= !empty($input['watermark']) ? 'checked' : '' ?>>
                Put my name on these photos as a watermark
            </label>
            <div class="form-field__help">
                Your name is drawn into the corner of the picture. It cannot be taken off later, or added later,
                without uploading the photo again. Everyone who sees the photo can read it, also where a
                collection record keeps its holder's name hidden. Whether this box starts ticked is set on
                <a href="<?= $this->e($this->url('/account')) ?>">My account</a>.
            </div>
        </div>

        <div class="button-row">
            <button type="submit" class="btn" data-photo-submit>Add photos</button>
            <a class="btn btn--outline" href="<?= $this->e($this->url($backPath)) ?>">Cancel</a>
        </div>
    </form>
</section>
<script type="module" src="<?= $this->e($this->asset('js/photo-upload.js')) ?>"></script>
