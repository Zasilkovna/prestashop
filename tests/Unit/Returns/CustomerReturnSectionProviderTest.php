<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Tests\Unit\Returns;

use Packetery\Returns\CustomerReturnSectionProvider;
use Packetery\Returns\ReturnCreationGate;
use Packetery\Returns\ReturnEntity;
use Packetery\Returns\ReturnItem;
use Packetery\Returns\ReturnItemOption;
use Packetery\Returns\ReturnItemRepository;
use Packetery\Returns\ReturnRepository;
use PHPUnit\Framework\TestCase;

class CustomerReturnSectionProviderTest extends TestCase
{
    private const ORDER_ID = 64;
    private const CLAIM_ID = '2850999578';
    private const CLAIM_PASSWORD = 'pwD12345';

    public function testBuildReturnsFormWhileItemsAreLeftToReturn(): void
    {
        $options = [new ReturnItemOption(11, 'Mug', 2, 1, 1, 20.0, 1.0)];
        $creationGate = $this->createMock(ReturnCreationGate::class);
        $creationGate->expects($this->once())->method('getCustomerItemOptions')->with(self::ORDER_ID)->willReturn($options);

        // an earlier return of the order does not hide the form for the remaining items
        $data = $this->provider($this->repository([$this->createdReturn(1)]), $creationGate)->build(self::ORDER_ID);

        $this->assertSame(CustomerReturnSectionProvider::STATE_FORM, $data['returnState']);
        $this->assertSame($options, $data['returnItems']);
    }

    public function testBuildReturnsConfirmationWhenNothingIsLeftAndAReturnIsActive(): void
    {
        $returns = [$this->pendingReturn(1), $this->createdReturn(2)];

        $data = $this->provider($this->repository($returns), $this->gate(false))->build(self::ORDER_ID);

        $this->assertSame(CustomerReturnSectionProvider::STATE_CREATED, $data['returnState']);
        $this->assertSame([], $data['returnItems']);
    }

    public function testBuildReturnsPendingWhenNothingIsLeftAndAReturnAwaitsApproval(): void
    {
        $returns = [$this->rejectedReturn(1), $this->pendingReturn(2)];

        $data = $this->provider($this->repository($returns), $this->gate(false))->build(self::ORDER_ID);

        $this->assertSame(CustomerReturnSectionProvider::STATE_PENDING, $data['returnState']);
    }

    public function testBuildReturnsNoneWhenNoItemCanBeReturnedAndNoReturnRuns(): void
    {
        $data = $this->provider($this->repository([$this->rejectedReturn(1)]), $this->gate(false))->build(self::ORDER_ID);

        $this->assertSame(CustomerReturnSectionProvider::STATE_NONE, $data['returnState']);
        $this->assertSame([], $data['returnItems']);
    }

    public function testFormStateChangesWithTheReturnsOfTheOrder(): void
    {
        $before = $this->provider($this->repository([$this->pendingReturn(1)]), $this->gate(true))->build(self::ORDER_ID);
        $sameReturns = $this->provider($this->repository([$this->pendingReturn(1)]), $this->gate(true))->build(self::ORDER_ID);
        $anotherReturn = $this->provider($this->repository([$this->pendingReturn(1), $this->pendingReturn(2)]), $this->gate(true))->build(self::ORDER_ID);
        $statusChanged = $this->provider($this->repository([$this->rejectedReturn(1)]), $this->gate(true))->build(self::ORDER_ID);

        $this->assertSame($before['returnFormState'], $sameReturns['returnFormState']);
        $this->assertNotSame($before['returnFormState'], $anotherReturn['returnFormState']);
        $this->assertNotSame($before['returnFormState'], $statusChanged['returnFormState']);
    }

