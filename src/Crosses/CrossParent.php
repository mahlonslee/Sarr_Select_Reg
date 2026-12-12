<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Photos\Photo;
use SarrSelectReg\Plants\Plant;

/**
 * One parent of a Directional Cross as the cross pages show it: its typed
 * name, the plant record it is linked to, that plant's thumbnail, and
 * whether the viewer may create a record for it. Made by CrossParentReader;
 * drawn by templates/partials/cross-parents.php.
 */
final class CrossParent
{
    /**
     * @param string     $side      'pod' or 'pollen', as the parent-link forms name them
     * @param string     $name      the parent as shown: its typed name, or "Self" on a self's pollen side
     * @param bool       $isSelf    the pollen side of a self, which has no parent of its own (D98)
     * @param Plant|null $plant     the plant record the parent is linked to; a removed one is kept (D35)
     * @param Photo|null $photo     that plant's main photo, only one every visitor may see (D48)
     * @param bool       $mayCreate the viewer may create the parent's record from the cross (D173)
     */
    public function __construct(
        public readonly string $side,
        public readonly string $name,
        public readonly bool $isSelf,
        public readonly ?Plant $plant,
        public readonly ?Photo $photo,
        public readonly bool $mayCreate
    ) {
    }

    /** The label of the parent's row: "Pod parent (seed)" or "Pollen parent". */
    public function label(): string
    {
        return $this->side === 'pod' ? 'Pod parent (seed)' : 'Pollen parent';
    }
}
