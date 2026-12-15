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

class ReturnItemOptionsProvider
{
    /** @var ReturnEligibility */
    private $returnEligibility;
    /** @var ReturnItemRepository */
    private $returnItemRepository;

    public function __construct(ReturnEligibility $returnEligibility, ReturnItemRepository $returnItemRepository)
    {
        $this->returnEligibility = $returnEligibility;
        $this->returnItemRepository = $returnItemRepository;
    }

    /**
     * @return ReturnItemOption[]
     *
     * @throws \Packetery\Exceptions\DatabaseException
     */
    public function getOptions(int $orderId, ReturnSettings $settings, ReturnOrderContext $context): array
    {
        return $this->buildOptions(
            $settings,
            $context,
            $this->returnItemRepository->getClaimedQuantities($orderId),
            $this->returnItemRepository->hasClaimedWholeOrder($orderId)
        );
    }

    /**
     * @param array<int, int> $claimedQuantities quantities claimed by earlier returns, keyed by id_order_detail
     *
     * @return ReturnItemOption[]
     */
    public function buildOptions(
        ReturnSettings $settings,
        ReturnOrderContext $context,
        array $claimedQuantities,
        bool $wholeOrderClaimed
    ): array {
        $options = [];
        foreach ($context->getItems() as $item) {
            $claimedQuantity = $wholeOrderClaimed ? $item->getQuantity() : ($claimedQuantities[$item->getOrderDetailId()] ?? 0);
            $returnableQuantity = 0;
            if ($this->returnEligibility->isItemReturnable($settings, $item)) {
                $returnableQuantity = max(0, $item->getQuantity() - $claimedQuantity);
            }
            $options[] = new ReturnItemOption(
                $item->getOrderDetailId(),
                $item->getName(),
                $item->getQuantity(),
                $returnableQuantity,
                $claimedQuantity,
                $item->getValue(),
                $item->getWeight()
            );
        }

        return $options;
    }
}
