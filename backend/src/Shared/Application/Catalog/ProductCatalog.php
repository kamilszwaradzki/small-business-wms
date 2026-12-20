<?php

declare(strict_types=1);

namespace App\Shared\Application\Catalog;

use App\Shared\Domain\Model\ProductId;

interface ProductCatalog
{
    public function find(ProductId $productId): ?CatalogProduct;

    /**
     * Unknown ids are left out.
     *
     * @param list<ProductId> $productIds
     *
     * @return array<string, CatalogProduct> keyed by product id
     */
    public function findMany(array $productIds): array;
}
