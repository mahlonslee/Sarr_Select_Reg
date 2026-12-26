<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/** What the site knows about one parent on the Pedigree page (D236). */
enum PedigreeState
{
    /** Its plant record is linked, and this is where the page writes it out. */
    case Linked;

    /** Its plant record is linked, and the page writes it out further up. */
    case ShownAbove;

    /** The same, further down: the plant is a closer ancestor there. */
    case ShownBelow;

    /** Its plant record was linked and has since been removed. */
    case Removed;

    /** Only a name was typed. */
    case NameOnly;

    /** What was typed stands for no one plant: "OP", "unknown". */
    case NoOnePlant;
}
