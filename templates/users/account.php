<?php
/**
 * My account: profile and password.
 *
 * Errors for the password form have keys starting with 'password_form_', so
 * the two forms on this page never show each other's messages.
 *
 * @var \SarrSelectReg\Core\View   $this
 * @var \SarrSelectReg\Users\User  $user
 * @var array<string, string>      $errors
 * @var array<string, mixed>       $values  profile values for the form
 * @var int                        $minPasswordLength
 * @var array<string, list<string>> $zonesByRegion   every time zone name, grouped (LocalTime::zonesByRegion)
 * @var string                     $siteTimeZone    the site default, used when $user->timeZone is null
 * @var bool                       $onGrowersList   whether the member has a Growers page (GrowerReader::find())
 */
?>
<h1>My account</h1>

<section class="card">
    <h2>Profile</h2>
    <dl class="facts facts--compact">
        <dt>Role</dt>
        <dd><?= $this->e($user->role->label()) ?></dd>
        <dt>Member since</dt>
        <dd><?= $this->e($this->localDate($user->createdAt)) ?></dd>
    </dl>

    <form method="post" action="<?= $this->e($this->url('/account/profile')) ?>" class="form-stack">
        <?= $this->csrfField() ?>

        <?= $this->partial('partials/form-field', [
            'name' => 'display_name', 'label' => 'Name', 'value' => $values['display_name'],
            'error' => $errors['display_name'] ?? null, 'required' => true, 'maxlength' => 60,
        ]) ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $values['email'],
            'help' => 'Never shown to other people.', 'error' => $errors['email'] ?? null,
            'autocomplete' => 'email', 'required' => true,
        ]) ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'location', 'label' => 'Where you grow', 'value' => $values['location'],
            'help' => 'For example "North Georgia, USA". Helps others compare growing conditions.',
            'error' => $errors['location'] ?? null, 'maxlength' => 100,
        ]) ?>
        <div class="form-field">
            <label class="form-field__check">
                <input type="checkbox" name="show_location" value="1" <?= $values['show_location'] ? 'checked' : '' ?>>
                Show where I grow to other people
            </label>
        </div>
        <?= $this->partial('partials/form-field', [
            'name' => 'growing_zone', 'label' => 'Growing zone', 'value' => $values['growing_zone'],
            'help' => 'For example "USDA 8a". Shown together with your location.',
            'error' => $errors['growing_zone'] ?? null, 'maxlength' => 40,
        ]) ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'current_password', 'id' => 'profile-current-password',
            'label' => 'Current password (only needed to change your email)', 'type' => 'password',
            'error' => $errors['current_password'] ?? null, 'autocomplete' => 'current-password',
        ]) ?>

        <button type="submit" class="btn">Save profile</button>
    </form>
</section>

<section class="card">
    <h2>Time zone</h2>
    <form method="post" action="<?= $this->e($this->url('/account/time-zone')) ?>" class="form-stack">
        <?= $this->csrfField() ?>

        <div class="form-field<?= isset($errors['time_zone']) ? ' has-error' : '' ?>">
            <label for="field-time_zone">Show dates and times in</label>
            <div class="form-field__help" id="field-time_zone-help">
                Dates are saved the same for everyone; this only changes how they are shown to you.
            </div>
            <select name="time_zone" id="field-time_zone" aria-describedby="field-time_zone-help"
                    <?= isset($errors['time_zone']) ? 'aria-invalid="true"' : '' ?>>
                <option value="" <?= $user->timeZone === null ? 'selected' : '' ?>>
                    Site default (<?= $this->e($siteTimeZone) ?>)
                </option>
                <?php foreach ($zonesByRegion as $region => $zones): ?>
                    <optgroup label="<?= $this->e($region) ?>">
                        <?php foreach ($zones as $zone): ?>
                            <option value="<?= $this->e($zone) ?>" <?= $zone === $user->timeZone ? 'selected' : '' ?>>
                                <?= $this->e(str_replace('_', ' ', $zone)) ?>
                            </option>
                        <?php endforeach ?>
                    </optgroup>
                <?php endforeach ?>
            </select>
            <?php if (isset($errors['time_zone'])): ?>
                <div class="form-field__error"><?= $this->e($errors['time_zone']) ?></div>
            <?php endif ?>
        </div>

        <button type="submit" class="btn">Save time zone</button>
    </form>
</section>

<section class="card">
    <h2>Growers page</h2>
    <?php if ($onGrowersList): ?>
        <p><a href="<?= $this->e($this->url('/growers/' . $user->id)) ?>">My Growers page</a></p>
    <?php else: ?>
        <p>You have no Growers page now: you are listed only with the box below ticked and once you have
            added a record, hold a plant with your name shown, or shared a public report or photo.</p>
    <?php endif; ?>
    <form method="post" action="<?= $this->e($this->url('/account/growers-listing')) ?>" class="form-stack">
        <?= $this->csrfField() ?>

        <div class="form-field">
            <label class="form-field__check">
                <input type="checkbox" name="list_on_growers" value="1" <?= $user->listOnGrowers ? 'checked' : '' ?>>
                List me on the Growers page
            </label>
            <div class="form-field__help">
                The <a href="<?= $this->e($this->url('/growers')) ?>">Growers page</a> lists members who have added
                records, hold plants with their name shown, or have shared public reports or photos. It shows your
                name, the month you joined and how many of those you have; your growing zone and where you grow
                only if you show them (Profile, above); never your email. Untick the box to stay off the list.
                Your name still appears on the records themselves.
            </div>
        </div>

        <button type="submit" class="btn">Save Growers page setting</button>
    </form>
</section>

<section class="card">
    <h2>Photos</h2>
    <form method="post" action="<?= $this->e($this->url('/account/photos')) ?>" class="form-stack">
        <?= $this->csrfField() ?>

        <div class="form-field">
            <label class="form-field__check">
                <input type="checkbox" name="watermark_photos" value="1" <?= $user->watermarkPhotos ? 'checked' : '' ?>>
                Start with "Put my name on these photos as a watermark" ticked when I add photos
            </label>
            <div class="form-field__help">
                You can still tick or untick the box each time. Photos you have already added do not change.
            </div>
        </div>

        <button type="submit" class="btn">Save photo setting</button>
    </form>
</section>

<section class="card">
    <h2>Change password</h2>
    <form method="post" action="<?= $this->e($this->url('/account/password')) ?>" class="form-stack">
        <?= $this->csrfField() ?>

        <?= $this->partial('partials/form-field', [
            'name' => 'current_password', 'id' => 'password-current-password',
            'label' => 'Current password', 'type' => 'password',
            'error' => $errors['password_form_current_password'] ?? null,
            'autocomplete' => 'current-password', 'required' => true,
        ]) ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'new_password', 'label' => 'New password', 'type' => 'password',
            'help' => 'At least ' . $minPasswordLength . ' characters.',
            'error' => $errors['password_form_new_password'] ?? null,
            'autocomplete' => 'new-password', 'required' => true,
        ]) ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'new_password_confirm', 'label' => 'New password again', 'type' => 'password',
            'error' => $errors['password_form_new_password_confirm'] ?? null,
            'autocomplete' => 'new-password', 'required' => true,
        ]) ?>

        <button type="submit" class="btn">Change password</button>
    </form>
</section>
