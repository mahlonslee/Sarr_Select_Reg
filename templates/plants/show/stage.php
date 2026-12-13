<?php
/**
 * The Stage card of a plant's page: its stage and ICPS designation, the
 * stage history, whether a Select is backed up, the request in progress or
 * the "Ask for …" button, earlier requests, and the form that changes the
 * stage by hand for those who may (Stages\StageRules).
 *
 * It stands under Origin, near the top of the page, so the stage and what
 * can be done about it are seen without scrolling past the photos and
 * reports of a popular plant (D189, R2-6 c; D159's mock-up had it last).
 *
 * The stage history is a list in blocks on a phone (.list-blocks, D181,
 * ARCHITECTURE "A list in blocks on a phone"): the date, From and To share
 * a line, then the note, then who made the change (D189, R2-7).
 *
 * @var \SarrSelectReg\Core\View       $this
 * @var \SarrSelectReg\Plants\Plant    $plant
 * @var list<\SarrSelectReg\Plants\StageChange> $stageHistory newest first
 * @var \SarrSelectReg\Plants\StageChange|null $placedDirectly the change that put it at its present stage without a request, for Cultivar and above (D113)
 * @var list<\SarrSelectReg\Plants\Stage> $stageTargets the stages this viewer may move the plant to by hand, lowest first
 * @var int                            $backups how many collections other than the adder's hold it (GrowerCopyReader::holdersOf(), D81)
 * @var \SarrSelectReg\Stages\StageRequest|null $openRequest the request for a higher stage now waiting for a decision (D82)
 * @var \SarrSelectReg\Stages\StageRequest|null $icpsSuggestion a Moderator's suggestion about the ICPS designation now waiting for an Admin (D100)
 * @var string|null                    $icpsLink the words of the link to the ICPS page, or null
 * @var \SarrSelectReg\Plants\Stage|null $requestTarget the stage a member can ask for now, or null
 * @var list<\SarrSelectReg\Stages\StageRequest> $pastRequests its requests that are no longer open, newest first (D92)
 * @var bool                           $signedIn
 * @var bool                           $needsReason true for a Moderator or Admin on someone else's plant (D61)
 */

