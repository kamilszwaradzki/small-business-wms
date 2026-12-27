<?php

declare(strict_types=1);

namespace App\Inventory\UI\Http;

use App\Inventory\Domain\Model\MovementType;
use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Repository\StockLevelRepository;
use App\Inventory\Domain\Repository\StockMovementRepository;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Shared\Application\Catalog\ProductCatalog;
use App\Shared\Application\UserDirectory;
use App\Shared\Domain\Model\ProductId;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class StockController extends AbstractController
{
    private const MOVEMENTS_PER_PAGE = 50;

    public function __construct(
        private readonly StockLevelRepository $levels,
        private readonly StockMovementRepository $movements,
        private readonly ProductCatalog $catalog,
        private readonly WarehouseRepository $warehouses,
        private readonly UserDirectory $users,
    ) {
    }

    #[Route('/stock', name: 'inventory_stock_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('inventory/stock/index.html.twig', ['rows' => $this->rows()]);
    }

    #[Route('/stock/products/{id}', name: 'inventory_stock_product', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function product(string $id, Request $request): Response
    {
        $productId = ProductId::fromString($id);
        $product = $this->catalog->find($productId);
        if (null === $product) {
            throw $this->createNotFoundException();
        }

        // getInt() rejects text like "abc"; a broken page number should just show the first page.
        $page = filter_var($request->query->get('page'), \FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]]);
        // One more than a page tells whether an older page exists without counting them all.
        $movements = $this->movements->forProduct($productId, self::MOVEMENTS_PER_PAGE + 1, ($page - 1) * self::MOVEMENTS_PER_PAGE);
        $hasOlder = \count($movements) > self::MOVEMENTS_PER_PAGE;
        $movements = \array_slice($movements, 0, self::MOVEMENTS_PER_PAGE);

        $warehouseCodes = $this->warehouseCodes();
        $levels = [];
        foreach ($this->levels->forProduct($productId) as $level) {
            $levels[] = [
                'warehouse' => $warehouseCodes[(string) $level->warehouseId()] ?? '?',
                'onHand' => $level->onHand()->toString(),
                'reserved' => $level->reserved()->toString(),
                'available' => $level->available()->toString(),
            ];
        }
        usort($levels, static fn (array $a, array $b): int => $a['warehouse'] <=> $b['warehouse']);

        return $this->render('inventory/stock/product.html.twig', [
            'product' => $product,
            'levels' => $levels,
            'movements' => $this->history($movements, $warehouseCodes),
            'page' => $page,
            'hasOlder' => $hasOlder,
        ]);
    }

    /**
     * @param list<StockMovement>   $movements
     * @param array<string, string> $warehouseCodes
     *
     * @return list<array{occurredAt: DateTimeImmutable, type: string, quantity: string, sign: string, from: ?string, to: ?string, document: ?string, reason: ?string, author: string}>
     */
    private function history(array $movements, array $warehouseCodes): array
    {
        $authors = [];
        foreach ($movements as $movement) {
            $authors[(string) $movement->createdBy()] = $movement->createdBy();
        }
        $names = $this->users->namesFor(array_values($authors));

        $rows = [];
        foreach ($movements as $movement) {
            $from = $movement->from();
            $to = $movement->to();
            $rows[] = [
                'occurredAt' => $movement->occurredAt(),
                'type' => match ($movement->type()) {
                    MovementType::RECEIPT => 'Przyjęcie',
                    MovementType::ISSUE => 'Wydanie',
                    MovementType::TRANSFER => 'Przesunięcie',
                    MovementType::ADJUSTMENT => 'Korekta',
                },
                'quantity' => $movement->quantity()->toString(),
                // Only an adjustment can go either way; it moves stock into a warehouse or out of it.
                'sign' => MovementType::ADJUSTMENT === $movement->type() ? (null === $to ? '-' : '+') : '',
                'from' => null === $from ? null : ($warehouseCodes[(string) $from] ?? '?'),
                'to' => null === $to ? null : ($warehouseCodes[(string) $to] ?? '?'),
                'document' => $movement->reference()?->id(),
                'reason' => $movement->reason(),
                // created_by has no foreign key, so the author may be gone (ADR 0003).
                'author' => $names[(string) $movement->createdBy()] ?? 'nieznany',
            ];
        }

        return $rows;
    }

    /** @return array<string, string> warehouse id => code */
    private function warehouseCodes(): array
    {
        $codes = [];
        foreach ($this->warehouses->all() as $warehouse) {
            $codes[(string) $warehouse->id()] = $warehouse->code()->value();
        }

        return $codes;
    }

    /** @return list<array{productId: string, sku: string, name: string, warehouse: string, onHand: string, reserved: string, available: string, unit: string}> */
    private function rows(): array
    {
        $levels = $this->levels->inStock();

        $productIds = [];
        foreach ($levels as $level) {
            $productIds[(string) $level->productId()] = $level->productId();
        }
        $products = $this->catalog->findMany(array_values($productIds));
        $warehouseCodes = $this->warehouseCodes();

        $rows = [];
        foreach ($levels as $level) {
            $product = $products[(string) $level->productId()] ?? null;
            $warehouse = $warehouseCodes[(string) $level->warehouseId()] ?? null;
            if (null === $product || null === $warehouse) {
                continue;
            }

            $rows[] = [
                'productId' => (string) $product->id(),
                'sku' => $product->sku(),
                'name' => $product->name(),
                'warehouse' => $warehouse,
                'onHand' => $level->onHand()->toString(),
                'reserved' => $level->reserved()->toString(),
                'available' => $level->available()->toString(),
                'unit' => $product->unit(),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [$a['sku'], $a['warehouse']] <=> [$b['sku'], $b['warehouse']]);

        return $rows;
    }
}
