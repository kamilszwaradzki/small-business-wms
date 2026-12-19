<?php

declare(strict_types=1);

namespace App\Catalog\Application;

use App\Catalog\Domain\Repository\ProductRepository;

final readonly class UpdateProductHandler
{
    public function __construct(
        private ProductRepository $products,
    ) {
    }

    public function __invoke(UpdateProduct $command): void
    {
        $found = $this->products->byId($command->id());
        if (null === $found) {
            throw new ProductNotFound('Product is not found.');
        }

        $found->rename($command->name());
        $found->changeUnit($command->unit());
        $found->changeDescription($command->description());

        $this->products->save($found);
    }
}
