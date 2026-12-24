<?php
/**
 * Admin > Change log: every change to an account or a shared record, newest
 * first, a page at a time, with filters.
 *
 * @var \SarrSelectReg\Core\View                       $this
 * @var list<\SarrSelectReg\Audit\ChangeLogEntry>      $entries     this page's entries
 * @var \SarrSelectReg\Core\Pagination                 $pagination
 * @var \SarrSelectReg\Audit\ChangeLogFilter           $filter      what the list is narrowed by
 * @var list<\SarrSelectReg\Users\User>                $members     every account, for the "Member" filter
 * @var list<\SarrSelectReg\Audit\LoggedKind>          $kinds       for the "Kind of record" filter
 * @var list<string>                                   $actions     every action logged so far
 */
use SarrSelectReg\Audit\ChangeLogEntry;
use SarrSelectReg\Audit\ChangeLogFilter;
use SarrSelectReg\Core\Text;

?>
<?= $this->partial('partials/admin-nav') ?>
<h1>Change log</h1>
<p class="muted">
    Every change to an account or a shared record: who made it, when, and what it was before and
    after. Entries are never edited or deleted, except that a closed account's name, email address and
    location are emptied in them. Times are in your time zone.
</p>

<form method="get" action="<?= $this->e($this->url('/admin/change-log')) ?>" class="filter-form">
    <div class="filter-form__field">
        <label for="log-member">Member</label>
        <select name="member" id="log-member">
            <option value="">Anyone</option>
            <option value="<?= $this->e(ChangeLogFilter::TOOL) ?>"<?= $filter->byTool ? ' selected' : '' ?>>(<?= $this->e(ChangeLogEntry::TOOL_NAME) ?>)</option>
            <?php foreach ($members as $member): ?>
                <option value="<?= $member->id ?>"<?= $member->id === $filter->userId ? ' selected' : '' ?>><?= $this->e($member->displayName) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-form__field">
        <label for="log-kind">Kind of record</label>
        <select name="kind" id="log-kind">
            <option value="">Any kind</option>
            <?php foreach ($kinds as $kind): ?>
                <option value="<?= $this->e($kind->value) ?>"<?= $kind === $filter->kind ? ' selected' : '' ?>><?= $this->e($kind->label()) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-form__field">
        <label for="log-action">Action</label>
        <select name="action" id="log-action">
            <option value="">Any action</option>
            <?php foreach ($actions as $action): ?>
                <option value="<?= $this->e($action) ?>"<?= $action === $filter->action ? ' selected' : '' ?>><?= $this->e(ChangeLogEntry::actionInWords($action)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-form__field">
        <label for="log-from">From (day)</label>
        <input type="date" name="from" id="log-from" value="<?= $this->e((string) $filter->from) ?>">
    </div>
    <div class="filter-form__field">
        <label for="log-to">To (day, included)</label>
        <input type="date" name="to" id="log-to" value="<?= $this->e((string) $filter->to) ?>">
    </div>
    <div class="filter-form__actions">
        <button type="submit" class="btn">Show</button>
        <?php if ($filter->isNarrowed()): ?>
            <a href="<?= $this->e($this->url('/admin/change-log')) ?>">Show all</a>
        <?php endif; ?>
    </div>
</form>

<section class="card">
    <?php if ($entries === []): ?>
        <p class="muted"><?= $filter->isNarrowed() ? 'No entries match.' : 'Nothing has been logged yet.' ?></p>
    <?php else: ?>
        <?php
        $counted = Text::number($pagination->total) . ($pagination->total === 1 ? ' entry' : ' entries');
        $matches = $filter->isNarrowed() ? ($pagination->total === 1 ? ' matches' : ' match') : '';
        ?>
        <p class="muted"><?= $this->e($counted . $matches) ?>.</p>
        <?= $this->partial('partials/change-log-table', ['entries' => $entries, 'showRecord' => true]) ?>
        <?= $this->partial('partials/pagination', [
            'pagination' => $pagination, 'path' => '/admin/change-log', 'query' => $filter->query(),
        ]) ?>
    <?php endif; ?>
</section>
