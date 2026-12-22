<?php
/**
 * About page: what the registry is for, its stages, how its records fit
 * together, how a plant moves up, how plants are classified, how to join,
 * what is public, and who runs the site.
 *
 * The wording follows the owner's project text (CLAUDE.md) and the owner
 * decisions in docs/DECISIONS.md; the decision behind each part is named in
 * a comment beside it, so a changed rule can be found here. The numbers are
 * settings an Admin can change (Admin > Settings), so they are given by the
 * controller and never typed into this file.
 *
 * "Who runs the registry" is the owner's own text and lives in its own
 * file, templates/pages/about-who-runs.php.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var array{collections: int, reportGrowers: int, photos: int} $guidelines the guidelines for a Cultivar
 * @var \SarrSelectReg\Stages\ApprovalRule $approval    who approves a Registered Cultivar
 * @var bool                               $accountsWait true while a new account waits for an Admin's approval
 * @var \SarrSelectReg\Plants\ClassificationGuide $classification the species, their varieties and traits, from the lists (D196)
 * @var \SarrSelectReg\Plants\ClassificationNames $otherNames what others call them, and who says so (D228)
 */

use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\PlantTrait;
use SarrSelectReg\Plants\ClassificationNames;
use SarrSelectReg\Plants\Variety;

/** "1 collection", "3 collections": a number with its word, in the singular for one. */
$count = static fn (int $number, string $one, string $many): string => $number . ' ' . ($number === 1 ? $one : $many);
?>
<h1>About the registry</h1>

<section class="card">
    <h2>What this is for</h2>
    <p>
        Growers use this site to track, document and progress <em>Sarracenia</em> plants through
        the whole selection process, from a cross to a Registered Cultivar, with community review
        along the way.
    </p>
    <p>
        Anyone can read the records. Growers with an account add their own crosses, plants,
        grow reports and photos.
    </p>
</section>

<?php /* D174: the stages come first, then how the records fit together. */ ?>
<section class="card">
    <h2>Stages</h2>
    <p>Every plant with its own record is at one of five stages, and moves up one stage at a time.</p>
    <ol class="stage-list">
        <li><span class="stage-pill stage-pill--1">Individual Plant Record</span>
            a uniquely identified plant.</li>
        <li><span class="stage-pill stage-pill--2">Candidate</span>
            noticed for some reason and worth following up.</li>
        <li><span class="stage-pill stage-pill--3">Select</span>
            the grower-level goal, ideally backed up in another grower's collection.</li>
        <li><span class="stage-pill stage-pill--4">Cultivar</span>
            more widespread and documented in several growers' conditions and climates.</li>
        <li><span class="stage-pill stage-pill--5">Registered Cultivar</span>
            exemplary, popular, in demand and present in many collections, with strong documentation.
            ICPS Registered Cultivars are labelled as such and are included here.</li>
    </ol>
    <p>
        From Cultivar upward the clone name is written in single quotation marks, as in 'Royal Ruby'. A plant
        registered on this site has the label <span class="registration-label">Registered here</span>, and one
        registered with the International Carnivorous Plant Society also has the label
        <span class="registration-label">ICPS</span>.
    </p>
</section>

<section class="card">
    <h2>How records fit together</h2>
    <?php /* D174: the group levels have pills of their own colours, never stage colours. */ ?>
    <ol class="group-levels">
        <li><span class="group-pill group-pill--1">Directional Cross</span></li>
        <li><span class="group-pill group-pill--2">Seed Cross</span></li>
        <li><span class="group-pill group-pill--3">Growout</span></li>
        <li><span class="stage-pill stage-pill--1">Individual Plant Record</span></li>
    </ol>
    <p>
        Before a plant has a record of its own, it belongs to three group levels. A group holds many
        seeds, seedlings and plants that have no record each. When a grower picks one plant out of a
        Growout and gives it its own ID, it becomes an Individual Plant Record, the first of the
        stages above, and stays linked to the Growout, Seed Cross and Directional Cross it came from.
        A plant can also be entered directly, with its parents named or without them.
    </p>
    <dl class="facts">
        <dt><span class="group-pill group-pill--1">Directional Cross</span></dt>
        <dd>The same pod parent clone crossed with the same pollen parent clone, in that direction,
            made by anyone. A × B and B × A are separate Directional Crosses, linked as reciprocals.</dd>

        <dt><span class="group-pill group-pill--2">Seed Cross</span></dt>
        <dd>One person's specific cross. If someone makes the same cross in 2025 and again in 2026,
            those are two Seed Crosses under the same Directional Cross.</dd>

        <dt><span class="group-pill group-pill--3">Growout</span></dt>
        <dd>One grower's stratification and germination of seed from a Seed Cross. Many growouts can
            come from one Seed Cross.</dd>

        <dt><span class="stage-pill stage-pill--1">Individual Plant Record</span></dt>
        <dd>A single, unique plant with its own permanent ID (SARR-…). This is where the stages begin.</dd>
    </dl>
