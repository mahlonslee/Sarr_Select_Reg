<?php
/**
 * The "Reason for the change" box a Moderator or Admin fills in when changing
 * a record that belongs to someone else (D57, D61). Draws nothing for the
 * record's own member. Put it inside the form, just above its buttons.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var bool        $needed  true when the viewer must give a reason (Audit\ModeratorReason::isNeeded())
 * @var string      $value   optional: what was typed
 * @var string|null $error   optional: message shown under the box
 * @var string|null $id      optional: element id when the box appears more than once on a page
 */

use SarrSelectReg\Audit\ModeratorReason;

$value ??= '';
$error ??= null;
$id ??= null;

if (!$needed) {
    return;
}
?>
<?= $this->partial('partials/form-field', [
    'name' => 'reason', 'id' => $id, 'label' => 'Reason for the change (required)', 'value' => $value,
    'help' => 'You are changing someone else\'s record. The reason is kept in the change log.',
    'error' => $error, 'required' => true, 'maxlength' => ModeratorReason::MAX,
]) ?>
