<?php

namespace Tests\Unit\Services\Domain\Order;

use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\OrderItemDomainObject;
use HiEvents\DomainObjects\OrganizerConfigurationDomainObject;
use HiEvents\Services\Domain\Order\OrderApplicationFeeCalculationService;
use HiEvents\Services\Domain\Order\Vat\VatRateDeterminationService;
use HiEvents\Services\Infrastructure\CurrencyConversion\CurrencyConversionClientInterface;
use HiEvents\Values\MoneyValue;
use Illuminate\Config\Repository;
use PHPUnit\Framework\TestCase;

class OrderApplicationFeeCalculationServiceTest extends TestCase
{
    private Repository $config;

    private CurrencyConversionClientInterface $currencyConversionClient;

    private OrderApplicationFeeCalculationService $service;

    private VatRateDeterminationService $vatRateDeterminationService;

    protected function setUp(): void
    {
        $this->config = $this->createMock(Repository::class);
        $this->currencyConversionClient = $this->createMock(CurrencyConversionClientInterface::class);
        $this->vatRateDeterminationService = $this->createMock(VatRateDeterminationService::class);
        $this->service = new OrderApplicationFeeCalculationService(
            $this->config,
            $this->currencyConversionClient,
            $this->vatRateDeterminationService
        );
    }

    private function createOrderWithItems(array $items, string $currency = 'USD'): OrderDomainObject
    {
        $order = (new OrderDomainObject)
            ->setCurrency($currency)
            ->setOrderItems(collect($items));

        // Calculate gross manually for test accuracy
        $total = collect($items)->reduce(fn ($carry, $item): int|float => $carry + ($item->getPrice() * $item->getQuantity()), 0);
        $order->setTotalGross($total);

        return $order;
    }

    private function createItem(float $price, int $quantity): OrderItemDomainObject
    {
        $item = $this->createMock(OrderItemDomainObject::class);
        $item->method('getPrice')->willReturn($price);
        $item->method('getQuantity')->willReturn($quantity);

        return $item;
    }

    private function createAccountConfig(float $fixedFee = 0, float $percentageFee = 0, string $currency = 'USD'): OrganizerConfigurationDomainObject
    {
        $config = $this->getMockBuilder(OrganizerConfigurationDomainObject::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getFixedApplicationFee', 'getPercentageApplicationFee', 'getApplicationFeeCurrency'])
            ->getMock();

        $config->method('getFixedApplicationFee')->willReturn($fixedFee);
        $config->method('getPercentageApplicationFee')->willReturn($percentageFee);
        $config->method('getApplicationFeeCurrency')->willReturn($currency);

        return $config;
    }

    public function test_no_fee_when_saas_mode_disabled(): void
    {
        $this->config->method('get')->with('app.saas_mode_enabled')->willReturn(false);

        $order = $this->createOrderWithItems([$this->createItem(10, 2)]);
        $account = $this->createAccountConfig(1, 1);

        $fee = $this->service->calculateApplicationFee($account, $order);

        $this->assertNull($fee);
    }

    public function test_no_fee_for_free_order(): void
    {
        $this->config->method('get')->willReturn(true);

        $order = $this->createOrderWithItems([$this->createItem(0, 3)]);
        $account = $this->createAccountConfig(1, 1);

        $fee = $this->service->calculateApplicationFee($account, $order);

        $this->assertEquals(0.0, $fee->grossApplicationFee->toFloat());
    }

    public function test_fixed_and_percentage_fee_same_currency(): void
    {
        $this->config->method('get')->willReturn(true);

        $order = $this->createOrderWithItems([
            $this->createItem(10, 1),  // chargeable
            $this->createItem(0, 5),   // free
            $this->createItem(20, 2),  // chargeable
        ]);

        $account = $this->createAccountConfig(2.00, 1); // 2 USD fixed, 1% percentage

        // 3 chargeable items × $2 fixed = $6
        // $10 + $40 = $50 gross → 1% of $50 = $0.50
        // Total = $6.50
        $fee = $this->service->calculateApplicationFee($account, $order);

        $this->assertEquals(6.50, $fee->grossApplicationFee->toFloat());
    }

    public function test_currency_conversion_for_fixed_fee(): void
    {
        $this->config->method('get')->willReturn(true);

        $order = $this->createOrderWithItems([
            $this->createItem(15, 1), // chargeable
            $this->createItem(0, 3),  // free
        ], 'EUR');

        $account = $this->createAccountConfig(1.50, 20);

        $this->currencyConversionClient->method('convert')
            ->willReturn(MoneyValue::fromFloat(2.00, 'EUR')); // fixed fee per chargeable = €2.00

        // 1 chargeable × €2 fixed = €2
        // 15 × 20% = €3 percentage
        // Total = €5
        $fee = $this->service->calculateApplicationFee($account, $order);

        $this->assertEquals(5.00, $fee->grossApplicationFee->toFloat());
    }

    public function test_no_conversion_when_order_currency_matches_fee_currency(): void
    {
        $this->config->method('get')->willReturn(true);

        $order = $this->createOrderWithItems([
            $this->createItem(100, 1),
        ], 'EUR');

        // Fee is defined in EUR, order is in EUR - no conversion needed
        $account = $this->createAccountConfig(2.00, 10, 'EUR');

        $this->currencyConversionClient->expects($this->never())->method('convert');

        // 1 chargeable × €2 fixed = €2
        // €100 × 10% = €10
        // Total = €12
        $fee = $this->service->calculateApplicationFee($account, $order);

        $this->assertEquals(12.00, $fee->grossApplicationFee->toFloat());
    }

    public function test_conversion_from_eur_to_usd(): void
    {
        $this->config->method('get')->willReturn(true);

        $order = $this->createOrderWithItems([
            $this->createItem(100, 2),
        ], 'USD');

        // Fee is defined in EUR, order is in USD - conversion needed
        $account = $this->createAccountConfig(1.00, 5, 'EUR');

        $this->currencyConversionClient->method('convert')
            ->willReturn(MoneyValue::fromFloat(1.10, 'USD')); // €1 = $1.10

        // 2 chargeable × $1.10 fixed = $2.20
        // $200 × 5% = $10
        // Total = $12.20
        $fee = $this->service->calculateApplicationFee($account, $order);

        $this->assertEquals(12.20, $fee->grossApplicationFee->toFloat());
    }
}