</section>

<section class="card">
    <h2>How a plant moves up</h2>
    <p>A plant takes the stages one at a time, and every change stays in its stage history.</p>
    <dl class="facts">
        <?php /* D26, D79: the grower's own stages, each with a note, no review. */ ?>
        <dt>Candidate and Select</dt>
        <dd>The grower who added the plant makes it a Candidate, and later a Select, and writes a
            note saying why. Nobody reviews these two steps.</dd>

        <?php /* D104 (asked for from Select), D83 (who decides), D105 (the name), D84 (the guidelines). */ ?>
        <dt>Cultivar</dt>
        <dd>
            Any member can ask for a Select to become a Cultivar, and gives a reason. One Moderator
            or Admin, who is neither the person asking nor the person who added the plant, approves
            or declines the request with a note. The plant needs a clone name that no
            other Cultivar or Registered Cultivar has, whatever the rest of the name.
            The reviewer looks at what is on record, with three guidelines beside it:
            held in at least <?= $this->e($count($guidelines['collections'], 'collection', 'collections')) ?>,
            public grow reports from at least <?= $this->e($count($guidelines['reportGrowers'], 'grower', 'growers')) ?>,
            and at least <?= $this->e($count($guidelines['photos'], 'public photo', 'public photos')) ?>.
            They are guidelines and stop nothing: the reviewer decides.
        </dd>

        <?php /* D104 (asked for from Cultivar), D86 (who approves; the numbers are a setting). */ ?>
        <dt>Registered Cultivar</dt>
        <dd>
            Asked for in the same way, for a plant that is already a Cultivar. It is approved by
            <?php if ($approval->moderatorApprovals === 2): ?>
                two different Moderators (the first approves, a second confirms)<?php
            else: ?>
                one Moderator<?php
            endif; ?><?= $approval->adminAlone ? ', or by one Admin' : '' ?>.
            Nobody approves a request they made, or one for a plant they added.
        </dd>

        <?php /* D90: requests and decisions are open to everyone. */ ?>
        <dt>Requests are open</dt>
        <dd>Everyone can read a request and its decision on the plant's page: who asked, their
            reason, who decided, and the note.</dd>

        <?php /* D80 (placed directly), D89 (moved down). */ ?>
        <dt>Set by a Moderator or Admin</dt>
        <dd>A long-established clone that is already a cultivar when it is entered can be placed at
            its stage directly by a Moderator or Admin, who gives a reason. A plant can also be
            moved down a stage, with a reason.</dd>

        <?php /* D246 to D249: a record for each cultivar name; labelled is not confirmed. */ ?>
        <dt>The cultivar's own record</dt>
        <dd>Each cultivar name has one record on the <a href="<?= $this->e($this->url('/cultivars')) ?>">Cultivars</a> page, with an ID of its own (CV-…).
            One plant is confirmed as the cultivar, because a cultivar here is one clone. Any number of
            plants can be labelled as it: they were received under that name. A seedling of a cultivar does
            not take its name.</dd>

        <?php /* D100: only an Admin sets the ICPS designation; Moderators suggest. */ ?>
        <dt>ICPS Registered Cultivars</dt>
        <dd>A cultivar registered with the International Carnivorous Plant Society is labelled
            “ICPS” here and counts as a Registered Cultivar. An Admin sets that label; a Moderator
            can suggest it.</dd>
    </dl>
</section>

