<?php
/**
 * The foot of a Plant, Directional Cross, Seed Cross or Growout page: the
 * "Suggest a correction" link for a member who may not edit the record
 * (D162 (1a)), and the open suggestions this person may see: all of them for
 * the record's creator, Moderators and Admins, a suggester's own otherwise
 * (D162 (4a)). Nothing for a visitor.
 *
 * @var \SarrSelectReg\Core\View                                                                         $this
 * @var \SarrSelectReg\Corrections\CorrectionTarget                                                      $target
 * @var int                                                                                              $id    the record's row id
 * @var array{canSuggest: bool, open: list<\SarrSelectReg\Corrections\CorrectionSuggestion>, seesAll: bool} $link  CorrectionReader::linkFor()
 */
if (!$link['canSuggest'] && $link['open'] === []) {
    return;
}
$count = count($link['open']);
?>
<div class="correction-link muted small">
    <?php if ($count > 0): ?>
        <p>
            <?= $link['seesAll']
                ? $this->e($count . ' suggested ' . ($count === 1 ? 'correction waits' : 'corrections wait') . ' for a decision:')
                : $this->e('Your open ' . ($count === 1 ? 'suggestion' : 'suggestions') . ' about this record:') ?>
            <?php foreach ($link['open'] as $i => $suggestion): ?>
                <?= $i > 0 ? '·' : '' ?>
                <a href="<?= $this->e($this->url($suggestion->path())) ?>"><?= $this->e($suggestion->fieldLabel) ?> (suggestion <?= $this->e((string) $suggestion->id) ?>)</a>
            <?php endforeach; ?>
        </p>
    <?php endif; ?>
    <?php if ($link['canSuggest']): ?>
        <p>
            Something wrong here?
            <a href="<?= $this->e($this->url('/corrections/new', ['kind' => $target->slug(), 'id' => $id])) ?>">Suggest a correction</a>
        </p>
    <?php endif; ?>
</div>
