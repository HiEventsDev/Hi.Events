<?php

namespace HiEvents\Services\Domain\CapacityAssignment;

use HiEvents\DomainObjects\ProductPriceDomainObject;
use HiEvents\Repository\Interfaces\ProductPriceRepositoryInterface;

class CapacityAssignmentUsedCapacityService
{
    public function __construct(
        private readonly ProductPriceRepositoryInterface $productPriceRepository,
    ) {}

    public function getUsedCapacity(array $productIds): int
    {
        $productPrices = $this->productPriceRepository->findWhereIn('product_id', $productIds);

        return $productPrices->sum(fn (ProductPriceDomainObject $productPrice): int => $productPrice->getQuantitySold());
    }
}
