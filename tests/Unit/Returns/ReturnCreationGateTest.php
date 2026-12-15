<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Tests\Unit\Returns;

use Packetery\Returns\ReturnCreationGate;
use Packetery\Returns\ReturnEligibility;
use Packetery\Returns\ReturnItemOption;
use Packetery\Returns\ReturnItemOptionsProvider;
use Packetery\Returns\ReturnOrderContext;
use Packetery\Returns\ReturnOrderContextFactory;
use Packetery\Returns\ReturnSettings;
use Packetery\Returns\ReturnSettingsFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReturnCreationGateTest extends TestCase
{
    private const ORDER_ID = 42;
    private const ADDRESS_ID = 7;
    private const COUNTRY_ID = 16;

    protected function tearDown(): void
    {
        \Order::reset();
        \Address::reset();
        \Country::reset();
        parent::tearDown();
    }

    #[DataProvider('undeliverableOrderProvider')]
    public function testOrderThatIsNotDeliveredToAServedCountryCannotBeReturned(bool $orderExists, bool $delivered, string $countryIso): void
    {
        if ($orderExists) {
            $this->loadOrder($delivered, $countryIso);
        }

        $contextFactory = $this->createMock(ReturnOrderContextFactory::class);
        $contextFactory->expects($this->never())->method('create');
        $itemOptionsProvider = $this->createMock(ReturnItemOptionsProvider::class);
        $itemOptionsProvider->expects($this->never())->method('getOptions');

        $gate = $this->gate($contextFactory, $this->createStub(ReturnEligibility::class), $itemOptionsProvider);

        $this->assertFalse($gate->canCreateWholeOrder(self::ORDER_ID));
        $this->assertSame([], $gate->getCustomerItemOptions(self::ORDER_ID));
    }

    /**
     * @return array<string, array{bool, bool, string}>
     */
    public static function undeliverableOrderProvider(): array
    {
        return [
            'order does not exist' => [false, true, 'CZ'],
            'order not delivered' => [true, false, 'CZ'],
            'delivery country without Packeta pickup points' => [true, true, 'DE'],
        ];
    }

    #[DataProvider('eligibilityProvider')]
    public function testCanCreateWholeOrderFollowsTheWholeOrderRule(bool $eligible): void
    {
        $this->loadOrder(true, 'CZ');
        $context = self::context();

        $eligibility = $this->createMock(ReturnEligibility::class);
        $eligibility->expects($this->once())->method('evaluateWholeOrder')->with(self::settings(), $context)->willReturn($eligible);
        $eligibility->expects($this->never())->method('evaluate');

        $this->assertSame($eligible, $this->gate($this->contextFactory($context), $eligibility, $this->createStub(ReturnItemOptionsProvider::class))
            ->canCreateWholeOrder(self::ORDER_ID));
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function eligibilityProvider(): array
    {
        return [
            'eligible' => [true],
            'not eligible' => [false],
        ];
    }

    public function testCustomerItemOptionsComeFromTheProviderWhenTheOrderIsEligible(): void
    {
        $this->loadOrder(true, 'CZ');
        $context = self::context();
        $options = [new ReturnItemOption(11, 'Mug', 2, 2, 0, 20.0, 1.0)];

        $eligibility = $this->createMock(ReturnEligibility::class);
        $eligibility->expects($this->once())->method('evaluate')->with(self::settings(), $context)->willReturn(true);
        $itemOptionsProvider = $this->createMock(ReturnItemOptionsProvider::class);
        $itemOptionsProvider->expects($this->once())->method('getOptions')->with(self::ORDER_ID, self::settings(), $context)->willReturn($options);

        $this->assertSame($options, $this->gate($this->contextFactory($context), $eligibility, $itemOptionsProvider)
            ->getCustomerItemOptions(self::ORDER_ID));
    }

    public function testCustomerItemOptionsAreEmptyWhenTheOrderIsNotEligible(): void
    {
        $this->loadOrder(true, 'CZ');

        $eligibility = $this->createStub(ReturnEligibility::class);
        $eligibility->method('evaluate')->willReturn(false);
        $itemOptionsProvider = $this->createMock(ReturnItemOptionsProvider::class);
        $itemOptionsProvider->expects($this->never())->method('getOptions');

        $this->assertSame([], $this->gate($this->contextFactory(self::context()), $eligibility, $itemOptionsProvider)
            ->getCustomerItemOptions(self::ORDER_ID));
    }

    private function gate(
        ReturnOrderContextFactory $contextFactory,
        ReturnEligibility $eligibility,
        ReturnItemOptionsProvider $itemOptionsProvider
    ): ReturnCreationGate {
        $settingsFactory = $this->createStub(ReturnSettingsFactory::class);
        $settingsFactory->method('fromConfig')->willReturn(self::settings());

        return new ReturnCreationGate($settingsFactory, $contextFactory, $eligibility, $itemOptionsProvider);
    }

    private function contextFactory(ReturnOrderContext $context): ReturnOrderContextFactory
    {
        $contextFactory = $this->createMock(ReturnOrderContextFactory::class);
        $contextFactory->expects($this->once())->method('create')
            ->with($this->callback(static function (\Order $order): bool {
                return $order->id === self::ORDER_ID;
            }))
            ->willReturn($context);

        return $contextFactory;
    }

    private function loadOrder(bool $delivered, string $countryIso): void
    {
        \Order::loadFixture(self::ORDER_ID, ['delivered' => $delivered, 'id_address_delivery' => self::ADDRESS_ID]);
        \Address::loadFixture(self::ADDRESS_ID, ['id_country' => self::COUNTRY_ID]);
        \Country::loadFixture(self::COUNTRY_ID, $countryIso);
    }

    private static function settings(): ReturnSettings
    {
        return new ReturnSettings(true, true, 14, [], false, null, null, [], [], ['CZ'], false);
    }

    private static function context(): ReturnOrderContext
    {
        return new ReturnOrderContext(true, 1, 'CZ', [3], 5, []);
    }
}
