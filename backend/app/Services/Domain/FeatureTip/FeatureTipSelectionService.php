<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\FeatureTip;

use Carbon\Carbon;
use HiEvents\DomainObjects\AccountDomainObject;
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
use HiEvents\DomainObjects\Status\EventStatus;
use HiEvents\DomainObjects\Status\OrderStatus;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmOrganizerStateRepositoryInterface;
use HiEvents\Enterprise\Seating\Services\Domain\SeatedProductLookupService;
use HiEvents\Repository\Eloquent\Value\Relationship;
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
use HiEvents\Services\Domain\FeatureTip\DTO\FeatureTipDTO;
use Illuminate\Support\Collection;

class FeatureTipSelectionService
{
    private const NEARLY_SOLD_OUT_RATIO = 0.8;

    private const CHECK_IN_LIST_MAX_DAYS_AHEAD = 7;

    private const REMINDER_MIN_DAYS_AHEAD = 2;

    private const REMINDER_MAX_DAYS_AHEAD = 14;

    private const AUDIENCE_MIN_PUBLISHED_EVENTS = 2;

    private EventDomainObject $event;

    private EventSettingDomainObject $settings;

    private EventOccurrenceDomainObject $nextOccurrence;

    private AccountUserAccess $access;

    /** @var Collection<int, ProductDomainObject>|null */
    private ?Collection $products = null;

    private ?bool $hasCompletedOrders = null;

    public function __construct(
        private readonly EventOccurrenceRepositoryInterface $occurrenceRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly AttendeeRepositoryInterface $attendeeRepository,
        private readonly CheckInListRepositoryInterface $checkInListRepository,
        private readonly MessageRepositoryInterface $messageRepository,
        private readonly WidgetRepositoryInterface $widgetRepository,
        private readonly AffiliateRepositoryInterface $affiliateRepository,
        private readonly PromoCodeRepositoryInterface $promoCodeRepository,
        private readonly EventRepositoryInterface $eventRepository,
        private readonly CrmOrganizerStateRepositoryInterface $crmOrganizerStateRepository,
        private readonly FeatureFlagService $featureFlagService,
        private readonly SeatedProductLookupService $seatedProductLookup,
    ) {}

    /**
     * @param  FeatureTip[]  $dismissedTips
     */
    public function selectForEvent(
        EventDomainObject $event,
        AccountDomainObject $account,
        AccountUserAccess $access,
        array $dismissedTips,
    ): ?FeatureTipDTO {
        $settings = $event->getEventSettings();
        $nextOccurrence = $this->occurrenceRepository->findNextUnfinishedForEvent($event->getId());

        if ($settings === null || $nextOccurrence === null) {
            return null;
        }

        $this->event = $event;
        $this->settings = $settings;
        $this->nextOccurrence = $nextOccurrence;
        $this->access = $access;
        $this->products = null;
        $this->hasCompletedOrders = null;

        foreach (FeatureTip::cases() as $tip) {
            if (in_array($tip, $dismissedTips, true) || ! $this->isPermitted($tip)) {
                continue;
            }

            $selected = match ($tip) {
                FeatureTip::WAITLIST => $this->waitlist(),
                FeatureTip::CHECK_IN_LIST => $this->checkInList(),
                FeatureTip::REMINDER_MESSAGE => $account->getIsManuallyVerified() ? $this->reminderMessage() : null,
                FeatureTip::TICKET_RESALE => $this->ticketResale(),
                FeatureTip::AUDIENCE => $this->audience(),
                FeatureTip::EMBED => $this->embed(),
                FeatureTip::AFFILIATES => $this->affiliates(),
                FeatureTip::HIDDEN_TICKETS => $this->hiddenTickets(),
                FeatureTip::SEQUENTIAL_TIERS => $this->sequentialTiers(),
                FeatureTip::ADDONS => $this->addons(),
            };

            if ($selected !== null) {
                return $selected;
            }
        }

        return null;
    }

    private function isPermitted(FeatureTip $tip): bool
    {
        if (! $this->access->can(Permission::EDIT)) {
            return false;
        }

        return match ($tip) {
            FeatureTip::TICKET_RESALE => $this->access->can(Permission::ISSUE_REFUNDS),
            FeatureTip::AUDIENCE => $this->event->getOrganizerId() !== null
                && $this->access->canAccessOrganizer($this->event->getOrganizerId()),
            default => true,
        };
    }

