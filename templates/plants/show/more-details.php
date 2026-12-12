<?php
/**
 * The "More details" card of a plant's page: every custom field whose section
 * heading is not the title of another card, grouped under its own heading as
 * on every other record page. Not drawn at all when there is nothing in it.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var list<array{section: ?string, label: string, value: string, is_public: bool}> $rows the remaining custom fields (Plants\PlantCards)
 */
if ($rows === []) {
    return;
}
?>
<section class="card">
    <h2>More details</h2>
    <?= $this->partial('partials/custom-fields-display', ['rows' => $rows]) ?>
</section>
