<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\Product;

use Exception;
use HiEvents\DomainObjects\Enums\CapacityChangeDirection;
use HiEvents\DomainObjects\Enums\ProductPriceType;
use HiEvents\DomainObjects\Enums\ProductQuantityAppliesTo;
use HiEvents\DomainObjects\Enums\ProductType;
use HiEvents\DomainObjects\Generated\EventSeatMapBandProductDomainObjectAbstract;
use HiEvents\DomainObjects\Interfaces\DomainObjectInterface;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\DomainObjects\ProductPriceDomainObject;
use HiEvents\Enterprise\Seating\Repository\Interfaces\EventSeatMapBandProductRepositoryInterface;
use HiEvents\Enterprise\Seating\Services\Domain\SeatedProductLookupService;
use HiEvents\Events\CapacityChangedEvent;
use HiEvents\Exceptions\CannotChangeProductTypeException;
use HiEvents\Exceptions\ResourceNotFoundException;
use HiEvents\Helper\DateHelper;
use HiEvents\Repository\Eloquent\Value\Relationship;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductRepositoryInterface;
use HiEvents\Services\Application\Handlers\Product\DTO\UpsertProductDTO;
use HiEvents\Services\Domain\Event\EventSpamCheckDispatchService;
use HiEvents\Services\Domain\Product\ProductAddonAssociationService;
use HiEvents\Services\Domain\Product\ProductPriceUpdateService;
use HiEvents\Services\Domain\ProductCategory\GetProductCategoryService;
use HiEvents\Services\Domain\Question\QuestionTicketScopeService;
use HiEvents\Services\Domain\Tax\DTO\TaxAndProductAssociateParams;
use HiEvents\Services\Domain\Tax\TaxAndProductAssociationService;
use HiEvents\Services\Infrastructure\DomainEvents\DomainEventDispatcherService;
use HiEvents\Services\Infrastructure\DomainEvents\Enums\DomainEventType;
use HiEvents\Services\Infrastructure\DomainEvents\Events\ProductEvent;
use HiEvents\Services\Infrastructure\HtmlPurifier\HtmlPurifierService;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Collection;
use Throwable;

/**
 * @todo - Move logic into a domain service
 */
