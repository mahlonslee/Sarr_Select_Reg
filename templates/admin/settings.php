<?php
/**
 * Admin > Settings: the settings an Admin can change without touching a
 * file, in groups, with one "Save settings" button for all of them and
 * a "Back to the default" button beside each one that has been changed.
 *
 * The "Back to the default" buttons belong to a second, empty form at the
 * foot of the page (the form="…" attribute), because one form cannot sit
 * inside another.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var array<string, array{setting: \SarrSelectReg\Settings\Setting, value: string, default: string, isChanged: bool, error: string|null}> $rows
 *      one for each setting, by its key: the text to put in the field, the default in words,
 *      whether an Admin has changed it, and the message when the typed value was refused
 * @var bool $hasErrors true when a save was refused
 */
use SarrSelectReg\Settings\Setting;
use SarrSelectReg\Settings\SettingKind;

$groups = [
    [
        'title'    => 'Site name',
        'intro'    => null,
        'settings' => [Setting::SiteName],
    ],
    [
        'title'    => 'Guidelines for a Cultivar',
        'intro'    => 'Shown beside a plant\'s evidence as met or not met. They are advice for the reviewer and stop nothing: '
            . 'the reviewer decides. A change shows on every plant and every open request at once; the evidence '
            . 'kept with a request when it was made or decided stays as it was.',
        'settings' => [Setting::EvidenceCollections, Setting::EvidenceReportGrowers, Setting::EvidencePhotos],
    ],
    [
        'title'    => 'Guidelines for a Registered Cultivar',
        'intro'    => 'The same three, for a Cultivar that is asked to become a Registered Cultivar: a Registered Cultivar '
            . 'is meant to be in many collections and well documented, so these are usually higher; they cannot be '
            . 'set lower than the ones above. Shown on every Cultivar and Registered Cultivar and on a request for '
            . 'Registered Cultivar; like the ones above, they are advice and stop nothing.',
        'settings' => [Setting::RegisteredCollections, Setting::RegisteredReportGrowers, Setting::RegisteredPhotos],
    ],
    [
        'title'    => 'Approving a Registered Cultivar',
        'intro'    => 'Who must approve a request for Registered Cultivar. The requester and the person who added the plant '
            . 'can never approve it. A change applies to approvals given from now on: a request that already has '
            . 'its first approval keeps it and stays open, and the next approval, from a different person, settles it.',
        'settings' => [Setting::ModeratorApprovals, Setting::AdminAlone],
    ],
    [
        'title'    => 'New accounts',
        'intro'    => 'Nothing is emailed: a waiting account is shown on Admin > Users, with a count in the admin menu, and the '
            . 'new member is told to try signing in later. Switching this back to No lets later registrations straight '
            . 'in; accounts already waiting still wait until an Admin approves or declines them.',
        'settings' => [Setting::ApproveNewAccounts],
    ],
    [
        'title'    => 'Importing a spreadsheet',
        'intro'    => 'A member who imports adds plants to their own collection only, after checking every row. The plants are '
            . 'public records like any other, and cannot be deleted in bulk afterwards.',
        'settings' => [Setting::MembersMayImport],
    ],
    [
        'title'    => 'Reaching an Admin',
        'intro'    => 'How a member or visitor can reach the site\'s Admins, for example to ask for an account to be closed.',
        'settings' => [Setting::AdminContact],
    ],
];
?>
<?= $this->partial('partials/admin-nav') ?>
<h1>Settings</h1>
<p class="muted">
    A change made here is in force as soon as it is saved, and is written to the change log.
    Every other setting of the site is in its settings files on the host.
</p>

<?php if ($hasErrors): ?>
    <?= $this->partial('partials/form-message', ['message' => 'Nothing was saved. Please correct the values marked below.']) ?>
<?php endif; ?>

<form method="post" action="<?= $this->e($this->url('/admin/settings')) ?>" novalidate>
    <?= $this->csrfField() ?>

    <?php foreach ($groups as $group): ?>
        <section class="card">
            <h2><?= $this->e($group['title']) ?></h2>
            <?php if ($group['intro'] !== null): ?>
                <p><?= $this->e($group['intro']) ?></p>
            <?php endif; ?>

            <?php foreach ($group['settings'] as $setting): ?>
                <?php
                $row = $rows[$setting->value];
                $id = 'setting-' . $setting->number();
                $name = 'settings[' . $setting->value . ']';
                ?>
                <div class="form-field<?= $row['error'] !== null ? ' has-error' : '' ?>">
                    <label for="<?= $this->e($id) ?>"><?= $this->e($setting->label()) ?></label>
                    <div class="form-field__help" id="<?= $this->e($id) ?>-help"><?= $this->e($setting->help()) ?></div>

                    <?php if ($setting->choices() !== []): ?>
                        <select id="<?= $this->e($id) ?>" name="<?= $this->e($name) ?>" <?= $this->fieldState($id, $row['error'], hasHelp: true) ?>>
                            <?php foreach ($setting->choices() as $choice => $words): ?>
                                <option value="<?= $this->e((string) $choice) ?>" <?= (string) $choice === $row['value'] ? 'selected' : '' ?>>
                                    <?= $this->e($words) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php elseif ($setting->kind() === SettingKind::WholeNumber): ?>
                        <input type="number" id="<?= $this->e($id) ?>" name="<?= $this->e($name) ?>"
                               class="input--short" value="<?= $this->e($row['value']) ?>"
                               min="<?= $setting->lowest() ?>" max="<?= $setting->highest() ?>" step="1" inputmode="numeric"
                               <?= $this->fieldState($id, $row['error'], hasHelp: true) ?>>
                    <?php else: ?>
                        <input type="text" id="<?= $this->e($id) ?>" name="<?= $this->e($name) ?>"
                               value="<?= $this->e($row['value']) ?>" maxlength="<?= $setting->maxLength() ?>"
                               <?= $this->fieldState($id, $row['error'], hasHelp: true) ?>>
                    <?php endif; ?>

                    <?= $this->partial('partials/field-error', ['id' => $id, 'error' => $row['error']]) ?>

                    <p class="muted small setting-default">
                        <?php // A default that is a sentence brings its own full stop. ?>
                        Default: <?= $this->e(rtrim($row['default'], '.')) ?>.
                        <?php if ($row['isChanged']): ?>
                            Changed on this page.
                            <button type="submit" form="settings-reset" name="setting" value="<?= $this->e($setting->value) ?>"
                                    class="btn btn--small btn--outline"
                                    aria-label="Put <?= $this->e($setting->label()) ?> back to the default">Back to the default</button>
                        <?php endif; ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>

    <div class="button-row">
        <button type="submit" class="btn">Save settings</button>
    </div>
</form>

<form method="post" action="<?= $this->e($this->url('/admin/settings/reset')) ?>" id="settings-reset">
    <?= $this->csrfField() ?>
</form>
