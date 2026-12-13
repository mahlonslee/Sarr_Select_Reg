<?php
/**
 * My requests: the requests for a higher stage the signed-in member made,
 * newest first, and what became of each (D93). The site sends no email, so
 * this page and the plant's own page are where a decision is read.
 *
 * @var \SarrSelectReg\Core\View                 $this
 * @var list<\SarrSelectReg\Stages\StageRequest> $requests   this page of the member's requests, newest first
 * @var \SarrSelectReg\Core\Pagination           $pagination
 */
?>
<h1>My requests</h1>
<p class="muted">
    The requests you made for a plant to reach a higher stage, any suggestions you made about an ICPS
    designation, and how each was decided. To ask for a stage, open a plant that is a Select or a Cultivar and
    choose "Ask for …" in its Stage card.
</p>

<section class="card">
    <?php if ($requests === []): ?>
        <p class="muted">You have not made a request yet.</p>
    <?php else: ?>
        <?= $this->partial('partials/request-table', ['requests' => $requests, 'showPlant' => true, 'showBy' => false]) ?>
        <?= $this->partial('partials/pagination', ['pagination' => $pagination, 'path' => '/my/requests', 'query' => []]) ?>
    <?php endif; ?>
</section>