    private function waitlist(): ?FeatureTipDTO
    {
        $tickets = $this->tickets();

        if ($tickets->contains(static fn (ProductDomainObject $product): bool => $product->getWaitlistEnabled() === true)) {
            return null;
        }

        $seatedProductIds = array_keys($this->seatedProductLookup->bandKeysByProduct($this->event->getId()));
        $candidates = $tickets->reject(
            static fn (ProductDomainObject $product): bool => $product->getIsHidden() || in_array($product->getId(), $seatedProductIds, true)
        );

        if ($candidates->isEmpty()) {
            return null;
        }

        $mostSold = $this->mostSoldTicketPrice($candidates);

        if ($mostSold !== null) {
            return new FeatureTipDTO(FeatureTip::WAITLIST, [
                'product_id' => $mostSold['product']->getId(),
                'product_name' => $mostSold['product']->getTitle(),
                'percent_sold' => $mostSold['percent_sold'],
            ]);
        }

        if ($this->occurrenceRepository->hasUpcomingAtCapacityRatio($this->event->getId(), self::NEARLY_SOLD_OUT_RATIO)) {
            return new FeatureTipDTO(FeatureTip::WAITLIST, [
                'product_id' => null,
                'product_name' => null,
                'percent_sold' => null,
            ]);
        }

        return null;
    }

    /**
     * @param  Collection<int, ProductDomainObject>  $tickets
     * @return array{product: ProductDomainObject, percent_sold: int}|null
     */
    private function mostSoldTicketPrice(Collection $tickets): ?array
    {
        $isRecurring = $this->event->getType() === EventType::RECURRING->name;
        $best = null;

        foreach ($tickets as $product) {
            /** @var ProductPriceDomainObject $price */
            foreach ($product->getProductPrices() ?? [] as $price) {
                $initial = $price->getInitialQuantityAvailable();

                if ($initial === null || $initial <= 0) {
                    continue;
                }

                if ($isRecurring && $price->getQuantityAppliesTo() !== ProductQuantityAppliesTo::EVENT->name) {
                    continue;
                }

                $ratio = $price->getQuantitySold() / $initial;

                if ($ratio >= self::NEARLY_SOLD_OUT_RATIO && ($best === null || $ratio > $best['ratio'])) {
                    $best = ['product' => $product, 'ratio' => $ratio];
                }
            }
        }

        if ($best === null) {
            return null;
        }

        return [
            'product' => $best['product'],
            'percent_sold' => (int) min(100, floor($best['ratio'] * 100)),
        ];
    }

    private function checkInList(): ?FeatureTipDTO
    {
        if ($this->hasNextOccurrenceStarted()) {
            return null;
        }

        $daysUntilStart = $this->daysUntilNextOccurrence();

        if ($daysUntilStart > self::CHECK_IN_LIST_MAX_DAYS_AHEAD
            || $this->checkInListRepository->countWhere(['event_id' => $this->event->getId(), 'is_system_default' => false]) > 0
            || $this->attendeeRepository->countWhere(['event_id' => $this->event->getId()]) === 0) {
            return null;
        }

        return new FeatureTipDTO(FeatureTip::CHECK_IN_LIST, ['days_until_start' => $daysUntilStart]);
    }

    private function reminderMessage(): ?FeatureTipDTO
    {
        if ($this->hasNextOccurrenceStarted()) {
            return null;
        }

        $daysUntilStart = $this->daysUntilNextOccurrence();

        if ($daysUntilStart < self::REMINDER_MIN_DAYS_AHEAD
            || $daysUntilStart > self::REMINDER_MAX_DAYS_AHEAD
            || ! $this->hasCompletedOrders()
            || $this->messageRepository->countWhere(['event_id' => $this->event->getId()]) > 0) {
            return null;
        }

        return new FeatureTipDTO(FeatureTip::REMINDER_MESSAGE, ['days_until_start' => $daysUntilStart]);
    }

    private function ticketResale(): ?FeatureTipDTO
    {
        if ($this->settings->getAllowTicketTransfer()
            || $this->settings->getAllowTicketResale()
            || ! $this->hasCompletedOrders()) {
            return null;
        }

        return new FeatureTipDTO(FeatureTip::TICKET_RESALE);
    }

