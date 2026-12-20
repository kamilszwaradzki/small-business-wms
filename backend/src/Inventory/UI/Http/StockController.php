<?php

declare(strict_types=1);

namespace App\Inventory\UI\Http;

use App\Inventory\Domain\Model\Warehouse;
use App\Inventory\Domain\Repository\StockLevelRepository;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Shared\Application\Catalog\ProductCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class StockController extends AbstractController
{
    public function __construct(
        private readonly StockLevelRepository $levels,
        private readonly ProductCatalog $catalog,
        private readonly WarehouseRepository $warehouses,
    ) {
    }

    #[Route('/stock', name: 'inventory_stock_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('inventory/stock/index.html.twig', ['rows' => $this->rows()]);
    }

    /** @return list<array{sku: string, name: string, warehouse: string, quantity: string, unit: string}> */
    private function rows(): array
    {
        $levels = $this->levels->inStock();

        $productIds = [];
        foreach ($levels as $level) {
            $productIds[(string) $level->productId()] = $level->productId();
        }
        $products = $this->catalog->findMany(array_values($productIds));

        /** @var array<string, Warehouse> $warehouses */
        $warehouses = [];
        foreach ($this->warehouses->all() as $warehouse) {
            $warehouses[(string) $warehouse->id()] = $warehouse;
        }

        $rows = [];
        foreach ($levels as $level) {
            $product = $products[(string) $level->productId()] ?? null;
            $warehouse = $warehouses[(string) $level->warehouseId()] ?? null;
            if (null === $product || null === $warehouse) {
                continue;
            }

            $rows[] = [
                'sku' => $product->sku(),
                'name' => $product->name(),
                'warehouse' => $warehouse->code()->value(),
                'quantity' => $level->onHand()->toString(),
                'unit' => $product->unit(),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [$a['sku'], $a['warehouse']] <=> [$b['sku'], $b['warehouse']]);

        return $rows;
    }
}
