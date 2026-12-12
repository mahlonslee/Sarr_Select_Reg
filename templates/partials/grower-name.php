<?php
/**
 * A member's name, as a link to their own page (/growers/<number>) when they
 * are on the Growers list, and as plain text otherwise.
 *
 * Use it wherever a page names a member as the one who added, grows, holds,
 * wrote or photographed something. Give it a name only where the page may
 * show that name: a holding that hides its name is drawn without this
 * partial, so nothing links it to its holder.
 *
 * Its output has no line break around it, so it can stand in a sentence:
 *     <?= $this->partial('partials/grower-name', ['id' => $x->createdBy, 'name' => $x->createdByName]) ?>, <?= ... ?>
 *
 * @var \SarrSelectReg\Core\View                     $this
 * @var int|null                                     $id          the member's number (users.id); null for a typed name, never a link
 * @var string                                       $name        the name to show
 * @var \SarrSelectReg\Growers\GrowerLinks|null      $growerLinks shared with every template by Core\App::view()
 */
$growerLinks ??= null;
$path = $id !== null && $growerLinks !== null ? $growerLinks->pathFor($id) : null;

echo $path !== null
    ? '<a href="' . $this->e($this->url($path)) . '">' . $this->e($name) . '</a>'
    : $this->e($name);