use SarrSelectReg\Core\Text;
use SarrSelectReg\Plants\PlantStageService;
use SarrSelectReg\Plants\Stage;
?>
<section class="card">
    <h2>Stage</h2>
    <p>
        <?= $this->partial('partials/stage-pill', ['plant' => $plant]) ?>
    </p>
    <?php if ($plant->icpsRegistered): ?>
        <p>
            Registered with the ICPS as <strong><?= $this->e((string) $plant->icpsName) ?></strong>.
            <?php if ($plant->icpsNote !== null): ?>Published: <?= $this->e($plant->icpsNote) ?><?php endif; ?>
        </p>
    <?php endif; ?>
    <?php if ($icpsSuggestion !== null): ?>
        <p>
            <?= $this->e($icpsSuggestion->requestedByName) ?> suggested a change to the ICPS designation on
            <?= $this->e($this->localDate($icpsSuggestion->createdAt)) ?>. An Admin decides.
            <a href="<?= $this->e($this->url($icpsSuggestion->path())) ?>">Read request <?= $this->e((string) $icpsSuggestion->id) ?></a>
        </p>
    <?php endif; ?>
    <?php if ($icpsLink !== null && !$plant->isRemoved()): ?>
        <p><a class="btn btn--outline" href="<?= $this->e($this->url($plant->path() . '/icps')) ?>"><?= $this->e($icpsLink) ?></a></p>
    <?php endif; ?>
    <?php if ($placedDirectly !== null): ?>
        <p class="muted">
            Placed at <?= $this->e($plant->stage->label()) ?> directly by <?= $this->e($placedDirectly->changedByName) ?>
            on <?= $this->e($this->localDate($placedDirectly->changedAt)) ?>, without a request.
        </p>
    <?php endif; ?>
    <?php if ($stageHistory === []): ?>
        <p class="muted">The stage has not changed since this plant was added.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="table list-blocks">
                <thead>
                    <tr><th scope="col">When</th><th scope="col">From</th><th scope="col">To</th><th scope="col">Note</th><th scope="col">By</th></tr>
                </thead>
                <tbody>
                <?php foreach ($stageHistory as $change): ?>
                    <tr>
                        <td class="nowrap list-blocks__count"><?= $this->e($this->localDate($change->changedAt)) ?></td>
                        <td class="list-blocks__count" data-label="From"><?= $this->e($change->from->label()) ?></td>
                        <td class="list-blocks__count" data-label="To"><?= $this->e($change->to->label()) ?></td>
                        <td>
                            <?php if ($change->requestId !== null): ?>
                                <a href="<?= $this->e($this->url('/requests/' . $change->requestId)) ?>">Request <?= $this->e((string) $change->requestId) ?></a> approved
                            <?php else: ?>
                                <?= $this->e($change->note) ?>
                            <?php endif; ?>
                        </td>
                        <td data-label="By"><?= $this->e($change->changedByName) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($plant->stage->rank() >= Stage::Select->rank()): ?>
        <?php if ($backups === 0): ?>
            <p class="muted">
                Not yet backed up in another grower's collection. A plant worth keeping is safest when a second
                grower holds it too, and it shows how the plant does in other conditions.
            </p>
        <?php else: ?>
            <p>Backed up in <?= $this->e(Text::number($backups)) ?> other <?= $backups === 1 ? 'collection' : 'collections' ?>.</p>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($openRequest !== null): ?>
        <h3>Request in progress</h3>
        <p>
            <?= $this->e($openRequest->requestedByName) ?> asked for this plant to become a
            <strong><?= $this->e($openRequest->asksFor()) ?></strong> on <?= $this->e($this->localDate($openRequest->createdAt)) ?>.
            <?= $openRequest->awaitsSecondApproval() ? 'It has one approval and waits for a second.' : 'A Moderator or Admin decides.' ?>
            <a href="<?= $this->e($this->url($openRequest->path())) ?>">Read request <?= $this->e((string) $openRequest->id) ?></a>
        </p>
    <?php elseif ($requestTarget !== null): ?>
        <h3>The next stage: <?= $this->e($requestTarget->label()) ?></h3>
        <p class="muted">
            <?= $this->e($requestTarget->meaning()) ?> It is reached by a request, which any member can make
            and a Moderator or Admin decides.
        </p>
        <?php if ($signedIn): ?>
            <p><a class="btn btn--outline" href="<?= $this->e($this->url($plant->path() . '/requests/new')) ?>">Ask for <?= $this->e($requestTarget->label()) ?></a></p>
        <?php else: ?>
            <p class="muted">Sign in to ask for it.</p>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($pastRequests !== []): ?>
        <h3>Earlier requests</h3>
        <?= $this->partial('partials/request-table', ['requests' => $pastRequests]) ?>
    <?php endif; ?>

    <?php if ($stageTargets !== []): ?>
        <?php $only = count($stageTargets) === 1 ? $stageTargets[0] : null; ?>
        <h3>Change the stage</h3>
        <dl class="facts">
            <?php foreach ($stageTargets as $target): ?>
                <dt><?= $this->e($target->label()) ?></dt>
                <dd class="muted"><?= $this->e($target->meaning()) ?></dd>
            <?php endforeach; ?>
        </dl>
        <form method="post" action="<?= $this->e($this->url($plant->path() . '/stage')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <?php if ($only !== null): ?>
                <input type="hidden" name="stage" value="<?= $this->e($only->value) ?>">
            <?php else: ?>
                <div class="form-field">
                    <label for="field-stage">Move to</label>
                    <select name="stage" id="field-stage" required>
                        <option value="">Choose a stage</option>
                        <?php foreach ($stageTargets as $target): ?>
                            <option value="<?= $this->e($target->value) ?>">
                                <?= $this->e($target->label()) ?><?= $target->rank() < $plant->stage->rank() ? ' (set back)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <?= $this->partial('partials/form-field', [
                'name' => 'note', 'label' => 'Note (required)', 'required' => true,
                'maxlength' => PlantStageService::NOTE_MAX,
                'help' => 'Why the stage is changing, for example "darkest veining in the batch". It is kept in the stage history'
                    . ($needsReason ? ' and is your reason for changing someone else\'s record.' : '.'),
            ]) ?>
            <button type="submit" class="btn">
                <?= $only === null ? 'Change the stage' : ($only->rank() > $plant->stage->rank() ? 'Mark as ' . $this->e($only->label()) : 'Set back to ' . $this->e($only->label())) ?>
            </button>
        </form>
    <?php endif; ?>
</section>
