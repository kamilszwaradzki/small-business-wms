<?php

declare(strict_types=1);

namespace App\Shared\Application\Catalog;

use App\Shared\Domain\Model\ProductId;

interface ProductCatalog
{
    public function find(ProductId $productId): ?CatalogProduct;

    /**
     * @param list<ProductId> $productIds
     *
     * @return array<string, CatalogProduct> [ productId: catalogProduct ]
     */
    public function findMany(array $productIds): array;

    /** @return list<CatalogProduct> sorted by SKU */
    public function all(): array;
}
