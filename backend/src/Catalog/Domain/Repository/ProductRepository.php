<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Repository;

use App\Catalog\Domain\Model\Product;
use App\Catalog\Domain\Model\Sku;
use App\Shared\Domain\Model\ProductId;

interface ProductRepository
{
    public function save(Product $product): void;

    public function byId(ProductId $productId): ?Product;

    /**
     * @param list<ProductId> $productIds
     *
     * @return list<Product>
     */
    public function byIds(array $productIds): array;

    public function bySku(Sku $sku): ?Product;

    /** @return list<Product> */
    public function search(?string $query): array;
}
