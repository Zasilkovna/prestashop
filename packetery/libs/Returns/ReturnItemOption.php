<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Returns;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * One order line offered in the customer return form; a line with no returnable quantity is shown but cannot be selected.
 * `claimedQuantity` is what earlier created or pending returns of the order already cover.
 */
class ReturnItemOption
{
    /** @var int */
    private $orderDetailId;

    /** @var string */
    private $name;

    /** @var int */
    private $orderedQuantity;

    /** @var int */
    private $returnableQuantity;

    /** @var int */
    private $claimedQuantity;

    /** @var float */
    private $unitValue;

    /** @var float */
    private $unitWeight;

    public function __construct(
        int $orderDetailId,
        string $name,
        int $orderedQuantity,
        int $returnableQuantity,
        int $claimedQuantity,
        float $unitValue,
        float $unitWeight
    ) {
        $this->orderDetailId = $orderDetailId;
        $this->name = $name;
        $this->orderedQuantity = $orderedQuantity;
        $this->returnableQuantity = $returnableQuantity;
        $this->claimedQuantity = $claimedQuantity;
        $this->unitValue = $unitValue;
        $this->unitWeight = $unitWeight;
    }

    public function getOrderDetailId(): int
    {
        return $this->orderDetailId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getOrderedQuantity(): int
    {
        return $this->orderedQuantity;
    }

    public function getReturnableQuantity(): int
    {
        return $this->returnableQuantity;
    }

    public function isAlreadyReturned(): bool
    {
        return $this->claimedQuantity >= $this->orderedQuantity;
    }

    public function getUnitValue(): float
    {
        return $this->unitValue;
    }

    public function getUnitWeight(): float
    {
        return $this->unitWeight;
    }

    public function isReturnable(): bool
    {
        return $this->returnableQuantity > 0;
    }
}