    public function testBuildIncludesReturnHistoryNewestFirst(): void
    {
        // getByOrderId returns oldest-first; the provider reverses it to newest-first for display
        $returns = [$this->rejectedReturn(1), $this->createdReturn(2)];

        $data = $this->provider($this->repository($returns), $this->gate(false))->build(self::ORDER_ID);

        $this->assertCount(2, $data['returnHistory']);
        $this->assertSame(ReturnEntity::STATUS_CREATED, $data['returnHistory'][0]['status']);
        $this->assertSame(self::CLAIM_ID, $data['returnHistory'][0]['claimId']);
        $this->assertNotSame('', $data['returnHistory'][0]['trackingUrl']);
        $this->assertSame(ReturnEntity::STATUS_REJECTED, $data['returnHistory'][1]['status']);
        $this->assertSame('', $data['returnHistory'][1]['trackingUrl']);
    }

    public function testHistoryCarriesTheItemsOfEachReturn(): void
    {
        $returns = [$this->createdReturn(1), $this->pendingReturn(2)];

        $items = [new ReturnItem('Mug', 2)];
        $returnItemRepository = $this->createMock(ReturnItemRepository::class);
        $returnItemRepository->expects($this->once())->method('getItemsByOrderId')->with(self::ORDER_ID)->willReturn([2 => $items]);

        $data = $this->provider($this->repository($returns), $this->gate(false), $returnItemRepository)->build(self::ORDER_ID);

        // newest first; a return without items covers the whole order
        $this->assertSame($items, $data['returnHistory'][0]['items']);
        $this->assertSame([], $data['returnHistory'][1]['items']);
    }

    public function testHistoryCarriesClaimPassword(): void
    {
        $returns = [
            new ReturnEntity(1, self::ORDER_ID, self::CLAIM_ID, ReturnEntity::STATUS_CREATED, ReturnEntity::SOURCE_CUSTOMER, '2026-07-10 10:00:00', null, null, self::CLAIM_PASSWORD),
        ];

        $data = $this->provider($this->repository($returns), $this->gate(false))->build(self::ORDER_ID);

        $this->assertSame(self::CLAIM_PASSWORD, $data['returnHistory'][0]['claimPassword']);
    }

    private function provider(
        ReturnRepository $returnRepository,
        ReturnCreationGate $creationGate,
        ?ReturnItemRepository $returnItemRepository = null
    ): CustomerReturnSectionProvider {
        return new CustomerReturnSectionProvider(
            $returnRepository,
            $creationGate,
            $returnItemRepository ?? $this->createStub(ReturnItemRepository::class)
        );
    }

    /**
     * @param ReturnEntity[] $returns oldest first
     */
    private function repository(array $returns): ReturnRepository
    {
        $returnRepository = $this->createMock(ReturnRepository::class);
        $returnRepository->expects($this->once())->method('getByOrderId')->with(self::ORDER_ID)->willReturn($returns);

        return $returnRepository;
    }

    private function gate(bool $anyReturnable): ReturnCreationGate
    {
        $creationGate = $this->createStub(ReturnCreationGate::class);
        $creationGate->method('getCustomerItemOptions')->willReturn([
            new ReturnItemOption(11, 'Mug', 2, $anyReturnable ? 2 : 0, $anyReturnable ? 0 : 2, 20.0, 1.0),
        ]);

        return $creationGate;
    }

    private function createdReturn(int $idReturn): ReturnEntity
    {
        return new ReturnEntity($idReturn, self::ORDER_ID, self::CLAIM_ID, ReturnEntity::STATUS_CREATED, ReturnEntity::SOURCE_CUSTOMER, '2026-07-10 10:00:00');
    }

    private function pendingReturn(int $idReturn): ReturnEntity
    {
        return new ReturnEntity($idReturn, self::ORDER_ID, '', ReturnEntity::STATUS_PENDING, ReturnEntity::SOURCE_CUSTOMER, '2026-07-10 09:00:00');
    }

    private function rejectedReturn(int $idReturn): ReturnEntity
    {
        return new ReturnEntity($idReturn, self::ORDER_ID, '', ReturnEntity::STATUS_REJECTED, ReturnEntity::SOURCE_CUSTOMER, '2026-07-09 08:00:00');
    }
}
