<?php

namespace Tests\Unit\Services\Domain\Waitlist;

use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\DomainObjects\ProductPriceDomainObject;
use HiEvents\DomainObjects\PromoCodeDomainObject;
use HiEvents\DomainObjects\Status\WaitlistEntryStatus;
use HiEvents\DomainObjects\WaitlistEntryDomainObject;
use HiEvents\Enterprise\Seating\Services\Domain\SeatedProductLookupService;
use HiEvents\Exceptions\ResourceConflictException;
use HiEvents\Helper\EmailHelper;
use HiEvents\Jobs\Waitlist\SendWaitlistConfirmationEmailJob;
use HiEvents\Repository\Interfaces\WaitlistEntryRepositoryInterface;
use HiEvents\Services\Application\Handlers\Waitlist\DTO\CreateWaitlistEntryDTO;
use HiEvents\Services\Domain\Product\HiddenCategoryProductService;
use HiEvents\Services\Domain\Waitlist\CreateWaitlistEntryService;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Bus;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreateWaitlistEntryServiceTest extends TestCase
{
    private CreateWaitlistEntryService $service;

    private MockInterface|WaitlistEntryRepositoryInterface $waitlistEntryRepository;

    private MockInterface|DatabaseManager $databaseManager;

    private SeatedProductLookupService|MockInterface $seatedProductLookup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->waitlistEntryRepository = Mockery::mock(WaitlistEntryRepositoryInterface::class);
        $this->databaseManager = Mockery::mock(DatabaseManager::class);
        $this->seatedProductLookup = Mockery::mock(SeatedProductLookupService::class);
        $this->seatedProductLookup->shouldReceive('isSeated')->andReturn(false)->byDefault();

        $this->databaseManager
            ->shouldReceive('transaction')
            ->andReturnUsing(function ($callback) {
                return $callback();
            });

        $this->service = new CreateWaitlistEntryService(
            waitlistEntryRepository: $this->waitlistEntryRepository,
            databaseManager: $this->databaseManager,
            seatedProductLookup: $this->seatedProductLookup,
            hiddenCategoryProductService: Mockery::mock(HiddenCategoryProductService::class, ['isInHiddenCategory' => false]),
        );
    }

    public function test_successfully_creates_waitlist_entry_with_correct_position(): void
    {
        Bus::fake();

        $dto = new CreateWaitlistEntryDTO(
            event_id: 1,
            product_price_id: 10,
            email: 'test@example.com',
            first_name: 'John',
            last_name: 'Doe',
            locale: 'en',
        );

        $eventSettings = new EventSettingDomainObject;
        $eventSettings->setWaitlistEnabled(true);

        $product = Mockery::mock(ProductDomainObject::class);
        $product->shouldReceive('isOnPublicSale')->andReturn(true);
        $product->shouldReceive('getWaitlistEnabled')->andReturn(true);
        $product->shouldReceive('getId')->andReturn(5);

        $this->waitlistEntryRepository
            ->shouldReceive('findFirstWhere')
            ->once()
            ->with([
                'email' => 'test@example.com',
                'event_id' => 1,
                ['status', 'in', [WaitlistEntryStatus::WAITING->name, WaitlistEntryStatus::OFFERED->name]],
                'product_price_id' => 10,
                'event_occurrence_id' => null,
            ])
            ->andReturnNull();

        $this->waitlistEntryRepository
            ->shouldReceive('lockForProductPrice')
            ->once()
            ->with(10, null);

        $this->waitlistEntryRepository
            ->shouldReceive('getMaxPosition')
            ->once()
            ->with(10, null)
            ->andReturn(3);

        $createdEntry = new WaitlistEntryDomainObject;
        $createdEntry->setId(1);
        $createdEntry->setEventId(1);
        $createdEntry->setProductPriceId(10);
        $createdEntry->setEmail('test@example.com');
        $createdEntry->setFirstName('John');
        $createdEntry->setLastName('Doe');
        $createdEntry->setStatus(WaitlistEntryStatus::WAITING->name);
        $createdEntry->setPosition(4);

        $this->waitlistEntryRepository
            ->shouldReceive('create')
            ->once()
            ->with(Mockery::on(function ($attributes) {
                return $attributes['event_id'] === 1
                    && $attributes['product_price_id'] === 10
                    && $attributes['event_occurrence_id'] === null
                    && $attributes['email'] === 'test@example.com'
                    && $attributes['first_name'] === 'John'
                    && $attributes['last_name'] === 'Doe'
                    && $attributes['status'] === WaitlistEntryStatus::WAITING->name
                    && $attributes['position'] === 4
                    && ! empty($attributes['cancel_token'])
                    && $attributes['locale'] === 'en';
            }))
            ->andReturn($createdEntry);

        $result = $this->service->createEntry($dto, $eventSettings, $product, new ProductPriceDomainObject);

        $this->assertInstanceOf(WaitlistEntryDomainObject::class, $result);
        $this->assertEquals(4, $result->getPosition());

        Bus::assertDispatched(SendWaitlistConfirmationEmailJob::class);
    }

    public function test_prevents_duplicate_entry_for_same_email_and_product(): void
    {
        $dto = new CreateWaitlistEntryDTO(
            event_id: 1,
            product_price_id: 10,
            email: 'duplicate@example.com',
            first_name: 'Jane',
            last_name: 'Doe',
        );

        $eventSettings = new EventSettingDomainObject;
        $eventSettings->setWaitlistEnabled(true);

        $product = Mockery::mock(ProductDomainObject::class);
        $product->shouldReceive('isOnPublicSale')->andReturn(true);
        $product->shouldReceive('getWaitlistEnabled')->andReturn(true);
        $product->shouldReceive('getId')->andReturn(5);

        $existingEntry = Mockery::mock(WaitlistEntryDomainObject::class);

        $this->waitlistEntryRepository
            ->shouldReceive('lockForProductPrice')
            ->once()
            ->with(10, null);

        $this->waitlistEntryRepository
            ->shouldReceive('findFirstWhere')
            ->once()
            ->with([
                'email' => 'duplicate@example.com',
                'event_id' => 1,
                ['status', 'in', [WaitlistEntryStatus::WAITING->name, WaitlistEntryStatus::OFFERED->name]],
                'product_price_id' => 10,
                'event_occurrence_id' => null,
            ])
            ->andReturn($existingEntry);

        $this->expectException(ResourceConflictException::class);
        $this->expectExceptionMessage('You are already on the waitlist for this product');

        $this->service->createEntry($dto, $eventSettings, $product, new ProductPriceDomainObject);
    }

    public function test_dispatches_send_waitlist_confirmation_email_job(): void
    {
        Bus::fake();

        $dto = new CreateWaitlistEntryDTO(
            event_id: 1,
            product_price_id: 10,
            email: 'confirm@example.com',
            first_name: 'Confirm',
            last_name: 'Test',
        );

        $eventSettings = new EventSettingDomainObject;
        $eventSettings->setWaitlistEnabled(true);

        $product = Mockery::mock(ProductDomainObject::class);
        $product->shouldReceive('isOnPublicSale')->andReturn(true);
        $product->shouldReceive('getWaitlistEnabled')->andReturn(true);
        $product->shouldReceive('getId')->andReturn(5);

        $this->waitlistEntryRepository
            ->shouldReceive('findFirstWhere')
            ->once()
            ->andReturnNull();

        $this->waitlistEntryRepository
            ->shouldReceive('lockForProductPrice')
            ->once()
            ->with(10, null);

        $this->waitlistEntryRepository
            ->shouldReceive('getMaxPosition')
            ->once()
            ->with(10, null)
            ->andReturn(0);

        $createdEntry = new WaitlistEntryDomainObject;
        $createdEntry->setId(1);

        $this->waitlistEntryRepository
            ->shouldReceive('create')
            ->once()
            ->andReturn($createdEntry);

        $this->service->createEntry($dto, $eventSettings, $product, new ProductPriceDomainObject);

        Bus::assertDispatched(SendWaitlistConfirmationEmailJob::class);
    }

    public function test_prevents_duplicate_entry_with_plus_alias(): void
    {
        $dto = new CreateWaitlistEntryDTO(
            event_id: 1,
            product_price_id: 10,
            email: 'duplicate+alias@gmail.com',
            first_name: 'Jane',
            last_name: 'Doe',
        );

        $eventSettings = new EventSettingDomainObject;
        $eventSettings->setWaitlistEnabled(true);

        $product = Mockery::mock(ProductDomainObject::class);
        $product->shouldReceive('isOnPublicSale')->andReturn(true);
        $product->shouldReceive('getWaitlistEnabled')->andReturn(true);
        $product->shouldReceive('getId')->andReturn(5);

        $existingEntry = Mockery::mock(WaitlistEntryDomainObject::class);

        $this->waitlistEntryRepository
            ->shouldReceive('lockForProductPrice')
            ->once()
            ->with(10, null);

        $this->waitlistEntryRepository
            ->shouldReceive('findFirstWhere')
            ->once()
            ->with([
                'email' => 'duplicate@gmail.com',
                'event_id' => 1,
                ['status', 'in', [WaitlistEntryStatus::WAITING->name, WaitlistEntryStatus::OFFERED->name]],
                'product_price_id' => 10,
                'event_occurrence_id' => null,
            ])
            ->andReturn($existingEntry);

        $this->expectException(ResourceConflictException::class);
        $this->expectExceptionMessage('You are already on the waitlist for this product');

        $this->service->createEntry($dto, $eventSettings, $product, new ProductPriceDomainObject);
    }

    public function test_normalize_email_strips_plus_for_known_providers(): void
    {
        $this->assertEquals('user@gmail.com', EmailHelper::normalize('user+tag@gmail.com'));
        $this->assertEquals('user@gmail.com', EmailHelper::normalize('User+Tag@Gmail.com'));
        $this->assertEquals('user@hotmail.com', EmailHelper::normalize('user+foo@hotmail.com'));
        $this->assertEquals('user@proton.me', EmailHelper::normalize('user+bar@proton.me'));
    }

    public function test_normalize_email_preserves_plus_for_unknown_providers(): void
    {
        $this->assertEquals('user+tag@company.com', EmailHelper::normalize('user+tag@company.com'));
        $this->assertEquals('user+tag@myisp.net', EmailHelper::normalize('User+Tag@MyISP.net'));
    }

    public function test_normalize_email_trims_and_lowercases(): void
    {
        $this->assertEquals('user@example.com', EmailHelper::normalize('  User@Example.com  '));
    }

    public function test_throws_exception_when_waitlist_not_enabled_on_product(): void
    {
        $dto = new CreateWaitlistEntryDTO(
            event_id: 1,
            product_price_id: 10,
            email: 'test@example.com',
            first_name: 'Test',
            last_name: 'User',
        );

        $eventSettings = new EventSettingDomainObject;
        $eventSettings->setWaitlistEnabled(true);

        $product = Mockery::mock(ProductDomainObject::class);
        $product->shouldReceive('isOnPublicSale')->andReturn(true);
        $product->shouldReceive('getWaitlistEnabled')->andReturn(false);

        $this->expectException(ResourceConflictException::class);
        $this->expectExceptionMessage('Waitlist is not enabled for this product');

        $this->service->createEntry($dto, $eventSettings, $product, new ProductPriceDomainObject);
    }

    public function test_throws_exception_when_product_waitlist_was_never_enabled(): void
    {
        $dto = new CreateWaitlistEntryDTO(
            event_id: 1,
            product_price_id: 10,
            email: 'test@example.com',
            first_name: 'Test',
            last_name: 'User',
        );

        $eventSettings = new EventSettingDomainObject;

        $product = Mockery::mock(ProductDomainObject::class);
        $product->shouldReceive('isOnPublicSale')->andReturn(true);
        $product->shouldReceive('getWaitlistEnabled')->andReturn(null);

        $this->expectException(ResourceConflictException::class);
        $this->expectExceptionMessage('Waitlist is not enabled for this product');

        $this->service->createEntry($dto, $eventSettings, $product, new ProductPriceDomainObject);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_throws_exception_for_reserved_seating_product(): void
    {
        $dto = new CreateWaitlistEntryDTO(
            event_id: 1,
            product_price_id: 10,
            email: 'test@example.com',
            first_name: 'John',
            last_name: 'Doe',
            locale: 'en',
        );

        $product = Mockery::mock(ProductDomainObject::class);
        $product->shouldReceive('isOnPublicSale')->andReturn(true);
        $product->shouldReceive('getWaitlistEnabled')->andReturn(true);
        $product->shouldReceive('getId')->andReturn(5);

        $this->seatedProductLookup->shouldReceive('isSeated')->once()->with(5)->andReturn(true);
        $this->waitlistEntryRepository->shouldNotReceive('create');

        $this->expectException(ResourceConflictException::class);

        $this->service->createEntry($dto, new EventSettingDomainObject, $product, new ProductPriceDomainObject);
    }

    public static function restrictedPrices(): array
    {
        return [
            'hidden product' => [fn (ProductDomainObject $product, ProductPriceDomainObject $price) => $product->setIsHidden(true)],
            'product hidden without a promo code' => [fn (ProductDomainObject $product, ProductPriceDomainObject $price) => $product->setIsHiddenWithoutPromoCode(true)],
            'product sale ended' => [fn (ProductDomainObject $product, ProductPriceDomainObject $price) => $product->setSaleEndDate(now()->subDay()->toDateTimeString())],
            'product not yet on sale' => [fn (ProductDomainObject $product, ProductPriceDomainObject $price) => $product->setSaleStartDate(now()->addDay()->toDateTimeString())],
            'hidden price' => [fn (ProductDomainObject $product, ProductPriceDomainObject $price) => $price->setIsHidden(true)],
            'price sale ended' => [fn (ProductDomainObject $product, ProductPriceDomainObject $price) => $price->setSaleEndDate(now()->subDay()->toDateTimeString())],
            'price not yet on sale' => [fn (ProductDomainObject $product, ProductPriceDomainObject $price) => $price->setSaleStartDate(now()->addDay()->toDateTimeString())],
        ];
    }

    #[DataProvider('restrictedPrices')]
    public function test_refuses_to_waitlist_a_price_that_is_not_on_public_sale(callable $restrict): void
    {
        $product = (new ProductDomainObject)->setId(5)->setWaitlistEnabled(true)->setIsHiddenWithoutPromoCode(false);
        $price = (new ProductPriceDomainObject)->setId(10)->setProductId(5);
        $restrict($product, $price);

        $this->waitlistEntryRepository->shouldNotReceive('create');

        $this->expectException(ResourceConflictException::class);

        $this->service->createEntry(
            new CreateWaitlistEntryDTO(
                event_id: 1,
                product_price_id: 10,
                email: 'test@example.com',
                first_name: 'John',
                last_name: 'Doe',
                locale: 'en',
            ),
            new EventSettingDomainObject,
            $product,
            $price,
        );
    }

    public function test_a_promo_gated_product_can_be_waitlisted_with_a_code_that_unlocks_it(): void
    {
        Bus::fake();
        $product = (new ProductDomainObject)->setId(5)->setWaitlistEnabled(true)->setIsHiddenWithoutPromoCode(true);
        $promoCode = (new PromoCodeDomainObject)->setApplicableProductIds([5]);

        $this->waitlistEntryRepository->shouldReceive('lockForProductPrice');
        $this->waitlistEntryRepository->shouldReceive('findFirstWhere')->andReturnNull();
        $this->waitlistEntryRepository->shouldReceive('getMaxPosition')->andReturn(0);
        $this->waitlistEntryRepository->shouldReceive('create')->once()->andReturn(new WaitlistEntryDomainObject);

        $entry = $this->service->createEntry($this->promoDto(), new EventSettingDomainObject, $product, new ProductPriceDomainObject, $promoCode);

        $this->assertInstanceOf(WaitlistEntryDomainObject::class, $entry);
    }

    public function test_a_promo_gated_product_is_refused_with_a_code_for_other_products(): void
    {
        $product = (new ProductDomainObject)->setId(5)->setWaitlistEnabled(true)->setIsHiddenWithoutPromoCode(true);
        $promoCode = (new PromoCodeDomainObject)->setApplicableProductIds([6]);

        $this->waitlistEntryRepository->shouldNotReceive('create');
        $this->expectException(ResourceConflictException::class);

        $this->service->createEntry($this->promoDto(), new EventSettingDomainObject, $product, new ProductPriceDomainObject, $promoCode);
    }

    private function promoDto(): CreateWaitlistEntryDTO
    {
        return new CreateWaitlistEntryDTO(
            event_id: 1,
            product_price_id: 10,
            email: 'member@example.com',
            first_name: 'Member',
            locale: 'en',
            promo_code: 'MEMBERS',
        );
    }
}
