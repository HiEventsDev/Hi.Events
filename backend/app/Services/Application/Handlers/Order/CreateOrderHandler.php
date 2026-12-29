<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\Order;

use HiEvents\DomainObjects\AffiliateDomainObject;
use HiEvents\DomainObjects\Enums\ProductType;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\Generated\AffiliateDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\ProductDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\PromoCodeDomainObjectAbstract;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\OrderItemDomainObject;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\DomainObjects\PromoCodeDomainObject;
use HiEvents\DomainObjects\Status\AffiliateStatus;
use HiEvents\DomainObjects\Status\EventStatus;
use HiEvents\DomainObjects\WidgetDomainObject;
use HiEvents\Enterprise\Seating\Services\Domain\SeatClaimService;
use HiEvents\Enterprise\Seating\Services\Domain\SeatingEventLockService;
use HiEvents\Exceptions\EventNotOpenForOrdersException;
use HiEvents\Exceptions\ResourceNotFoundException;
use HiEvents\Repository\Interfaces\AffiliateRepositoryInterface;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductRepositoryInterface;
use HiEvents\Repository\Interfaces\PromoCodeRepositoryInterface;
use HiEvents\Repository\Interfaces\WidgetRepositoryInterface;
use HiEvents\Services\Application\Handlers\Order\DTO\CreateOrderPublicDTO;
use HiEvents\Services\Domain\EventOccurrence\OccurrencePurchaseEligibilityService;
use HiEvents\Services\Domain\Order\DTO\ProcessedOrderItemDTO;
use HiEvents\Services\Domain\Order\OrderItemProcessingService;
use HiEvents\Services\Domain\Order\OrderManagementService;
use HiEvents\Services\Domain\Product\AvailableProductQuantitiesFetchService;
use HiEvents\Services\Domain\Product\DTO\AvailableProductQuantitiesDTO;
use HiEvents\Services\Domain\Product\DTO\AvailableProductQuantitiesResponseDTO;
use HiEvents\Services\Domain\PromoCode\PromoCodeUsageValidationService;
use HiEvents\Services\Domain\TicketResale\DTO\ResaleDemandDTO;
use HiEvents\Services\Domain\TicketResale\ResaleClaimService;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Throwable;

class CreateOrderHandler
{
    public function __construct(
        private readonly EventRepositoryInterface $eventRepository,
        private readonly PromoCodeRepositoryInterface $promoCodeRepository,
        private readonly PromoCodeUsageValidationService $promoCodeUsageValidationService,
        private readonly AffiliateRepositoryInterface $affiliateRepository,
        private readonly OrderManagementService $orderManagementService,
        private readonly OrderItemProcessingService $orderItemProcessingService,
        private readonly AvailableProductQuantitiesFetchService $availableProductQuantitiesFetchService,
        private readonly OccurrencePurchaseEligibilityService $occurrencePurchaseEligibilityService,
        private readonly DatabaseManager $databaseManager,
        private readonly SeatClaimService $seatClaimService,
        private readonly SeatingEventLockService $seatingEventLock,
        private readonly WidgetRepositoryInterface $widgetRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ResaleClaimService $resaleClaimService,
    ) {}

    /**
     * @throws Throwable
     */
    public function handle(
        int $eventId,
        CreateOrderPublicDTO $createOrderPublicDTO,
        bool $deleteExistingOrdersForSession = true
    ): OrderDomainObject {
        return $this->databaseManager->transaction(function () use ($eventId, $createOrderPublicDTO, $deleteExistingOrdersForSession) {
            $this->seatingEventLock->lock($eventId);

            $event = $this->eventRepository
                ->loadRelation(EventSettingDomainObject::class)
                ->findById($eventId);

            $this->validateEventStatus($event, $createOrderPublicDTO);

            if ($deleteExistingOrdersForSession) {
                $this->orderManagementService->deleteExistingOrders($eventId, $createOrderPublicDTO->session_identifier);
            }

            $promoCode = $this->getPromoCode($createOrderPublicDTO, $eventId);
            $this->assertPromoCodeGatedProductsUnlocked($eventId, $createOrderPublicDTO, $promoCode);
            $affiliate = $this->getAffiliate($createOrderPublicDTO, $eventId);
            $widget = $this->getWidget($createOrderPublicDTO, $event);

            $resaleDemand = $this->validateProductAvailability($eventId, $createOrderPublicDTO);

            $order = $this->orderManagementService->createNewOrder(
                eventId: $eventId,
                event: $event,
                timeOutMinutes: $event->getEventSettings()?->getOrderTimeoutInMinutes(),
                locale: $createOrderPublicDTO->order_locale,
                promoCode: $promoCode,
                affiliate: $affiliate,
                sessionId: $createOrderPublicDTO->session_identifier,
                widget: $widget,
            );

            $orderItems = $this->orderItemProcessingService->process(
                order: $order,
                productsOrderDetails: $createOrderPublicDTO->products,
                event: $event,
                promoCode: $promoCode,
            );

            $this->seatClaimService->claimForOrderItems($order, $orderItems, enforceSelectionRules: true);

            $items = $orderItems->map(fn (ProcessedOrderItemDTO $item): OrderItemDomainObject => $item->order_item);

            return $this->orderManagementService
                ->updateOrderTotals(
                    $this->resaleClaimService->claimForOrder($order, $event->getEventSettings(), $items, $resaleDemand),
                    $items,
                )
                ->setHoldsResaleListing($resaleDemand->isNotEmpty());
        });
    }

