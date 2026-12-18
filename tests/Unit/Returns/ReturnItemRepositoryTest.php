<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Tests\Unit\Returns;

use Packetery\Returns\ReturnItemRepository;
use Packetery\Tools\DbTools;
use PHPUnit\Framework\TestCase;

class ReturnItemRepositoryTest extends TestCase
{
    public function testInsertItemsStoresOneRowPerOrderLine(): void
    {
        $dbTools = $this->createMock(DbTools::class);
        $dbTools->expects($this->once())->method('insert')->with('packetery_return_item', [
            ['id_return' => 7, 'id_order_detail' => 101, 'quantity' => 2],
            ['id_return' => 7, 'id_order_detail' => 102, 'quantity' => 1],
        ]);

        (new ReturnItemRepository($dbTools))->insertItems(7, [101 => 2, 102 => 1]);
    }

    public function testInsertItemsWritesNothingForAnEmptySelection(): void
    {
        $dbTools = $this->createMock(DbTools::class);
        $dbTools->expects($this->never())->method('insert');

        (new ReturnItemRepository($dbTools))->insertItems(7, []);
    }

    public function testGetQuantitiesByReturnIdMapsRowsToQuantities(): void
    {
        $dbTools = $this->createStub(DbTools::class);
        $dbTools->method('getRows')->willReturn([
            ['id_order_detail' => '101', 'quantity' => '2'],
            ['id_order_detail' => '102', 'quantity' => '1'],
        ]);

        $this->assertSame([101 => 2, 102 => 1], (new ReturnItemRepository($dbTools))->getQuantitiesByReturnId(7));
    }

    public function testGetClaimedQuantitiesCountsOnlyCreatedAndPendingReturns(): void
    {
        $dbTools = $this->createMock(DbTools::class);
        $dbTools->db = new \Db();
        $dbTools->expects($this->once())->method('getRows')
            ->with($this->stringContains('IN ("created", "pending")'))
            ->willReturn([['id_order_detail' => '101', 'quantity' => '3']]);

        $this->assertSame([101 => 3], (new ReturnItemRepository($dbTools))->getClaimedQuantities(42));
    }

    public function testGetClaimedQuantitiesIsEmptyWhenTheQueryFails(): void
    {
        $dbTools = $this->createStub(DbTools::class);
        $dbTools->db = new \Db();
        $dbTools->method('getRows')->willReturn(false);

        $this->assertSame([], (new ReturnItemRepository($dbTools))->getClaimedQuantities(42));
    }

    public function testGetItemsByOrderIdGroupsItemsByReturn(): void
    {
        $dbTools = $this->createStub(DbTools::class);
        $dbTools->method('getRows')->willReturn([
            ['id_return' => '7', 'product_name' => 'Mug', 'quantity' => '2'],
            ['id_return' => '7', 'product_name' => 'Plate', 'quantity' => '1'],
            ['id_return' => '9', 'product_name' => 'Mug', 'quantity' => '1'],
        ]);

        $items = (new ReturnItemRepository($dbTools))->getItemsByOrderId(42);

        $this->assertSame([7, 9], array_keys($items));
        $this->assertCount(2, $items[7]);
        $this->assertSame('Plate', $items[7][1]->getName());
        $this->assertSame(1, $items[7][1]->getQuantity());
        $this->assertSame('Mug', $items[9][0]->getName());
    }

    public function testHasClaimedWholeOrder(): void
    {
        $dbTools = $this->createStub(DbTools::class);
        $dbTools->db = new \Db();
        $dbTools->method('getValue')->willReturnOnConsecutiveCalls('1', '0');

        $repository = new ReturnItemRepository($dbTools);

        $this->assertTrue($repository->hasClaimedWholeOrder(42));
        $this->assertFalse($repository->hasClaimedWholeOrder(42));
    }
}
