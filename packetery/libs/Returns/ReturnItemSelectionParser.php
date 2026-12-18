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
 * Validates the item quantities posted from the customer return form against the offered order lines.
 */
class ReturnItemSelectionParser
{
    /**
     * @param ReturnItemOption[] $options
     * @param mixed $postedQuantities quantities keyed by id_order_detail, as posted
     *
     * @return array<int, int>|null selected quantities keyed by id_order_detail (empty when nothing is selected),
     *                              null when the input does not match the offered lines
     */
    public function parse(array $options, $postedQuantities): ?array
    {
        if (!is_array($postedQuantities)) {
            return null;
        }

        $returnableQuantities = [];
        foreach ($options as $option) {
            if ($option->isReturnable()) {
                $returnableQuantities[$option->getOrderDetailId()] = $option->getReturnableQuantity();
            }
        }

        $selection = [];
        foreach ($postedQuantities as $orderDetailId => $quantity) {
            if (!isset($returnableQuantities[$orderDetailId]) || !is_string($quantity) || !ctype_digit($quantity)) {
                return null;
            }

            $quantity = (int) $quantity;
            if ($quantity > $returnableQuantities[$orderDetailId]) {
                return null;
            }

            if ($quantity > 0) {
                $selection[(int) $orderDetailId] = $quantity;
            }
        }

        return $selection;
    }
}
