<?php

namespace HiEvents\Resources\Product;

use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\Resources\Tax\TaxAndFeeResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductDomainObject
 */
class ProductResourcePublic extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getId(),
            'title' => $this->getTitle(),
            /** @var 'PAID'|'FREE'|'DONATION'|'TIERED'|'REGISTRATION' */
            'type' => $this->getType(),
            /** @var 'TICKET'|'GENERAL' */
            'product_type' => $this->getProductType(),
            'description' => $this->getDescription(),
            'max_per_order' => $this->getMaxPerOrder(),
            'min_per_order' => $this->getMinPerOrder(),
            'sale_start_date' => $this->getSaleStartDate(),
            'sale_end_date' => $this->getSaleEndDate(),
            'event_id' => $this->getEventId(),
            'is_before_sale_start_date' => $this->isBeforeSaleStartDate(),
            'is_after_sale_end_date' => $this->isAfterSaleEndDate(),
            'start_collapsed' => $this->getStartCollapsed(),
            $this->mergeWhen($this->getShowQuantityRemaining(), fn (): array => [
                'quantity_available' => $this->getQuantityAvailable(),
            ]),
            'price' => $this->when(
                $this->getProductPrices() && ! $this->isTieredType(),
                fn () => $this->getPrice(),
            ),
            'prices' => $this->when(
                (bool) $this->getProductPrices(),
                fn (): JsonResource => ProductPriceResourcePublic::collectionWithAdditionalData($this->getProductPrices(), [
                    ProductPriceResourcePublic::SHOW_QUANTITY_AVAILABLE => $this->getShowQuantityRemaining(),
                ]),
            ),
            // todo: this should be taxes_and_fees
            'taxes' => $this->when(
                (bool) $this->getTaxAndFees(),
                fn () => TaxAndFeeResource::collection($this->getTaxAndFees())
            ),
            $this->mergeWhen((bool) $this->getProductPrices(), fn (): array => [
                'is_available' => $this->isAvailable(),
                'is_sold_out' => $this->isSoldOut(),
            ]),
            'product_category_id' => $this->getProductCategoryId(),
            'is_highlighted' => $this->getIsHighlighted(),
            'highlight_message' => $this->getHighlightMessage(),
            'waitlist_enabled' => $this->getWaitlistEnabled(),
            'is_addon_only' => $this->getIsAddonOnly(),
            'is_transferable' => $this->getIsTransferable(),
            'is_resellable' => $this->getIsResellable(),
            'addon_product_ids' => $this->when(
                $this->getAddons() !== null,
                fn () => $this->getAddonProductIds(),
            ),
        ];
    }
}
