<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

/**
 * A later receipt to add to a row's collection record (Collections\
 * LaterReceiptService): a second arrival of the same plant, with its own
 * source, number and date. Step 2 of the import plan uses it only for the
 * source "Multiples" of row 228; step 3 uses it for rows of one name joined
 * into one plant.
 */
final class PlannedReceipt
{
    /**
     * @param string|null $received 'Y-m-d', or null when there is no usable date
     */
    public function __construct(
        public readonly string $source,
        public readonly ?int $numberReceived,
        public readonly ?string $received
    ) {
    }
}
