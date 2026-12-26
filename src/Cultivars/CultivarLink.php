<?php

declare(strict_types=1);

namespace SarrSelectReg\Cultivars;

/**
 * How a plant belongs to a cultivar (plants.cultivar_link, D246).
 *
 * The two say different things: "this is 'Adrian Slack'" and "this was
 * received as 'Adrian Slack'".
 */
enum CultivarLink: string
{
    /** Received under the cultivar's name, or once its plant and since moved below Cultivar. Any number of plants. */
    case Labelled = 'labelled';

    /** The plant is the cultivar: one plant, at Cultivar or above. */
    case Confirmed = 'confirmed';

    /** The words in front of the name on a plant's page: "Labelled as 'Bris'". */
    public function label(): string
    {
        return match ($this) {
            self::Labelled  => 'Labelled as',
            self::Confirmed => 'Confirmed as',
        };
    }
}
