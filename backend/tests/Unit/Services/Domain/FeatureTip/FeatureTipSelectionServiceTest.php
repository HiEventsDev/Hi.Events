<?php

namespace Tests\Unit\Services\Domain\FeatureTip;

use Carbon\Carbon;
use HiEvents\DomainObjects\AccountDomainObject;
use HiEvents\DomainObjects\Enums\AccountUserAccessScope;
use HiEvents\DomainObjects\Enums\EventType;
use HiEvents\DomainObjects\Enums\FeatureFlag;
use HiEvents\DomainObjects\Enums\FeatureTip;
use HiEvents\DomainObjects\Enums\Permission;
use HiEvents\DomainObjects\Enums\ProductPriceType;
use HiEvents\DomainObjects\Enums\ProductQuantityAppliesTo;
use HiEvents\DomainObjects\Enums\ProductType;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\EventOccurrenceDomainObject;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\DomainObjects\ProductPriceDomainObject;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmOrganizerStateRepositoryInterface;
use HiEvents\Enterprise\Seating\Services\Domain\SeatedProductLookupService;
use HiEvents\Repository\Interfaces\AffiliateRepositoryInterface;
use HiEvents\Repository\Interfaces\AttendeeRepositoryInterface;
use HiEvents\Repository\Interfaces\CheckInListRepositoryInterface;
use HiEvents\Repository\Interfaces\EventOccurrenceRepositoryInterface;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\MessageRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductRepositoryInterface;
use HiEvents\Repository\Interfaces\PromoCodeRepositoryInterface;
use HiEvents\Repository\Interfaces\WidgetRepositoryInterface;
use HiEvents\Services\Domain\Auth\Access\AccountUserAccess;
use HiEvents\Services\Domain\FeatureFlag\FeatureFlagService;
use HiEvents\Services\Domain\FeatureTip\FeatureTipSelectionService;
use Illuminate\Support\Collection;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class FeatureTipSelectionServiceTest extends TestCase
{
    private const array EDITOR = [Permission::EDIT];

    private const array EDITOR_WITH_REFUNDS = [Permission::EDIT, Permission::ISSUE_REFUNDS];

    private MockInterface|EventOccurrenceRepositoryInterface $occurrenceRepository;

    private MockInterface|ProductRepositoryInterface $productRepository;

    private MockInterface|OrderRepositoryInterface $orderRepository;

    private MockInterface|AttendeeRepositoryInterface $attendeeRepository;

    private MockInterface|CheckInListRepositoryInterface $checkInListRepository;

    private MockInterface|MessageRepositoryInterface $messageRepository;

    private MockInterface|WidgetRepositoryInterface $widgetRepository;

    private MockInterface|AffiliateRepositoryInterface $affiliateRepository;

    private MockInterface|PromoCodeRepositoryInterface $promoCodeRepository;

    private MockInterface|EventRepositoryInterface $eventRepository;

    private MockInterface|CrmOrganizerStateRepositoryInterface $crmOrganizerStateRepository;

    private MockInterface|FeatureFlagService $featureFlagService;

    private MockInterface|SeatedProductLookupService $seatedProductLookup;

    private FeatureTipSelectionService $service;

    private int $nextProductId = 100;

    private EventSettingDomainObject $settings;

    private Collection $products;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-01 12:00:00');

        $this->occurrenceRepository = Mockery::mock(EventOccurrenceRepositoryInterface::class);
        $this->productRepository = Mockery::mock(ProductRepositoryInterface::class);
        $this->orderRepository = Mockery::mock(OrderRepositoryInterface::class);
        $this->attendeeRepository = Mockery::mock(AttendeeRepositoryInterface::class);
        $this->checkInListRepository = Mockery::mock(CheckInListRepositoryInterface::class);
        $this->messageRepository = Mockery::mock(MessageRepositoryInterface::class);
        $this->widgetRepository = Mockery::mock(WidgetRepositoryInterface::class);
        $this->affiliateRepository = Mockery::mock(AffiliateRepositoryInterface::class);
        $this->promoCodeRepository = Mockery::mock(PromoCodeRepositoryInterface::class);
        $this->eventRepository = Mockery::mock(EventRepositoryInterface::class);
        $this->crmOrganizerStateRepository = Mockery::mock(CrmOrganizerStateRepositoryInterface::class);
        $this->featureFlagService = Mockery::mock(FeatureFlagService::class);
        $this->seatedProductLookup = Mockery::mock(SeatedProductLookupService::class);

        $this->settings = (new EventSettingDomainObject)
            ->setAllowTicketTransfer(false)
            ->setAllowTicketResale(false);
        $this->products = collect();

        $this->occurrenceRepository->shouldReceive('findNextUnfinishedForEvent')->andReturn($this->occurrenceInDays(30))->byDefault();
        $this->occurrenceRepository->shouldReceive('hasUpcomingAtCapacityRatio')->andReturnFalse()->byDefault();
        $this->productRepository->shouldReceive('loadRelation')->andReturnSelf();
        $this->productRepository->shouldReceive('findWhere')->andReturnUsing(fn () => $this->products);
        $this->orderRepository->shouldReceive('countWhere')->andReturn(0)->byDefault();
        $this->attendeeRepository->shouldReceive('countWhere')->andReturn(0)->byDefault();
        $this->checkInListRepository->shouldReceive('countWhere')->andReturn(0)->byDefault();
        $this->messageRepository->shouldReceive('countWhere')->andReturn(0)->byDefault();
        $this->widgetRepository->shouldReceive('countWhere')->andReturn(1)->byDefault();
        $this->affiliateRepository->shouldReceive('countWhere')->andReturn(0)->byDefault();
        $this->promoCodeRepository->shouldReceive('countWhere')->andReturn(0)->byDefault();
        $this->eventRepository->shouldReceive('countWhere')->andReturn(1)->byDefault();
        $this->crmOrganizerStateRepository->shouldReceive('countWhere')->andReturn(0)->byDefault();
        $this->featureFlagService->shouldReceive('isEnabled')->with(FeatureFlag::CRM, 3)->andReturnFalse()->byDefault();
        $this->seatedProductLookup->shouldReceive('bandKeysByProduct')->with(1)->andReturn([])->byDefault();

        $this->service = new FeatureTipSelectionService(
            $this->occurrenceRepository,
            $this->productRepository,
            $this->orderRepository,
            $this->attendeeRepository,
            $this->checkInListRepository,
            $this->messageRepository,
            $this->widgetRepository,
            $this->affiliateRepository,
            $this->promoCodeRepository,
            $this->eventRepository,
            $this->crmOrganizerStateRepository,
            $this->featureFlagService,
            $this->seatedProductLookup,
        );
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();
        parent::tearDown();
    }

    public function test_members_without_edit_get_no_tip(): void
    {
        $this->widgetRepository->shouldReceive('countWhere')->andReturn(0);

        $this->assertNull($this->select([Permission::VIEW_FINANCIALS]));
    }

    public function test_no_tip_once_the_event_has_no_unfinished_dates(): void
    {
        $this->occurrenceRepository->shouldReceive('findNextUnfinishedForEvent')->andReturnNull();
        $this->widgetRepository->shouldReceive('countWhere')->andReturn(0);

        $this->assertNull($this->select(self::EDITOR));
    }

    public function test_dismissed_tips_are_skipped_for_the_next_eligible_one(): void
    {
        $this->widgetRepository->shouldReceive('countWhere')->andReturn(0);
        $this->products = collect([$this->ticket('GA', [$this->price(500, 10)])]);

        $this->assertSame(FeatureTip::EMBED, $this->select(self::EDITOR)?->tip);
        $this->assertSame(FeatureTip::ADDONS, $this->select(self::EDITOR, [FeatureTip::EMBED])?->tip);
    }

    public function test_waitlist_tip_picks_the_most_sold_ticket(): void
    {
        $this->products = collect([
            $this->ticket('GA', [$this->price(100, 81)]),
            $this->ticket('VIP', [$this->price(20, 19)]),
        ]);

        $tip = $this->select(self::EDITOR);

        $this->assertSame(FeatureTip::WAITLIST, $tip?->tip);
        $this->assertSame(['product_id' => $this->products[1]->getId(), 'product_name' => 'VIP', 'percent_sold' => 95], $tip->context);
    }

    public function test_waitlist_tip_is_skipped_once_any_ticket_has_a_waitlist(): void
    {
        $this->products = collect([
            $this->ticket('GA', [$this->price(100, 100)]),
            $this->ticket('VIP', [$this->price(100, 10)])->setWaitlistEnabled(true),
        ]);

        $this->assertNotSame(FeatureTip::WAITLIST, $this->select(self::EDITOR)?->tip);
    }

    public function test_waitlist_tip_ignores_hidden_and_reserved_seating_tickets(): void
    {
        $hidden = $this->ticket('Crew', [$this->price(10, 10)])->setIsHidden(true);
        $seated = $this->ticket('Stalls', [$this->price(10, 10)]);
        $this->products = collect([$hidden, $seated]);
        $this->seatedProductLookup->shouldReceive('bandKeysByProduct')->with(1)->andReturn([$seated->getId() => ['front']]);

        $this->assertNotSame(FeatureTip::WAITLIST, $this->select(self::EDITOR)?->tip);
    }

    public function test_recurring_events_ignore_per_date_price_quantities(): void
    {
        $this->products = collect([$this->ticket('GA', [$this->price(10, 10)])]);

        $this->assertNotSame(FeatureTip::WAITLIST, $this->select(self::EDITOR, eventType: EventType::RECURRING)?->tip);
    }

    public function test_recurring_events_suggest_the_waitlist_when_a_date_is_filling_up(): void
    {
        $this->occurrenceRepository->shouldReceive('hasUpcomingAtCapacityRatio')->andReturnTrue();
        $this->products = collect([$this->ticket('GA', [$this->price(null, 0)])]);

        $tip = $this->select(self::EDITOR, eventType: EventType::RECURRING);

        $this->assertSame(FeatureTip::WAITLIST, $tip?->tip);
        $this->assertSame(['product_id' => null, 'product_name' => null, 'percent_sold' => null], $tip->context);
    }

    public function test_check_in_list_tip_shows_in_the_week_before_the_event(): void
    {
        $this->attendeeRepository->shouldReceive('countWhere')->andReturn(12);
        $this->occurrenceRepository->shouldReceive('findNextUnfinishedForEvent')->andReturn($this->occurrenceInDays(3));

        $tip = $this->select(self::EDITOR);

        $this->assertSame(FeatureTip::CHECK_IN_LIST, $tip?->tip);
        $this->assertSame(['days_until_start' => 3], $tip->context);
    }

    public function test_check_in_list_tip_ignores_the_default_list_every_event_gets(): void
    {
        $this->attendeeRepository->shouldReceive('countWhere')->andReturn(12);
        $this->occurrenceRepository->shouldReceive('findNextUnfinishedForEvent')->andReturn($this->occurrenceInDays(3));
        $this->checkInListRepository->shouldReceive('countWhere')
            ->with(['event_id' => 1, 'is_system_default' => false])
            ->andReturn(0);

        $this->assertSame(FeatureTip::CHECK_IN_LIST, $this->select(self::EDITOR)?->tip);
    }

    public function test_date_based_tips_are_skipped_once_the_event_has_started(): void
    {
        $this->attendeeRepository->shouldReceive('countWhere')->andReturn(12);
        $this->orderRepository->shouldReceive('countWhere')->andReturn(5);
        $started = (new EventOccurrenceDomainObject)
            ->setId(10)
            ->setStartDate(Carbon::now()->subDay()->toDateTimeString())
            ->setEndDate(Carbon::now()->addDay()->toDateTimeString());
        $this->occurrenceRepository->shouldReceive('findNextUnfinishedForEvent')->andReturn($started);

        $tip = $this->select(self::EDITOR)?->tip;

        $this->assertNotSame(FeatureTip::CHECK_IN_LIST, $tip);
        $this->assertNotSame(FeatureTip::REMINDER_MESSAGE, $tip);
    }

    public function test_check_in_list_tip_waits_until_the_week_before(): void
    {
        $this->attendeeRepository->shouldReceive('countWhere')->andReturn(12);
        $this->occurrenceRepository->shouldReceive('findNextUnfinishedForEvent')->andReturn($this->occurrenceInDays(8));

        $this->assertNotSame(FeatureTip::CHECK_IN_LIST, $this->select(self::EDITOR)?->tip);
    }

    public function test_reminder_tip_needs_sales_and_a_verified_account(): void
    {
        $this->orderRepository->shouldReceive('countWhere')->andReturn(5);
        $this->occurrenceRepository->shouldReceive('findNextUnfinishedForEvent')->andReturn($this->occurrenceInDays(10));

        $this->assertSame(FeatureTip::REMINDER_MESSAGE, $this->select(self::EDITOR)?->tip);
        $this->assertNotSame(FeatureTip::REMINDER_MESSAGE, $this->select(self::EDITOR, accountVerified: false)?->tip);
    }

    public function test_resale_tip_needs_the_refund_permission(): void
    {
        $this->orderRepository->shouldReceive('countWhere')->andReturn(5);

        $this->assertSame(FeatureTip::TICKET_RESALE, $this->select(self::EDITOR_WITH_REFUNDS)?->tip);
        $this->assertSame(FeatureTip::AFFILIATES, $this->select(self::EDITOR)?->tip);
    }

    public function test_audience_tip_shows_once_an_organizer_has_published_a_few_events(): void
    {
        $this->featureFlagService->shouldReceive('isEnabled')->with(FeatureFlag::CRM, 3)->andReturnTrue();
        $this->eventRepository->shouldReceive('countWhere')->andReturn(4);

        $tip = $this->select(self::EDITOR);

        $this->assertSame(FeatureTip::AUDIENCE, $tip?->tip);
        $this->assertSame(['organizer_id' => 2, 'event_count' => 4], $tip->context);
    }

    public function test_audience_tip_is_skipped_for_members_without_organizer_access(): void
    {
        $this->featureFlagService->shouldReceive('isEnabled')->with(FeatureFlag::CRM, 3)->andReturnTrue();
        $this->eventRepository->shouldReceive('countWhere')->andReturn(4);

        $eventOnlyMember = new AccountUserAccess(AccountUserAccessScope::RESTRICTED, self::EDITOR, eventIds: [1], parentOrganizerIds: [2]);

        $this->assertNotSame(FeatureTip::AUDIENCE, $this->selectWithAccess($eventOnlyMember)?->tip);
    }

    public function test_audience_tip_waits_for_a_second_published_event(): void
    {
        $this->featureFlagService->shouldReceive('isEnabled')->with(FeatureFlag::CRM, 3)->andReturnTrue();

        $this->assertNotSame(FeatureTip::AUDIENCE, $this->select(self::EDITOR)?->tip);
    }

    public function test_audience_tip_needs_the_crm_feature_and_an_organizer_that_has_not_opened_it(): void
    {
        $this->eventRepository->shouldReceive('countWhere')->andReturn(4);

        $this->assertNotSame(FeatureTip::AUDIENCE, $this->select(self::EDITOR)?->tip);

        $this->featureFlagService->shouldReceive('isEnabled')->with(FeatureFlag::CRM, 3)->andReturnTrue();
        $this->crmOrganizerStateRepository->shouldReceive('countWhere')->andReturn(1);

        $this->assertNotSame(FeatureTip::AUDIENCE, $this->select(self::EDITOR)?->tip);
    }

    public function test_hidden_tickets_tip_needs_promo_codes_and_no_hidden_ticket(): void
    {
        $this->promoCodeRepository->shouldReceive('countWhere')->andReturn(2);
        $this->products = collect([$this->ticket('GA', [$this->price(500, 10)])]);

        $this->assertSame(FeatureTip::HIDDEN_TICKETS, $this->select(self::EDITOR)?->tip);

        $this->products->first()->setIsHiddenWithoutPromoCode(true);

        $this->assertNotSame(FeatureTip::HIDDEN_TICKETS, $this->select(self::EDITOR)?->tip);
    }

    public function test_sequential_tiers_tip_names_the_tiered_ticket(): void
    {
        $tiered = $this->ticket('Festival pass', [$this->price(null, 0), $this->price(null, 0), $this->price(null, 0)])
            ->setType(ProductPriceType::TIERED->name)
            ->setSequentialTierReleaseEnabled(false);
        $this->products = collect([$tiered]);

        $tip = $this->select(self::EDITOR);

        $this->assertSame(FeatureTip::SEQUENTIAL_TIERS, $tip?->tip);
        $this->assertSame(['product_name' => 'Festival pass', 'tier_count' => 3], $tip->context);
    }

    public function test_addons_tip_is_skipped_once_an_addon_exists(): void
    {
        $ticket = $this->ticket('GA', [$this->price(500, 10)]);
        $this->products = collect([$ticket]);

        $this->assertSame(FeatureTip::ADDONS, $this->select(self::EDITOR)?->tip);

        $ticket->setAddons(collect([$this->ticket('Parking', [])]));

        $this->assertNull($this->select(self::EDITOR));
    }

    /**
     * @param  Permission[]  $permissions
     * @param  FeatureTip[]  $dismissed
     */
    private function select(
        array $permissions,
        array $dismissed = [],
        EventType $eventType = EventType::SINGLE,
        bool $accountVerified = true,
    ) {
        return $this->selectWithAccess(
            new AccountUserAccess(AccountUserAccessScope::ACCOUNT, $permissions),
            $dismissed,
            $eventType,
            $accountVerified,
        );
    }

    /**
     * @param  FeatureTip[]  $dismissed
     */
    private function selectWithAccess(
        AccountUserAccess $access,
        array $dismissed = [],
        EventType $eventType = EventType::SINGLE,
        bool $accountVerified = true,
    ) {
        $event = (new EventDomainObject)
            ->setId(1)
            ->setAccountId(3)
            ->setOrganizerId(2)
            ->setTimezone('UTC')
            ->setType($eventType->name)
            ->setEventSettings($this->settings);

        $account = (new AccountDomainObject)->setIsManuallyVerified($accountVerified);

        return $this->service->selectForEvent($event, $account, $access, $dismissed);
    }

    private function occurrenceInDays(int $days): EventOccurrenceDomainObject
    {
        return (new EventOccurrenceDomainObject)
            ->setId(10)
            ->setStartDate(Carbon::now()->addDays($days)->toDateTimeString());
    }

    private function ticket(string $title, array $prices): ProductDomainObject
    {
        return (new ProductDomainObject)
            ->setId($this->nextProductId++)
            ->setTitle($title)
            ->setIsHidden(false)
            ->setWaitlistEnabled(false)
            ->setProductType(ProductType::TICKET->name)
            ->setType(ProductPriceType::PAID->name)
            ->setIsHiddenWithoutPromoCode(false)
            ->setIsAddonOnly(false)
            ->setSequentialTierReleaseEnabled(false)
            ->setProductPrices(collect($prices));
    }

    private function price(?int $initial, int $sold): ProductPriceDomainObject
    {
        return (new ProductPriceDomainObject)
            ->setInitialQuantityAvailable($initial)
            ->setQuantitySold($sold)
            ->setQuantityAppliesTo(ProductQuantityAppliesTo::OCCURRENCE->name);
    }
}