<?php /* D196: the classification (D193), read from the lists; the counts are on /classification (D194). */ ?>
<section class="card">
    <h2>How plants are classified</h2>
    <p>Beside its stage, every plant has a place in the classification, from the widest level to the narrowest:</p>
    <ol class="classification-levels">
        <li>All plants</li>
        <li>
            <?php foreach (HybridClass::cases() as $i => $class): ?><?= $i > 0 ? ' / ' : '' ?><span class="class-pill"><?= $this->e($class->label()) ?></span><?php endforeach; ?>
        </li>
        <li>species</li>
        <li>var.</li>
        <li><span class="trait-pill">traits</span></li>
    </ol>
    <dl class="facts">
        <dt>Class</dt>
        <dd>The grower says whether the plant is a Pure Species, a Two-species hybrid, or a
            Complex Hybrid of three or more.</dd>

        <dt>Species</dt>
        <dd>The species in the plant's makeup, each with its share. A hybrid has more than one.</dd>

        <dt>Variety</dt>
        <dd>Recorded on each species of the makeup and written after it, as in “Purpurea var. Venosa”.
            A hybrid can hold two varieties of one species.</dd>

        <dt>Traits</dt>
        <dd>The last level, and not a branch: a plant may show or carry several traits, or none.
            Each trait is listed for the species it is known in so far, as below.</dd>
    </dl>

    <h3>The species, their varieties and their traits</h3>
    <dl class="facts facts--compact">
        <?php foreach ($classification->species as $entry): ?>
            <dt><?= $this->e($entry['species']->name) ?></dt>
            <dd>
                <?php if ($entry['varieties'] === []): ?>
                    No varieties listed.
                <?php else: ?>
                    Varieties: <?= $this->e(implode(', ', array_map(static fn (Variety $variety): string => $variety->name, $entry['varieties']))) ?>.
                <?php endif; ?>
                <?php foreach ($otherNames->ofSpecies($entry['species']->id) as $meaning => $names): ?>
                    <br><?= $this->e($meaning) ?> is also called <?= $this->e(ClassificationNames::inWords($names)) ?>.
                <?php endforeach; ?>
                <br>
                <?php if ($entry['traits'] === []): ?>
                    No traits currently listed.
                <?php else: ?>
                    Traits currently listed: <?= $this->partial('plants/trait-pills', ['pills' => array_map(
                        static fn (PlantTrait $trait): array => ['short' => $trait->shortName(), 'full' => $trait->name],
                        $entry['traits']
                    )]) ?>
                <?php endif; ?>
            </dd>
        <?php endforeach; ?>
    </dl>
    <?php if ($otherNames->hybrids() !== []): ?>
        <h3>Named hybrids</h3>
        <p>Botanists have given some hybrids of two species a name. The name covers every hybrid of the two, whichever was the pod parent.</p>
        <dl class="facts facts--compact">
            <?php foreach ($otherNames->hybrids() as $meaning => $names): ?>
                <dt><?= $this->e($meaning) ?></dt>
                <dd><?= $this->e(ClassificationNames::inWords($names)) ?></dd>
            <?php endforeach; ?>
        </dl>
    <?php endif; ?>
    <?php /* D197: what each pill stands for, as a phone shows no hover title. */ ?>
    <?= $this->partial('plants/trait-key', ['lead' => 'The trait pills stand for:', 'traits' => $classification->traits]) ?>
    <?php if ($classification->waccamawDwarf !== null && $classification->waccamawDwarf->description !== null): ?>
        <p>
            <strong><?= $this->e($classification->waccamawDwarf->name) ?>:</strong>
            <?= $this->e($classification->waccamawDwarf->description) ?>
        </p>
    <?php endif; ?>
    <p>
        <a href="<?= $this->e($this->url('/classification')) ?>">Browse by classification</a> shows how many
        plants stand at each level, and lists them.
    </p>
</section>

<section class="card">
    <h2>How to join</h2>
    <p>
        Reading the registry needs no account. To add records,
        <a href="<?= $this->e($this->url('/register')) ?>">create an account</a>
        with a name, an email address and a password.
        <?php /* D147: whether a new account waits is a setting. */ ?>
        <?php if ($accountsWait): ?>
            A site Admin looks at each new account before it can be used, so you will not be signed
            in straight away.
        <?php else: ?>
            You are signed in at once.
        <?php endif; ?>
    </p>
    <p>
        Every new member is a Grower. An Admin can make a member a Moderator, who reviews requests.
    </p>
</section>

<section class="card">
    <h2>What is public and what is private</h2>
    <dl class="facts">
        <dt>Always public</dt>
        <dd>Every cross, Growout and plant record, and the name of the member who added it; requests
            for a higher stage and their decisions; and how many collections hold a plant.</dd>

        <?php /* D40 (a holder's name), D44 and D58 (reports and photos), D151 (location, zone, the Growers list). */ ?>
        <dt>Your choice</dt>
        <dd>
            <ul>
                <li>Your name as a holder of a plant is shown unless you turn it off for that plant.</li>
                <li>A note or grow report is public, private (read by you, Moderators and Admins)
                    or a draft (read by you alone).</li>
                <li>A photo is public unless you mark it private; a private photo is seen by you,
                    Moderators and Admins.</li>
                <li>Where you grow, and your growing zone, are shown only if you choose to show them.</li>
                <li>You are on the <a href="<?= $this->e($this->url('/growers')) ?>">Growers</a> list once
                    something public is under your name, unless you turn that off on My account.</li>
            </ul>
        </dd>

        <dt>Never public</dt>
        <dd>Your password, and your email address: no page of the site shows it, except the list of
            accounts that only the site's Admins can open.</dd>

        <dt>Kept on record</dt>
        <dd>Records are not deleted: a plant record that is removed or merged keeps its ID, so its
            history and its links survive. Changes to shared records are logged.</dd>
    </dl>
    <?php /* D186: the full page. */ ?>
    <p>
        The <a href="<?= $this->e($this->url('/privacy')) ?>">Privacy</a> page says what the site
        keeps about you, for how long, and how to close your account.
    </p>
</section>

<section class="card">
    <h2>Who runs the registry</h2>
    <?= $this->partial('pages/about-who-runs') ?>
</section>
