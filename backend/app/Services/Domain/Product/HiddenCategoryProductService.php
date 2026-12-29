<?php

namespace HiEvents\Services\Domain\Product;

use HiEvents\DomainObjects\Generated\ProductCategoryDomainObjectAbstract;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\Repository\Interfaces\ProductCategoryRepositoryInterface;

class HiddenCategoryProductService
{
    public function __construct(
        private readonly ProductCategoryRepositoryInterface $productCategoryRepository,
    ) {}

    public function isInHiddenCategory(ProductDomainObject $product): bool
    {
        if ($product->getProductCategoryId() === null) {
            return false;
        }

        return $this->productCategoryRepository->countWhere([
            ProductCategoryDomainObjectAbstract::ID => $product->getProductCategoryId(),
            ProductCategoryDomainObjectAbstract::IS_HIDDEN => true,
        ]) > 0;
    }
}