class EditProductHandler
{
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly TaxAndProductAssociationService $taxAndProductAssociationService,
        private readonly DatabaseManager $databaseManager,
        private readonly ProductPriceUpdateService $priceUpdateService,
        private readonly ProductAddonAssociationService $productAddonAssociationService,
        private readonly HtmlPurifierService $purifier,
        private readonly EventRepositoryInterface $eventRepository,
        private readonly GetProductCategoryService $getProductCategoryService,
        private readonly DomainEventDispatcherService $domainEventDispatcherService,
        private readonly SeatedProductLookupService $seatedProductLookup,
        private readonly EventSeatMapBandProductRepositoryInterface $bandProductRepository,
        private readonly EventSpamCheckDispatchService $eventSpamCheckDispatchService,
        private readonly QuestionTicketScopeService $questionTicketScopeService,
    ) {}

    /**
     * @throws Throwable
     */
    public function handle(UpsertProductDTO $productsData): DomainObjectInterface
    {
        return $this->databaseManager->transaction(function () use ($productsData) {
            $where = [
                'event_id' => $productsData->event_id,
                'id' => $productsData->product_id,
            ];

            if ($this->productRepository->findFirstWhere($where) === null) {
                throw new ResourceNotFoundException(__('Product not found'));
            }

            $oldPriceQuantities = $this->getExistingPriceQuantities($productsData->product_id);

            $product = $this->updateProduct($productsData, $where);

            if ($productsData->type === ProductPriceType::FREE) {
                $this->bandProductRepository->updateWhere(
                    [EventSeatMapBandProductDomainObjectAbstract::PRICE_ADJUSTMENT => 0],
                    [EventSeatMapBandProductDomainObjectAbstract::PRODUCT_ID => $product->getId()],
                );
            }

            $this->addTaxes($product, $productsData);

            $this->productAddonAssociationService->associateAddons(
                productId: $product->getId(),
                eventId: $productsData->event_id,
                addonProductIds: $productsData->is_addon_only ? [] : ($productsData->addon_product_ids ?? []),
            );

            $this->questionTicketScopeService->syncProduct($product);

            $this->priceUpdateService->updatePrices(
                $product,
                $productsData,
                $product->getProductPrices(),
                $this->eventRepository->findById($productsData->event_id)
            );

            $this->domainEventDispatcherService->dispatch(
                new ProductEvent(
                    type: DomainEventType::PRODUCT_UPDATED,
                    productId: $product->getId(),
                )
            );

            $this->dispatchCapacityChangedEventIfQuantityChanged(
                $productsData,
                $oldPriceQuantities,
            );

            $this->eventSpamCheckDispatchService->dispatchForEvent($productsData->event_id);

            return $this->productRepository
                ->loadRelation(ProductPriceDomainObject::class)
                ->loadRelation(new Relationship(domainObject: ProductDomainObject::class, name: 'addons'))
                ->findById($product->getId());
        });
    }

    /**
     * @throws CannotChangeProductTypeException
     */
    private function updateProduct(UpsertProductDTO $productsData, array $where): ProductDomainObject
    {
        $event = $this->eventRepository->findById($productsData->event_id);

        $this->validateChangeInProductType($productsData);

        $productCategory = $this->getProductCategoryService->getCategory(
            $productsData->product_category_id,
            $productsData->event_id,
        );

        $this->productRepository->updateWhere(
            attributes: [
                'title' => $productsData->title,
                'type' => $productsData->type->name,
                'sale_start_date' => $productsData->sale_start_date
                    ? DateHelper::convertToUTC($productsData->sale_start_date, $event->getTimezone())
                    : null,
                'sale_end_date' => $productsData->sale_end_date
                    ? DateHelper::convertToUTC($productsData->sale_end_date, $event->getTimezone())
                    : null,
                'max_per_order' => $productsData->max_per_order,
                'description' => $this->purifier->purify($productsData->description),
                'min_per_order' => $productsData->min_per_order,
                'is_hidden' => $productsData->is_hidden,
                'start_collapsed' => $productsData->start_collapsed,
                'hide_before_sale_start_date' => $productsData->hide_before_sale_start_date,
                'hide_after_sale_end_date' => $productsData->hide_after_sale_end_date,
                'hide_when_sold_out' => $productsData->hide_when_sold_out,
                'sequential_tier_release_enabled' => $productsData->type === ProductPriceType::TIERED && $productsData->sequential_tier_release_enabled,
                'show_quantity_remaining' => $productsData->show_quantity_remaining,
                'is_hidden_without_promo_code' => $productsData->is_hidden_without_promo_code,
                'product_type' => $productsData->product_type->name,
                'product_category_id' => $productCategory->getId(),
                'is_highlighted' => $productsData->is_highlighted ?? false,
                'highlight_message' => $productsData->highlight_message,
                'waitlist_enabled' => $productsData->waitlist_enabled,
                'is_addon_only' => $productsData->is_addon_only ?? false,
                ...array_filter([
                    'is_transferable' => $productsData->is_transferable,
                    'is_resellable' => $productsData->is_resellable,
                ], static fn (?bool $submitted): bool => $submitted !== null),
            ],
            where: $where
        );

        return $this->productRepository
            ->loadRelation(ProductPriceDomainObject::class)
            ->findFirstWhere($where);
    }

    /**
     * @throws Exception
     */
    private function addTaxes(ProductDomainObject $product, UpsertProductDTO $productsData): void
    {
        $this->taxAndProductAssociationService->addTaxesToProduct(
            new TaxAndProductAssociateParams(
                productId: $product->getId(),
                accountId: $productsData->account_id,
                taxAndFeeIds: $productsData->tax_and_fee_ids,
            )
        );
    }

    private function getExistingPriceQuantities(int $productId): Collection
    {
        $product = $this->productRepository
            ->loadRelation(ProductPriceDomainObject::class)
            ->findById($productId);

        return $product->getProductPrices()
            ->mapWithKeys(fn (ProductPriceDomainObject $price): array => [
                $price->getId() => [
                    'quantity' => $price->getInitialQuantityAvailable(),
                    'applies_to' => $price->getQuantityAppliesTo(),
                ],
            ]);
    }

    private function dispatchCapacityChangedEventIfQuantityChanged(
        UpsertProductDTO $productsData,
        Collection $oldPriceQuantities,
    ): void {
        if ($productsData->prices === null) {
            return;
        }

        foreach ($productsData->prices as $price) {
            if ($price->id === null) {
                continue;
            }

            $old = $oldPriceQuantities->get($price->id);
            $oldQuantity = $old['quantity'] ?? null;
            $newQuantity = $price->initial_quantity_available;
            $scopeChanged = $price->quantity_applies_to !== null
                && $old !== null
                && $price->quantity_applies_to->name !== $old['applies_to'];

            $direction = match (true) {
                ($newQuantity === null && $oldQuantity !== null),
                ($newQuantity !== null && $oldQuantity !== null && $newQuantity > $oldQuantity),
                ($scopeChanged && $price->quantity_applies_to === ProductQuantityAppliesTo::OCCURRENCE) => CapacityChangeDirection::INCREASED,
                ($newQuantity !== null && $oldQuantity === null),
                ($newQuantity !== null && $oldQuantity !== null && $newQuantity < $oldQuantity),
                $scopeChanged => CapacityChangeDirection::DECREASED,
                default => null,
            };

            if ($direction === null) {
                continue;
            }

            event(new CapacityChangedEvent(
                eventId: $productsData->event_id,
                direction: $direction,
                productId: $productsData->product_id,
                productPriceId: $price->id,
                newCapacity: $price->initial_quantity_available,
            ));
        }
    }

    /**
     * @throws CannotChangeProductTypeException
     *
     * @todo - We should probably check reserved products here as well
     */
    private function validateChangeInProductType(UpsertProductDTO $productsData): void
    {
        $product = $this->productRepository
            ->loadRelation(ProductPriceDomainObject::class)
            ->findById($productsData->product_id);

        $quantitySold = $product->getProductPrices()
            ->sum(fn (ProductPriceDomainObject $price): int => $price->getQuantitySold());

        if ($product->getType() !== $productsData->type->name && $quantitySold > 0) {
            throw new CannotChangeProductTypeException(
                __('Product type cannot be changed as products have been registered for this type')
            );
        }

        $staysSeatable = $productsData->product_type === ProductType::TICKET && $productsData->type !== ProductPriceType::DONATION;
        if (! $staysSeatable && $this->seatedProductLookup->isSeated($productsData->product_id)) {
            throw new CannotChangeProductTypeException(
                __('Unlink this ticket from the seat map before making it a donation or a non-ticket product')
            );
        }
    }
}
