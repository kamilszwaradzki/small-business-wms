<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure;

use App\Catalog\Domain\Model\Product;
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

        return null === $product ? null : self::toCatalogProduct($product);
    }

    #[Override]
    public function findMany(array $productIds): array
    {
        $found = [];
        foreach ($this->products->byIds($productIds) as $product) {
            $found[(string) $product->id()] = self::toCatalogProduct($product);
        }

        return $found;
    }

    #[Override]
    public function all(): array
    {
        return array_map(self::toCatalogProduct(...), $this->products->search(null));
    }

    private static function toCatalogProduct(Product $product): CatalogProduct
    {
        return new CatalogProduct(
            $product->id(),
            \in_array($product->unit(), [Unit::PCS, Unit::BOX], true),
            $product->sku()->value(),
            $product->name(),
            $product->unit()->value,
        );
    }
}
