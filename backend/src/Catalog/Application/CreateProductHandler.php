<?php

declare(strict_types=1);

namespace App\Catalog\Application;

use App\Catalog\Domain\Model\Product;
use App\Catalog\Domain\Repository\ProductRepository;

final readonly class CreateProductHandler
{
    public function __construct(
        private ProductRepository $products,
    ) {
    }

    public function __invoke(CreateProduct $command): void
    {
        $found = $this->products->bySku($command->sku());
        if (null !== $found) {
            throw new SkuTaken('SKU "'.$command->sku()->value().'" is already taken.');
        }

        $product = new Product(
            $command->id(),
            $command->sku(),
            $command->name(),
            $command->unit(),
            $command->description()
        );

        $this->products->save($product);
    }
}
