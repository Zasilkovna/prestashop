<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Tests\Unit\Returns;

use Packetery\Returns\ReturnEligibility;
use Packetery\Returns\ReturnItemOptionsProvider;
use Packetery\Returns\ReturnItemRepository;
use Packetery\Returns\ReturnOrderContext;
use Packetery\Returns\ReturnOrderItem;
use Packetery\Returns\ReturnSettings;
use PHPUnit\Framework\TestCase;

class ReturnItemOptionsProviderTest extends TestCase
{
    private const ORDER_ID = 64;

    public function testBuildOptionsOffersReturnableQuantityAndBlocksExcludedItems(): void
    {
        $context = self::context([
            new ReturnOrderItem(11, 'Mug', 20.0, 1.0, 3, [10], false),
            new ReturnOrderItem(12, 'Knife', 15.0, 0.5, 1, [77], false),
            new ReturnOrderItem(13, 'E-book', 5.0, 0.0, 2, [10], true),
            new ReturnOrderItem(14, 'Sofa', 900.0, 40.0, 1, [10], false),
        ]);

        $options = $this->createProvider()->buildOptions(self::settings(), $context, [], false);

        $this->assertCount(4, $options);
        $this->assertSame(11, $options[0]->getOrderDetailId());
        $this->assertSame('Mug', $options[0]->getName());
        $this->assertSame(3, $options[0]->getOrderedQuantity());
        $this->assertSame(3, $options[0]->getReturnableQuantity());
        $this->assertSame(20.0, $options[0]->getUnitValue());
        $this->assertSame(1.0, $options[0]->getUnitWeight());
        $this->assertTrue($options[0]->isReturnable());

        // excluded category
        $this->assertSame(0, $options[1]->getReturnableQuantity());
        $this->assertFalse($options[1]->isReturnable());
        $this->assertFalse($options[1]->isAlreadyReturned());

        // virtual item with virtual excluded
        $this->assertFalse($options[2]->isReturnable());

        // a single unit over the value cap
        $this->assertFalse($options[3]->isReturnable());
    }

    public function testBuildOptionsSubtractsQuantitiesClaimedByEarlierReturns(): void
    {
        $context = self::context([
            new ReturnOrderItem(11, 'Mug', 20.0, 1.0, 3, [10], false),
            new ReturnOrderItem(12, 'Plate', 10.0, 1.0, 2, [10], false),
        ]);

        $options = $this->createProvider()->buildOptions(self::settings(), $context, [11 => 1, 12 => 2], false);

        $this->assertSame(2, $options[0]->getReturnableQuantity());
        $this->assertFalse($options[0]->isAlreadyReturned());
        $this->assertSame(0, $options[1]->getReturnableQuantity());
        $this->assertTrue($options[1]->isAlreadyReturned());
    }

    public function testBuildOptionsLeavesNothingWhenAReturnClaimsTheWholeOrder(): void
    {
        $context = self::context([new ReturnOrderItem(11, 'Mug', 20.0, 1.0, 3, [10], false)]);

        $options = $this->createProvider()->buildOptions(self::settings(), $context, [], true);

        $this->assertSame(0, $options[0]->getReturnableQuantity());
        $this->assertTrue($options[0]->isAlreadyReturned());
    }

    public function testGetOptionsSubtractsWhatEarlierReturnsOfTheOrderClaim(): void
    {
        $returnItemRepository = $this->createMock(ReturnItemRepository::class);
        $returnItemRepository->expects($this->once())->method('getClaimedQuantities')->with(self::ORDER_ID)->willReturn([11 => 1]);
        $returnItemRepository->expects($this->once())->method('hasClaimedWholeOrder')->with(self::ORDER_ID)->willReturn(false);

        $options = (new ReturnItemOptionsProvider(new ReturnEligibility(), $returnItemRepository))
            ->getOptions(self::ORDER_ID, self::settings(), self::context([new ReturnOrderItem(11, 'Mug', 20.0, 1.0, 3, [10], false)]));

        $this->assertCount(1, $options);
        $this->assertSame(2, $options[0]->getReturnableQuantity());
    }

    private function createProvider(): ReturnItemOptionsProvider
    {
        return new ReturnItemOptionsProvider(new ReturnEligibility(), $this->createStub(ReturnItemRepository::class));
    }

    private static function settings(): ReturnSettings
    {
        return new ReturnSettings(true, true, 14, [77], true, 500.0, null, [], [], ['CZ'], false);
    }

    /**
     * @param ReturnOrderItem[] $items
     */
    private static function context(array $items): ReturnOrderContext
    {
        return new ReturnOrderContext(true, 1, 'CZ', [3], 5, $items);
    }
}