    private function audience(): ?FeatureTipDTO
    {
        $organizerId = $this->event->getOrganizerId();

        if (! $this->featureFlagService->isEnabled(FeatureFlag::CRM, $this->event->getAccountId())
            || $this->crmOrganizerStateRepository->countWhere(['organizer_id' => $organizerId]) > 0) {
            return null;
        }

        $publishedEvents = $this->eventRepository->countWhere([
            'organizer_id' => $organizerId,
            ['status', 'in', [EventStatus::LIVE->name, EventStatus::ARCHIVED->name]],
        ]);

        if ($publishedEvents < self::AUDIENCE_MIN_PUBLISHED_EVENTS) {
            return null;
        }

        return new FeatureTipDTO(FeatureTip::AUDIENCE, [
            'organizer_id' => $organizerId,
            'event_count' => $publishedEvents,
        ]);
    }

    private function embed(): ?FeatureTipDTO
    {
        if ($this->widgetRepository->countWhere(['organizer_id' => $this->event->getOrganizerId()]) > 0) {
            return null;
        }

        return new FeatureTipDTO(FeatureTip::EMBED);
    }

    private function affiliates(): ?FeatureTipDTO
    {
        if (! $this->hasCompletedOrders()
            || $this->affiliateRepository->countWhere(['event_id' => $this->event->getId()]) > 0) {
            return null;
        }

        return new FeatureTipDTO(FeatureTip::AFFILIATES);
    }

    private function hiddenTickets(): ?FeatureTipDTO
    {
        $hasHiddenProduct = $this->products()->contains(
            static fn (ProductDomainObject $product): bool => $product->getIsHiddenWithoutPromoCode()
        );

        if ($hasHiddenProduct || $this->promoCodeRepository->countWhere(['event_id' => $this->event->getId()]) === 0) {
            return null;
        }

        return new FeatureTipDTO(FeatureTip::HIDDEN_TICKETS);
    }

    private function sequentialTiers(): ?FeatureTipDTO
    {
        $product = $this->tickets()->first(
            static fn (ProductDomainObject $product): bool => $product->getType() === ProductPriceType::TIERED->name
                && ! $product->getSequentialTierReleaseEnabled()
                && ($product->getProductPrices()?->count() ?? 0) >= 2
        );

        if ($product === null) {
            return null;
        }

        return new FeatureTipDTO(FeatureTip::SEQUENTIAL_TIERS, [
            'product_name' => $product->getTitle(),
            'tier_count' => $product->getProductPrices()->count(),
        ]);
    }

    private function addons(): ?FeatureTipDTO
    {
        $hasAddons = $this->products()->contains(
            static fn (ProductDomainObject $product): bool => $product->getIsAddonOnly() || ($product->getAddons()?->isNotEmpty() ?? false)
        );

        if ($hasAddons || $this->tickets()->isEmpty()) {
            return null;
        }

        return new FeatureTipDTO(FeatureTip::ADDONS);
    }

    private function hasNextOccurrenceStarted(): bool
    {
        return Carbon::parse($this->nextOccurrence->getStartDate(), 'UTC')->lessThanOrEqualTo(Carbon::now());
    }

    private function daysUntilNextOccurrence(): int
    {
        $timezone = $this->event->getTimezone() ?? 'UTC';
        $today = Carbon::now($timezone)->startOfDay();
        $startDay = Carbon::parse($this->nextOccurrence->getStartDate(), 'UTC')->setTimezone($timezone)->startOfDay();

        return (int) $today->diffInDays($startDay, false);
    }

    private function hasCompletedOrders(): bool
    {
        return $this->hasCompletedOrders ??= $this->orderRepository->countWhere([
            'event_id' => $this->event->getId(),
            'status' => OrderStatus::COMPLETED->name,
        ]) > 0;
    }

    /**
     * @return Collection<int, ProductDomainObject>
     */
    private function tickets(): Collection
    {
        return $this->products()->filter(
            static fn (ProductDomainObject $product): bool => $product->getProductType() === ProductType::TICKET->name
        );
    }

    /**
     * @return Collection<int, ProductDomainObject>
     */
    private function products(): Collection
    {
        return $this->products ??= $this->productRepository
            ->loadRelation(new Relationship(ProductPriceDomainObject::class))
            ->loadRelation(new Relationship(domainObject: ProductDomainObject::class, name: 'addons'))
            ->findWhere(['event_id' => $this->event->getId()]);
    }
}
