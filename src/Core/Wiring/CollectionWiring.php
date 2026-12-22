<?php

declare(strict_types=1);

namespace SarrSelectReg\Core\Wiring;

use SarrSelectReg\Collections\GrowerCopyCloneService;
use SarrSelectReg\Collections\GrowerCopyDetails;
use SarrSelectReg\Collections\GrowerCopyMerger;
use SarrSelectReg\Collections\GrowerCopyReader;
use SarrSelectReg\Collections\GrowerCopyRepository;
use SarrSelectReg\Collections\GrowerCopyService;
use SarrSelectReg\Collections\LaterReceiptRepository;
use SarrSelectReg\Collections\LaterReceiptService;
use SarrSelectReg\Collections\ReceivedAs;
use SarrSelectReg\Growers\GrowerReader;
use SarrSelectReg\Growers\GrowerRepository;

/**
 * The wiring of collections: grower copies (who grows which plant), their
 * clones and later receipts, and the Growers pages that list them.
 *
 * Part of Core\App, which uses this trait; it is not used anywhere else.
 * `$this` is always the App, so these methods call its other factories
 * (db(), users(), changeLog(), and those of the other traits in this folder).
 */
trait CollectionWiring
{
    /** Kept for the whole request: see receivedAs(). */
    private ?ReceivedAs $receivedAs = null;

    /** What the Growers list and a grower's own page show, and who is listed (D149, D151, D153). */
    public function growerReader(): GrowerReader
    {
        return new GrowerReader(new GrowerRepository($this->db()), $this->growerCopyRepository());
    }

    public function growerCopyRepository(): GrowerCopyRepository
    {
        return new GrowerCopyRepository($this->db());
    }

    public function growerCopyService(): GrowerCopyService
    {
        return new GrowerCopyService(
            $this->db(),
            $this->growerCopyRepository(),
            $this->plantRepository(),
            $this->fieldValueService(),
            $this->changeLog(),
            $this->growerCopyReader(),
            $this->growerCopyDetails(),
            $this->laterReceiptRepository()
        );
    }

    /** Who may change a copy, who holds a plant, and who reads a source (D159): what the pages ask. */
    public function growerCopyReader(): GrowerCopyReader
    {
        return new GrowerCopyReader($this->growerCopyRepository(), $this->laterReceiptRepository(), $this->users());
    }

    /** What a merge of two plants does with their collection records (D211). */
    public function growerCopyMerger(): GrowerCopyMerger
    {
        return new GrowerCopyMerger(
            $this->growerCopyRepository(),
            $this->laterReceiptRepository(),
            $this->reportRepository(),
            $this->photoRepository(),
            $this->fieldValueService(),
            $this->changeLog()
        );
    }

    /** The checks of a copy's form values, shared by the copy and its later receipts. */
    public function growerCopyDetails(): GrowerCopyDetails
    {
        return new GrowerCopyDetails($this->users(), $this->fieldValueService(), $this->receivedAs());
    }

    public function growerCopyCloneService(): GrowerCopyCloneService
    {
        return new GrowerCopyCloneService(
            $this->db(),
            $this->growerCopyRepository(),
            $this->growerCopyService(),
            $this->changeLog()
        );
    }

    public function laterReceiptRepository(): LaterReceiptRepository
    {
        return new LaterReceiptRepository($this->db());
    }

    public function laterReceiptService(): LaterReceiptService
    {
        return new LaterReceiptService(
            $this->db(),
            $this->growerCopyRepository(),
            $this->laterReceiptRepository(),
            $this->growerCopyService(),
            $this->growerCopyDetails(),
            $this->changeLog(),
            $this->receivedAs(),
            $this->users()
        );
    }

    /** The choices of "Received as" (an Admin list), read once a request. */
    public function receivedAs(): ReceivedAs
    {
        return $this->receivedAs ??= new ReceivedAs($this->optionListRepository());
    }
}
