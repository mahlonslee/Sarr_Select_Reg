<?php
/**
 * Admin > Fields: the kinds of record, in the order records are made.
 *
 * @var \SarrSelectReg\Core\View                 $this
 * @var list<\SarrSelectReg\Fields\RecordType>   $recordTypes
 * @var array<string, int|string>                $counts  record type value => active custom fields
 */
?>
<?= $this->partial('partials/admin-nav') ?>
<h1>Fields</h1>

<section class="card">
    <p>
        Every kind of record has a few <strong>built-in fields</strong> the site needs to work
        (IDs, parents, stage and so on). Everything else is a <strong>custom field</strong> you
        add here: a text box, number, yes/no, date, dropdown or set of tick boxes.
    </p>
    <p class="muted">
        Dropdowns and tick boxes take their choices from a
        <a href="<?= $this->e($this->url('/admin/lists')) ?>">dropdown list</a>, so make the list first.
    </p>
</section>

<div class="table-scroll card">
    <table class="table">
        <thead>
            <tr><th scope="col">Kind of record</th><th scope="col">What it is</th><th scope="col">Custom fields</th></tr>
        </thead>
        <tbody>
        <?php foreach ($recordTypes as $type): ?>
            <tr>
                <td><a href="<?= $this->e($this->url('/admin/fields/' . $type->slug())) ?>"><?= $this->e($type->label()) ?></a></td>
                <td class="small"><?= $this->e($type->description()) ?></td>
                <td><?= (int) ($counts[$type->value] ?? 0) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
