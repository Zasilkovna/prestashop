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
 * Pure logic deciding whether a delivered order may be returned by the customer
 * under the e-shop's configured restrictions. No PrestaShop objects — fully
 * unit-testable. Data is supplied via value objects.
 *
 * Customer return: a non-returnable item does not block the rest of the order, the order is returnable
 * while at least one item is, and the value/weight caps apply to the selection (isSelectionWithinCaps()).
 * Whole-order return created by the e-shop: one excluded item blocks it and the caps apply to the order totals.
 */
class ReturnEligibility
{
    public function evaluate(ReturnSettings $settings, ReturnOrderContext $context): bool
    {
        if (!$settings->isEnabled() || !$this->passesOrderLevelGates($settings, $context)) {
            return false;
        }

        return $this->passesItemConstraints($settings, $context);
    }

    public function evaluateWholeOrder(ReturnSettings $settings, ReturnOrderContext $context): bool
    {
        if (!$settings->isEnabled() || !$this->passesOrderLevelGates($settings, $context)) {
            return false;
        }

        $totalValue = 0.0;
        $totalWeight = 0.0;
        foreach ($context->getItems() as $item) {
            if ($this->isExcluded($settings, $item)) {
                return false;
            }
            $totalValue += $item->getValue() * $item->getQuantity();
            $totalWeight += $item->getWeight() * $item->getQuantity();
        }

        return $this->isWithinCaps($settings, $totalValue, $totalWeight);
    }

    private function passesOrderLevelGates(ReturnSettings $settings, ReturnOrderContext $context): bool
    {
        if (!$context->isCustomerRegistered() && !$settings->allowsUnregistered()) {
            return false;
        }
        if (!$this->isWithinWindow($settings, $context)) {
            return false;
        }
        if (!$this->isCountryAllowed($settings, $context)) {
            return false;
        }
        if (!$this->isCustomerGroupAllowed($settings, $context)) {
            return false;
        }

        return $this->isCarrierAllowed($settings, $context);
    }

    private function isWithinWindow(ReturnSettings $settings, ReturnOrderContext $context): bool
    {
        $daysSinceDelivery = $context->getDaysSinceDelivery();
        // The window is counted from the order's delivered-state date; an unknown date does not block.
        if ($daysSinceDelivery === null) {
            return true;
        }

        return $daysSinceDelivery <= $settings->getWindowDays();
    }

    private function isCountryAllowed(ReturnSettings $settings, ReturnOrderContext $context): bool
    {
        $countryIso = $context->getDeliveryCountryIso();
        if ($countryIso === null || $countryIso === '') {
            return false;
        }

        return in_array(strtoupper($countryIso), $this->toUpper($settings->getAllowedCountryIsos()), true);
    }

    private function isCustomerGroupAllowed(ReturnSettings $settings, ReturnOrderContext $context): bool
    {
        $allowedGroupIds = $settings->getAllowedCustomerGroupIds();
        if ($allowedGroupIds === []) {
            return true;
        }

        return array_intersect($context->getCustomerGroupIds(), $allowedGroupIds) !== [];
    }

    private function isCarrierAllowed(ReturnSettings $settings, ReturnOrderContext $context): bool
    {
        $allowedCarrierReferences = $settings->getAllowedCarrierReferences();
        if ($allowedCarrierReferences === []) {
            return true;
        }

        return $context->getCarrierReference() !== null
            && in_array($context->getCarrierReference(), $allowedCarrierReferences, true);
    }

    /**
     * An item is not returnable when it is excluded (category / virtual) or a single unit alone exceeds the value/weight cap.
     */
    public function isItemReturnable(ReturnSettings $settings, ReturnOrderItem $item): bool
    {
        return !$this->isExcluded($settings, $item) && $this->isWithinCaps($settings, $item->getValue(), $item->getWeight());
    }

    private function isExcluded(ReturnSettings $settings, ReturnOrderItem $item): bool
    {
        return ($settings->excludesVirtual() && $item->isVirtual())
            || array_intersect($item->getCategoryIds(), $settings->getExcludedCategoryIds()) !== [];
    }

    /**
     * @param ReturnItemOption[] $options
     * @param array<int, int> $selection quantities keyed by id_order_detail
     */
    public function isSelectionWithinCaps(ReturnSettings $settings, array $options, array $selection): bool
    {
        $totalValue = 0.0;
        $totalWeight = 0.0;
        foreach ($options as $option) {
            $quantity = $selection[$option->getOrderDetailId()] ?? 0;
            $totalValue += $option->getUnitValue() * $quantity;
            $totalWeight += $option->getUnitWeight() * $quantity;
        }

        return $this->isWithinCaps($settings, $totalValue, $totalWeight);
    }

    private function passesItemConstraints(ReturnSettings $settings, ReturnOrderContext $context): bool
    {
        foreach ($context->getItems() as $item) {
            if ($this->isItemReturnable($settings, $item)) {
                return true;
            }
        }

        return false;
    }

    private function isWithinCaps(ReturnSettings $settings, float $value, float $weight): bool
    {
        $maxValue = $settings->getMaxItemValue();
        if ($maxValue !== null && $value > $maxValue) {
            return false;
        }

        $maxWeight = $settings->getMaxItemWeight();

        return $maxWeight === null || $weight <= $maxWeight;
    }

    /**
     * @param string[] $isoCodes
     *
     * @return string[]
     */
    private function toUpper(array $isoCodes): array
    {
        return array_map('strtoupper', $isoCodes);
    }
}