    private function getPromoCode(CreateOrderPublicDTO $createOrderPublicDTO, int $eventId): ?PromoCodeDomainObject
    {
        if ($createOrderPublicDTO->promo_code === null) {
            return null;
        }

        $promoCode = $this->promoCodeRepository->findFirstWhere([
            PromoCodeDomainObjectAbstract::CODE => strtolower(trim($createOrderPublicDTO->promo_code)),
            PromoCodeDomainObjectAbstract::EVENT_ID => $eventId,
        ]);

        if (! $this->promoCodeUsageValidationService->isPromoCodeUsable($promoCode)) {
            return null;
        }

        return $promoCode;
    }

    /**
     * @throws ResourceNotFoundException
     * @throws ValidationException
     */
    private function assertPromoCodeGatedProductsUnlocked(int $eventId, CreateOrderPublicDTO $createOrderPublicDTO, ?PromoCodeDomainObject $promoCode): void
    {
        $lockedProduct = $this->productRepository
            ->findWhereIn(
                field: ProductDomainObjectAbstract::ID,
                values: $createOrderPublicDTO->products->pluck('product_id')->unique()->values()->all(),
                additionalWhere: [ProductDomainObjectAbstract::EVENT_ID => $eventId],
            )
            ->first(fn (ProductDomainObject $product): bool => $product->getIsHiddenWithoutPromoCode()
                && ! ($promoCode && $promoCode->appliesToProduct($product)));

        if ($lockedProduct === null) {
            return;
        }

        if ($promoCode === null && $createOrderPublicDTO->promo_code !== null) {
            throw ValidationException::withMessages([
                'promo_code' => __('This promo code is invalid'),
            ]);
        }

        throw new ResourceNotFoundException(
            __('Product with id :id not found', ['id' => $lockedProduct->getId()])
        );
    }

    private function getAffiliate(CreateOrderPublicDTO $createOrderPublicDTO, int $eventId): ?AffiliateDomainObject
    {
        if ($createOrderPublicDTO->affiliate_code === null) {
            return null;
        }

        return $this->affiliateRepository->findFirstWhere([
            AffiliateDomainObjectAbstract::CODE => strtoupper(trim($createOrderPublicDTO->affiliate_code)),
            AffiliateDomainObjectAbstract::EVENT_ID => $eventId,
            AffiliateDomainObjectAbstract::STATUS => AffiliateStatus::ACTIVE->value,
        ]);
    }

    private function getWidget(CreateOrderPublicDTO $createOrderPublicDTO, EventDomainObject $event): ?WidgetDomainObject
    {
        if ($createOrderPublicDTO->widget_id === null || trim($createOrderPublicDTO->widget_id) === '') {
            return null;
        }

        return $this->widgetRepository->findForOrderAttribution(
            shortId: trim($createOrderPublicDTO->widget_id),
            eventId: $event->getId(),
            organizerId: $event->getOrganizerId(),
        );
    }

    /**
     * @throws EventNotOpenForOrdersException
     */
    public function validateEventStatus(EventDomainObject $event, CreateOrderPublicDTO $createOrderPublicDTO): void
    {
        if ($event->getStatus() === EventStatus::PENDING_MANUAL_REVIEW->name) {
            throw new EventNotOpenForOrdersException(
                __('This event is not live.')
            );
        }

        if (! $createOrderPublicDTO->can_order_unpublished_event && $event->getStatus() !== EventStatus::LIVE->name) {
            throw new EventNotOpenForOrdersException(
                __('This event is not live.')
            );
        }
    }

