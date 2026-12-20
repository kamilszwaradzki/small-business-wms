<?php

declare(strict_types=1);

namespace App\Shared\Application\Catalog;

use App\Shared\Domain\Model\ProductId;

interface ProductCatalog
{
    public function find(ProductId $productId): ?CatalogProduct;
}
