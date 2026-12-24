<?php

namespace Tests\Unit\Services\Domain\Product;

use HiEvents\DomainObjects\Enums\ProductPriceType;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\OrganizerConfigurationDomainObject;
use HiEvents\DomainObjects\ProductCategoryDomainObject;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\DomainObjects\ProductPriceDomainObject;
use HiEvents\Enterprise\Seating\Services\Domain\SeatedProductLookupService;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductOccurrenceVisibilityRepositoryInterface;
use HiEvents\Services\Domain\Order\OrderPlatformFeePassThroughService;
use HiEvents\Services\Domain\Product\AvailableProductQuantitiesFetchService;
use HiEvents\Services\Domain\Product\DTO\AvailableProductQuantitiesDTO;
use HiEvents\Services\Domain\Product\DTO\AvailableProductQuantitiesResponseDTO;
use HiEvents\Services\Domain\Product\DTO\ProductFilterEventContextDTO;
use HiEvents\Services\Domain\Product\ProductFilterService;
use HiEvents\Services\Domain\Product\ProductPriceService;
use HiEvents\Services\Domain\Tax\TaxAndFeeCalculationService;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class ProductFilterServiceTest extends TestCase
{
    private const int EVENT_ID = 10;

    private AvailableProductQuantitiesFetchService|MockInterface $fetchAvailableProductQuantitiesService;

    private EventRepositoryInterface|MockInterface $eventRepository;

    private ProductFilterService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fetchAvailableProductQuantitiesService = Mockery::mock(AvailableProductQuantitiesFetchService::class);
        $this->eventRepository = Mockery::mock(EventRepositoryInterface::class);

        $this->service = new ProductFilterService(
            taxCalculationService: Mockery::mock(TaxAndFeeCalculationService::class),
            productPriceService: Mockery::mock(ProductPriceService::class),
            fetchAvailableProductQuantitiesService: $this->fetchAvailableProductQuantitiesService,
            platformFeeService: Mockery::mock(OrderPlatformFeePassThroughService::class),
            eventRepository: $this->eventRepository,
            productOccurrenceVisibilityRepository: Mockery::mock(ProductOccurrenceVisibilityRepositoryInterface::class),
            seatedProductLookup: Mockery::mock(SeatedProductLookupService::class, ['linksForEvent' => collect()]),
        );
    }

    public function test_filter_products_accepts_a_flat_product_collection(): void
    {
        $product = $this->createFreeProduct(id: 1, priceId: 100);

        $this->expectAccountConfigurationLoad();
        $this->expectQuantities([
            $this->createQuantityDto(productId: 1, priceId: 100, quantityAvailable: 5),
        ]);

        $result = $this->service->filterProducts(
            products: collect([$product]),
            hideSoldOutProducts: false,
        );

        $this->assertSame([$product], $result->all());
        $this->assertSame(5, $product->getProductPrices()->first()->getQuantityAvailable());
        $this->assertTrue($product->getProductPrices()->first()->isAvailable());
    }

    public function test_an_event_context_supplies_the_configuration_and_quantities_without_lookups(): void
    {
        $product = $this->createFreeProduct(id: 1, priceId: 100);
        $eventSettings = new EventSettingDomainObject;
        $organizerConfiguration = new OrganizerConfigurationDomainObject;
        $event = (new EventDomainObject)
            ->setId(self::EVENT_ID)
            ->setCurrency('EUR')
            ->setEventSettings($eventSettings);

        $this->eventRepository->shouldNotReceive('findById');
        $this->fetchAvailableProductQuantitiesService->shouldNotReceive('getAvailableProductQuantities');

        $result = $this->service->filterProducts(
            products: collect([$product]),
            hideSoldOutProducts: false,
            eventContext: new ProductFilterEventContextDTO(
                event: $event,
                organizerConfiguration: $organizerConfiguration,
                productQuantities: new AvailableProductQuantitiesResponseDTO(productQuantities: collect([
                    $this->createQuantityDto(productId: 1, priceId: 100, quantityAvailable: 0),
                ])),
            ),
        );

        $this->assertSame([$product], $result->all());
        $this->assertTrue($product->isSoldOut());
    }

    public function test_filter_products_rejects_hidden_products_when_hiding(): void
    {
        $visible = $this->createFreeProduct(id: 1, priceId: 100);
        $hidden = $this->createFreeProduct(id: 2, priceId: 200)->setIsHidden(true);

        $this->expectAccountConfigurationLoad();
        $this->expectQuantities([
            $this->createQuantityDto(productId: 1, priceId: 100, quantityAvailable: 5),
            $this->createQuantityDto(productId: 2, priceId: 200, quantityAvailable: 5),
        ]);

        $result = $this->service->filterProducts(collect([$visible, $hidden]));

        $this->assertSame([$visible], $result->all());
    }

    public function test_filter_products_returns_empty_collection_untouched(): void
    {
        $result = $this->service->filterProducts(collect());

        $this->assertTrue($result->isEmpty());
    }

    public function test_filter_attaches_filtered_products_to_visible_categories(): void
    {
        $product = $this->createFreeProduct(id: 1, priceId: 100, productCategoryId: 5);
        $visibleCategory = (new ProductCategoryDomainObject)->setId(5);
        $visibleCategory->setProducts(collect([$product]));
        $hiddenCategory = (new ProductCategoryDomainObject)->setId(6)->setIsHidden(true);
        $hiddenCategory->setProducts(collect());

        $this->expectAccountConfigurationLoad();
        $this->expectQuantities([
            $this->createQuantityDto(productId: 1, priceId: 100, quantityAvailable: 5),
        ]);

        $result = $this->service->filter(
            productsCategories: collect([$visibleCategory, $hiddenCategory]),
            hideSoldOutProducts: false,
        );

        $this->assertSame([$visibleCategory], $result->all());
        $this->assertSame([$product], $result->first()->getProducts()->values()->all());
    }

    public function test_filter_products_keeps_addon_only_products(): void
    {
        $addonOnly = $this->createFreeProduct(id: 1, priceId: 100)->setIsAddonOnly(true);

        $this->expectAccountConfigurationLoad();
        $this->expectQuantities([
            $this->createQuantityDto(productId: 1, priceId: 100, quantityAvailable: 5),
        ]);

        $result = $this->service->filterProducts(
            products: collect([$addonOnly]),
            hideSoldOutProducts: false,
        );

        $this->assertSame([$addonOnly], $result->all());
    }

    public function test_filter_products_rejects_hidden_addon_only_products(): void
    {
        $hiddenAddon = $this->createFreeProduct(id: 1, priceId: 100)
            ->setIsAddonOnly(true)
            ->setIsHidden(true);

        $this->expectAccountConfigurationLoad();
        $this->expectQuantities([
            $this->createQuantityDto(productId: 1, priceId: 100, quantityAvailable: 5),
        ]);

        $result = $this->service->filterProducts(collect([$hiddenAddon]));

        $this->assertTrue($result->isEmpty());
    }

    public function test_sequential_release_locks_later_tiers_but_keeps_them_visible(): void
    {
        $product = $this->createSequentialTieredProduct();

        $this->expectAccountConfigurationLoad();
        $this->expectQuantities([
            $this->createQuantityDto(productId: 1, priceId: 100, quantityAvailable: 5),
            $this->createQuantityDto(productId: 1, priceId: 101, quantityAvailable: 50),
        ]);

        $result = $this->service->filterProducts(collect([$product]));

        $prices = $result->first()->getProductPrices()->values();
        $this->assertCount(2, $prices);
        $this->assertTrue($prices[0]->isAvailable());
        $this->assertFalse($prices[0]->isLockedBehindEarlierTier());
        $this->assertFalse($prices[1]->isAvailable());
        $this->assertTrue($prices[1]->isLockedBehindEarlierTier());
        $this->assertSame('Price is locked until earlier tiers sell out', $prices[1]->getOffSaleReason());
        $this->assertSame(5, $result->first()->getQuantityAvailable());
    }

    public function test_sequential_release_unlocks_next_tier_when_earlier_tier_is_fully_reserved(): void
    {
        $product = $this->createSequentialTieredProduct();

        $this->expectAccountConfigurationLoad();
        $this->expectQuantities([
            $this->createQuantityDto(productId: 1, priceId: 100, quantityAvailable: 0, quantityReserved: 10),
            $this->createQuantityDto(productId: 1, priceId: 101, quantityAvailable: 50),
        ]);

        $result = $this->service->filterProducts(collect([$product]));

        $prices = $result->first()->getProductPrices()->values();
        $this->assertFalse($prices[0]->isAvailable());
        $this->assertTrue($prices[0]->isSoldOut());
        $this->assertTrue($prices[1]->isAvailable());
        $this->assertFalse($prices[1]->isLockedBehindEarlierTier());
    }

    private function createSequentialTieredProduct(): ProductDomainObject
    {
        return (new ProductDomainObject)
            ->setId(1)
            ->setEventId(self::EVENT_ID)
            ->setProductCategoryId(5)
            ->setType(ProductPriceType::TIERED->name)
            ->setSequentialTierReleaseEnabled(true)
            ->setProductPrices(collect([
                (new ProductPriceDomainObject)->setId(100)->setOrder(1)->setPrice(0.00)->setInitialQuantityAvailable(10)->setQuantitySold(0),
                (new ProductPriceDomainObject)->setId(101)->setOrder(2)->setPrice(0.00)->setInitialQuantityAvailable(50)->setQuantitySold(0),
            ]));
    }

    private function createFreeProduct(int $id, int $priceId, int $productCategoryId = 5): ProductDomainObject
    {
        return (new ProductDomainObject)
            ->setId($id)
            ->setEventId(self::EVENT_ID)
            ->setProductCategoryId($productCategoryId)
            ->setType(ProductPriceType::FREE->name)
            ->setProductPrices(collect([
                (new ProductPriceDomainObject)
                    ->setId($priceId)
                    ->setPrice(0.00),
            ]));
    }

    private function createQuantityDto(int $productId, int $priceId, int $quantityAvailable, int $quantityReserved = 0): AvailableProductQuantitiesDTO
    {
        return new AvailableProductQuantitiesDTO(
            product_id: $productId,
            price_id: $priceId,
            product_title: 'Ticket',
            price_label: null,
            quantity_available: $quantityAvailable,
            quantity_reserved: $quantityReserved,
            initial_quantity_available: null,
            product_type: 'TICKET',
        );
    }

    private function expectAccountConfigurationLoad(): void
    {
        $this->eventRepository->shouldReceive('loadRelation')->twice()->andReturnSelf();
        $this->eventRepository->shouldReceive('findById')
            ->once()
            ->with(self::EVENT_ID)
            ->andReturn((new EventDomainObject)->setId(self::EVENT_ID)->setCurrency('USD'));
    }

    private function expectQuantities(array $quantities): void
    {
        $this->fetchAvailableProductQuantitiesService
            ->shouldReceive('getAvailableProductQuantities')
            ->once()
            ->andReturn(new AvailableProductQuantitiesResponseDTO(productQuantities: collect($quantities)));
    }
}
