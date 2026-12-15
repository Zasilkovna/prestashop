<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Tests\Unit\Returns;

use Packetery\Returns\ReturnEligibility;
use Packetery\Returns\ReturnItemOption;
use Packetery\Returns\ReturnOrderContext;
use Packetery\Returns\ReturnOrderItem;
use Packetery\Returns\ReturnSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReturnEligibilityTest extends TestCase
{
    #[DataProvider('evaluateProvider')]
    public function testEvaluate(
        ReturnSettings $settings,
        ReturnOrderContext $context,
        bool $expectedReturnable
    ): void {
        $this->assertSame($expectedReturnable, (new ReturnEligibility())->evaluate($settings, $context));
    }

    /**
     * @return array<string, array{ReturnSettings, ReturnOrderContext, bool}>
     */
    public static function evaluateProvider(): array
    {
        return [
            'returnable: everything within limits' => [
                self::settings(),
                self::context(),
                true,
            ],
            'not returnable: service disabled' => [
                self::settings(enabled: false),
                self::context(),
                false,
            ],
            'not returnable: unregistered customer, unregistered not allowed' => [
                self::settings(allowUnregistered: false),
                self::context(customerRegistered: false),
                false,
            ],
            'returnable: unregistered customer allowed' => [
                self::settings(allowUnregistered: true),
                self::context(customerRegistered: false),
                true,
            ],
            'not returnable: past the return window' => [
                self::settings(windowDays: 14),
                self::context(daysSinceDelivery: 15),
                false,
            ],
            'returnable: unknown delivery date does not block' => [
                self::settings(windowDays: 14),
                self::context(daysSinceDelivery: null),
                true,
            ],
            'not returnable: delivery country not allowed' => [
                self::settings(),
                self::context(deliveryCountryIso: 'DE'),
                false,
            ],
            'returnable: country matched case-insensitively' => [
                self::settings(),
                self::context(deliveryCountryIso: 'cz'),
                true,
            ],
            'not returnable: delivery country missing' => [
                self::settings(),
                self::context(deliveryCountryIso: null),
                false,
            ],
            'not returnable: customer group not in whitelist' => [
                self::settings(allowedCustomerGroupIds: [9]),
                self::context(customerGroupIds: [3]),
                false,
            ],
            'returnable: empty group whitelist allows all' => [
                self::settings(allowedCustomerGroupIds: []),
                self::context(customerGroupIds: [3]),
                true,
            ],
            'not returnable: carrier not in whitelist' => [
                self::settings(allowedCarrierReferences: [99]),
                self::context(carrierReference: 5),
                false,
            ],
            'returnable: an excluded-category item does not block the other items' => [
                self::settings(excludedCategoryIds: [77]),
                self::context(items: [self::item(categoryIds: [10]), self::item(categoryIds: [77])]),
                true,
            ],
            'not returnable: every item is in an excluded category' => [
                self::settings(excludedCategoryIds: [77]),
                self::context(items: [self::item(categoryIds: [77]), self::item(categoryIds: [10, 77])]),
                false,
            ],
            'returnable: a virtual item does not block the other items' => [
                self::settings(excludeVirtual: true),
                self::context(items: [self::item(), self::item(virtual: true)]),
                true,
            ],
            'not returnable: only virtual items and virtual excluded' => [
                self::settings(excludeVirtual: true),
                self::context(items: [self::item(virtual: true)]),
                false,
            ],
            'not returnable: order without items' => [
                self::settings(),
                self::context(items: []),
                false,
            ],
            'returnable: virtual item present but virtual not excluded' => [
                self::settings(excludeVirtual: false),
                self::context(items: [self::item(virtual: true)]),
                true,
            ],
            'returnable: the caps do not apply to the order total' => [
                self::settings(maxItemValue: 100.0, maxItemWeight: 5.0),
                self::context(items: [self::item(value: 40.0, weight: 2.0, quantity: 3)]), // 120 > 100, 6 > 5
                true,
            ],
            'not returnable: a single unit of every item exceeds the value cap' => [
                self::settings(maxItemValue: 100.0),
                self::context(items: [self::item(value: 120.0)]),
                false,
            ],
            'not returnable: a single unit of every item exceeds the weight cap' => [
                self::settings(maxItemWeight: 5.0),
                self::context(items: [self::item(weight: 6.0)]),
                false,
            ],
            'returnable: an item over the cap does not block an item within it' => [
                self::settings(maxItemValue: 100.0),
                self::context(items: [self::item(value: 120.0), self::item(value: 50.0)]),
                true,
            ],
        ];
    }

    #[DataProvider('wholeOrderProvider')]
    public function testEvaluateWholeOrder(ReturnSettings $settings, ReturnOrderContext $context, bool $expectedReturnable): void
    {
        $this->assertSame($expectedReturnable, (new ReturnEligibility())->evaluateWholeOrder($settings, $context));
    }

    /**
     * @return array<string, array{ReturnSettings, ReturnOrderContext, bool}>
     */
    public static function wholeOrderProvider(): array
    {
        return [
            'returnable: everything within limits' => [
                self::settings(maxItemValue: 100.0, maxItemWeight: 5.0),
                self::context(items: [self::item(value: 40.0, weight: 2.0, quantity: 2)]),
                true,
            ],
            'not returnable: service disabled' => [
                self::settings(enabled: false),
                self::context(),
                false,
            ],
            'not returnable: order-level gate fails' => [
                self::settings(),
                self::context(deliveryCountryIso: 'DE'),
                false,
            ],
            'not returnable: one item is in an excluded category' => [
                self::settings(excludedCategoryIds: [77]),
                self::context(items: [self::item(categoryIds: [10]), self::item(categoryIds: [77])]),
                false,
            ],
            'not returnable: one item is virtual and virtual excluded' => [
                self::settings(excludeVirtual: true),
                self::context(items: [self::item(), self::item(virtual: true)]),
                false,
            ],
            'not returnable: the order total exceeds the value cap' => [
                self::settings(maxItemValue: 100.0),
                self::context(items: [self::item(value: 40.0, quantity: 3)]), // 120
                false,
            ],
            'not returnable: the order total exceeds the weight cap' => [
                self::settings(maxItemWeight: 5.0),
                self::context(items: [self::item(weight: 2.0, quantity: 3)]), // 6
                false,
            ],
        ];
    }

    /**
     * @param array<int, int> $selection
     */
    #[DataProvider('selectionCapsProvider')]
    public function testIsSelectionWithinCaps(?float $maxValue, ?float $maxWeight, array $selection, bool $expectedWithin): void
    {
        $options = [
            new ReturnItemOption(11, 'Mug', 3, 3, 0, 40.0, 2.0),
            new ReturnItemOption(12, 'Plate', 1, 1, 0, 25.0, 1.0),
        ];

        $this->assertSame(
            $expectedWithin,
            (new ReturnEligibility())->isSelectionWithinCaps(self::settings(maxItemValue: $maxValue, maxItemWeight: $maxWeight), $options, $selection)
        );
    }

    /**
     * @return array<string, array{float|null, float|null, array<int, int>, bool}>
     */
    public static function selectionCapsProvider(): array
    {
        return [
            'no caps' => [null, null, [11 => 3, 12 => 1], true],
            'value within the cap' => [100.0, null, [11 => 1, 12 => 1], true], // 65
            'value exactly at the cap' => [105.0, null, [11 => 2, 12 => 1], true], // 105
            'value over the cap (quantity counts)' => [100.0, null, [11 => 3], false], // 120
            'weight within the cap' => [null, 5.0, [11 => 2, 12 => 1], true], // 5
            'weight over the cap' => [null, 5.0, [11 => 3], false], // 6
        ];
    }

    private static function settings(
        bool $enabled = true,
        bool $allowUnregistered = true,
        int $windowDays = 14,
        array $excludedCategoryIds = [],
        bool $excludeVirtual = false,
        ?float $maxItemValue = null,
        ?float $maxItemWeight = null,
        array $allowedCustomerGroupIds = [],
        array $allowedCarrierReferences = [],
        array $allowedCountryIsos = ['CZ', 'SK', 'HU', 'RO'],
        bool $approvalRequired = false
    ): ReturnSettings {
        return new ReturnSettings(
            $enabled,
            $allowUnregistered,
            $windowDays,
            $excludedCategoryIds,
            $excludeVirtual,
            $maxItemValue,
            $maxItemWeight,
            $allowedCustomerGroupIds,
            $allowedCarrierReferences,
            $allowedCountryIsos,
            $approvalRequired
        );
    }

    /**
     * @param ReturnOrderItem[]|null $items
     */
    private static function context(
        bool $customerRegistered = true,
        ?int $daysSinceDelivery = 1,
        ?string $deliveryCountryIso = 'CZ',
        array $customerGroupIds = [3],
        ?int $carrierReference = 5,
        ?array $items = null
    ): ReturnOrderContext {
        return new ReturnOrderContext(
            $customerRegistered,
            $daysSinceDelivery,
            $deliveryCountryIso,
            $customerGroupIds,
            $carrierReference,
            $items ?? [self::item()]
        );
    }

    private static function item(
        int $orderDetailId = 1,
        string $name = 'Mug',
        float $value = 20.0,
        float $weight = 1.0,
        int $quantity = 1,
        array $categoryIds = [10],
        bool $virtual = false
    ): ReturnOrderItem {
        return new ReturnOrderItem($orderDetailId, $name, $value, $weight, $quantity, $categoryIds, $virtual);
    }
}