    /**
     * @return Collection<int, ResaleDemandDTO>
     *
     * @throws ValidationException
     */
    private function validateProductAvailability(int $eventId, CreateOrderPublicDTO $createOrderPublicDTO): Collection
    {
        $productsByOccurrence = $createOrderPublicDTO->products->groupBy(
            fn (DTO\ProductOrderDetailsDTO $p): ?int => $p->event_occurrence_id
        );

        $resaleDemand = collect();

        foreach ($productsByOccurrence as $occurrenceId => $products) {
            $availability = $this->availableProductQuantitiesFetchService
                ->getAvailableProductQuantities(
                    $eventId,
                    ignoreCache: true,
                    eventOccurrenceId: $occurrenceId ?: null,
                    includeResaleStock: (bool) $occurrenceId,
                );

            $requestedQuantities = $this->requestedQuantities($products);
            $resaleUnits = $this->resaleUnits($requestedQuantities, $availability);

            if ($occurrenceId) {
                $this->occurrencePurchaseEligibilityService->assertOccurrencePurchasable(
                    eventId: $eventId,
                    occurrenceId: (int) $occurrenceId,
                    additionalQuantity: $this->sumTicketQuantities($products, $availability) - array_sum($resaleUnits),
                    occurrence: $availability->occurrence,
                    reservedQuantity: $availability->occurrenceReservedQuantity,
                );
            }

            $this->assertQuantitiesAvailable($requestedQuantities, $availability, $resaleUnits);

            foreach ($resaleUnits as $priceId => $quantity) {
                $resaleDemand->push(new ResaleDemandDTO(
                    product_price_id: $priceId,
                    event_occurrence_id: (int) $occurrenceId,
                    quantity: $quantity,
                ));
            }
        }

        if ($productsByOccurrence->count() > 1) {
            $this->assertQuantitiesAvailable(
                $this->requestedQuantities($createOrderPublicDTO->products),
                $this->availableProductQuantitiesFetchService->getAvailableProductQuantities($eventId, ignoreCache: true),
                $resaleDemand
                    ->groupBy(fn (ResaleDemandDTO $line): int => $line->product_price_id)
                    ->map(fn (Collection $lines) => $lines->sum(fn (ResaleDemandDTO $line): int => $line->quantity))
                    ->all(),
                ignoreSeats: true,
            );
        }

        return $resaleDemand;
    }

    /**
     * @return array<int, array<int, int>> product id => price id => quantity
     */
    private function requestedQuantities(Collection $products): array
    {
        $requestedQuantities = [];
        foreach ($products as $product) {
            foreach ($product->quantities as $priceQuantity) {
                if ($priceQuantity->quantity <= 0) {
                    continue;
                }

                $requestedQuantities[$product->product_id][$priceQuantity->price_id] =
                    ($requestedQuantities[$product->product_id][$priceQuantity->price_id] ?? 0) + $priceQuantity->quantity;
            }
        }

        return $requestedQuantities;
    }

    /**
     * @param  array<int, array<int, int>>  $requestedQuantities
     * @return array<int, int> price id => units that only listed tickets can supply
     */
    private function resaleUnits(array $requestedQuantities, AvailableProductQuantitiesResponseDTO $availability): array
    {
        $resaleUnits = [];
        foreach ($requestedQuantities as $priceQuantities) {
            foreach ($priceQuantities as $priceId => $requestedQuantity) {
                $units = $availability->resaleUnitsNeeded($priceId, $requestedQuantity);
                if ($units > 0) {
                    $resaleUnits[$priceId] = $units;
                }
            }
        }

        return $resaleUnits;
    }

    /**
     * @param  array<int, array<int, int>>  $requestedQuantities
     * @param  array<int, int>  $resaleUnits
     *
     * @throws ValidationException
     */
    private function assertQuantitiesAvailable(
        array $requestedQuantities,
        AvailableProductQuantitiesResponseDTO $availability,
        array $resaleUnits,
        bool $ignoreSeats = false,
    ): void {
        foreach ($requestedQuantities as $productId => $priceQuantities) {
            foreach ($priceQuantities as $priceId => $requestedQuantity) {
                $priceAvailability = $availability->productQuantities
                    ->where('product_id', $productId)
                    ->where('price_id', $priceId)
                    ->first();
                $available = $ignoreSeats
                    ? $priceAvailability?->quantity_available_before_seats ?? $priceAvailability?->quantity_available ?? 0
                    : $priceAvailability?->quantity_available ?? 0;

                if ($requestedQuantity - ($resaleUnits[$priceId] ?? 0) > $available - ($priceAvailability?->resale_quantity_available ?? 0)) {
                    throw ValidationException::withMessages([
                        'products' => __('Not enough products available. Please try again.'),
                    ]);
                }
            }
        }

        $quantityByProductId = array_map(
            fn (array $priceQuantities): int|float => array_sum($priceQuantities) - array_sum(array_intersect_key($resaleUnits, $priceQuantities)),
            $requestedQuantities,
        );

        if ($availability->firstOverflowingPool($quantityByProductId) !== null) {
            throw ValidationException::withMessages([
                'products' => __('Not enough products available. Please try again.'),
            ]);
        }
    }

    private function sumTicketQuantities(Collection $products, AvailableProductQuantitiesResponseDTO $availability): int
    {
        $ticketProductIds = $availability->productQuantities
            ->filter(fn (AvailableProductQuantitiesDTO $dto): bool => $dto->product_type === ProductType::TICKET->name)
            ->pluck('product_id')
            ->unique()
            ->all();

        return (int) $products
            ->filter(fn (DTO\ProductOrderDetailsDTO $product): bool => in_array($product->product_id, $ticketProductIds, true))
            ->sum(fn (DTO\ProductOrderDetailsDTO $product) => $product->quantities->sum('quantity'));
    }
}
