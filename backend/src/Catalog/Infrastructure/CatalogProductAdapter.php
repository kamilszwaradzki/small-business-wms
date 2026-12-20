<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure;

use App\Catalog\Domain\Model\Unit;
use App\Catalog\Domain\Repository\ProductRepository;
use App\Shared\Application\Catalog\CatalogProduct;
use App\Shared\Application\Catalog\ProductCatalog;
use App\Shared\Domain\Model\ProductId;
use Override;

final readonly class CatalogProductAdapter implements ProductCatalog
{
    public function __construct(
        private ProductRepository $products,
    ) {
    }

    #[Override]
    public function find(ProductId $productId): ?CatalogProduct
    {
        $product = $this->products->byId($productId);

        if (null === $product) {
            return null;
        }

        return new CatalogProduct(
            $product->id(),
            \in_array($product->unit(), [Unit::PCS, Unit::BOX], true),
        );
    }
}
