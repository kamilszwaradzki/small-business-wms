<?php

declare(strict_types=1);

namespace App\Inventory\UI\Http;

use App\Inventory\Application\AdjustStock;
use App\Inventory\Application\CountStock;
use App\Inventory\Application\IssueStock;
use App\Inventory\Application\ProductNotFound;
use App\Inventory\Application\QuantityMustBeWhole;
use App\Inventory\Application\ReceiveStock;
use App\Inventory\Application\ReserveStock;
use App\Inventory\Application\StockAlreadyMatches;
use App\Inventory\Application\TransferStock;
use App\Inventory\Application\WarehouseNotFound;
use App\Inventory\Domain\Model\InsufficientStock;
use App\Inventory\Domain\Model\InvalidMovement;
use App\Inventory\Domain\Model\InvalidReservation;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Inventory\UI\Http\Form\AdjustStockData;
use App\Inventory\UI\Http\Form\AdjustStockType;
use App\Inventory\UI\Http\Form\CountStockData;
use App\Inventory\UI\Http\Form\CountStockType;
use App\Inventory\UI\Http\Form\IssueStockData;
use App\Inventory\UI\Http\Form\IssueStockType;
use App\Inventory\UI\Http\Form\ReceiveStockData;
use App\Inventory\UI\Http\Form\ReceiveStockType;
use App\Inventory\UI\Http\Form\ReserveStockData;
use App\Inventory\UI\Http\Form\ReserveStockType;
use App\Inventory\UI\Http\Form\TransferStockData;
use App\Inventory\UI\Http\Form\TransferStockType;
use App\Shared\Application\Catalog\ProductCatalog;
use App\Shared\Application\CommandBus;
use App\Shared\Application\CurrentUser;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\InvalidExternalReference;
use App\Shared\Domain\Model\InvalidQuantity;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\WarehouseId;
use Exception;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

final class StockMovementController extends AbstractController
{
    private const MANUAL_SYSTEM = 'manual';

    public function __construct(
        private readonly ProductCatalog $catalog,
        private readonly WarehouseRepository $warehouses,
        private readonly CommandBus $commandBus,
        private readonly CurrentUser $currentUser,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/stock/receive', name: 'inventory_stock_receive', methods: ['GET', 'POST'])]
    public function receive(Request $request): Response
    {
        $data = new ReceiveStockData();
        $form = $this->createForm(ReceiveStockType::class, $data, [
            'products' => $this->productChoices(),
            'warehouses' => $this->warehouseChoices(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->commandBus->dispatch(new ReceiveStock(
                    StockMovementId::generate(),
                    ProductId::fromString($data->productId ?? ''),
                    WarehouseId::fromString($data->warehouseId ?? ''),
                    Quantity::fromString($data->quantity ?? ''),
                    $this->reference($data->document),
                    $this->currentUser->id(),
                ));

                $this->addFlash('success', 'Przyjęto towar.');

                return $this->redirectToRoute('inventory_stock_index');
            } catch (Exception $e) {
                if (!$this->addMovementError($form, $e)) {
                    throw $e;
                }
            }
        }

        return $this->render('inventory/stock/receive.html.twig', ['form' => $form]);
    }

    #[Route('/stock/issue', name: 'inventory_stock_issue', methods: ['GET', 'POST'])]
    public function issue(Request $request): Response
    {
        $data = new IssueStockData();
        $form = $this->createForm(IssueStockType::class, $data, [
            'products' => $this->productChoices(),
            'warehouses' => $this->warehouseChoices(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->commandBus->dispatch(new IssueStock(
                    StockMovementId::generate(),
                    ProductId::fromString($data->productId ?? ''),
                    WarehouseId::fromString($data->warehouseId ?? ''),
                    Quantity::fromString($data->quantity ?? ''),
                    $this->reference($data->document),
                    $this->currentUser->id(),
                ));

                $this->addFlash('success', 'Wydano towar.');

                return $this->redirectToRoute('inventory_stock_index');
            } catch (Exception $e) {
                if (!$this->addMovementError($form, $e)) {
                    throw $e;
                }
            }
        }

        return $this->render('inventory/stock/issue.html.twig', ['form' => $form]);
    }

    #[Route('/stock/transfer', name: 'inventory_stock_transfer', methods: ['GET', 'POST'])]
    public function transfer(Request $request): Response
    {
        $data = new TransferStockData();
        $form = $this->createForm(TransferStockType::class, $data, [
            'products' => $this->productChoices(),
            'warehouses' => $this->warehouseChoices(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->commandBus->dispatch(new TransferStock(
                    StockMovementId::generate(),
                    ProductId::fromString($data->productId ?? ''),
                    WarehouseId::fromString($data->fromWarehouseId ?? ''),
                    WarehouseId::fromString($data->toWarehouseId ?? ''),
                    Quantity::fromString($data->quantity ?? ''),
                    $this->reference($data->document),
                    $this->currentUser->id(),
                ));

                $this->addFlash('success', 'Przesunięto towar.');

                return $this->redirectToRoute('inventory_stock_index');
            } catch (Exception $e) {
                if (!$this->addMovementError($form, $e, 'fromWarehouseId', 'Jeden z magazynów już nie istnieje.')) {
                    throw $e;
                }
            }
        }

        return $this->render('inventory/stock/transfer.html.twig', ['form' => $form]);
    }

    #[Route('/reservations/new', name: 'inventory_reservation_new', methods: ['GET', 'POST'])]
    public function reserve(Request $request): Response
    {
        $data = new ReserveStockData();
        $form = $this->createForm(ReserveStockType::class, $data, [
            'products' => $this->productChoices(),
            'warehouses' => $this->warehouseChoices(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->commandBus->dispatch(new ReserveStock(
                    ReservationId::generate(),
                    ProductId::fromString($data->productId ?? ''),
                    WarehouseId::fromString($data->warehouseId ?? ''),
                    Quantity::fromString($data->quantity ?? ''),
                    new ExternalReference(self::MANUAL_SYSTEM, $data->document ?? ''),
                    $this->currentUser->id(),
                ));

                $this->addFlash('success', 'Zarezerwowano towar.');

                return $this->redirectToRoute('inventory_reservation_index');
            } catch (Exception $e) {
                if (!$this->addMovementError($form, $e)) {
                    throw $e;
                }
            }
        }

        return $this->render('inventory/reservation/new.html.twig', ['form' => $form]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/stock/adjust', name: 'inventory_stock_adjust', methods: ['GET', 'POST'])]
    public function adjust(Request $request): Response
    {
        $data = new AdjustStockData();
        $form = $this->createForm(AdjustStockType::class, $data, [
            'products' => $this->productChoices(),
            'warehouses' => $this->warehouseChoices(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->commandBus->dispatch(new AdjustStock(
                    StockMovementId::generate(),
                    ProductId::fromString($data->productId ?? ''),
                    WarehouseId::fromString($data->warehouseId ?? ''),
                    Quantity::fromString($data->quantity ?? ''),
                    AdjustStockData::UP === $data->direction,
                    $data->reason ?? '',
                    $this->currentUser->id(),
                ));

                $this->addFlash('success', 'Zapisano korektę.');

                return $this->redirectToRoute('inventory_stock_index');
            } catch (Exception $e) {
                if (!$this->addMovementError($form, $e)) {
                    throw $e;
                }
            }
        }

        return $this->render('inventory/stock/adjust.html.twig', ['form' => $form]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/stock/count', name: 'inventory_stock_count', methods: ['GET', 'POST'])]
    public function count(Request $request): Response
    {
        $data = new CountStockData();
        $form = $this->createForm(CountStockType::class, $data, [
            'products' => $this->productChoices(),
            'warehouses' => $this->warehouseChoices(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->commandBus->dispatch(new CountStock(
                    StockMovementId::generate(),
                    ProductId::fromString($data->productId ?? ''),
                    WarehouseId::fromString($data->warehouseId ?? ''),
                    Quantity::fromString($data->counted ?? ''),
                    $data->note,
                    $this->currentUser->id(),
                ));

                $this->addFlash('success', 'Zapisano stan z inwentaryzacji.');

                return $this->redirectToRoute('inventory_stock_index');
            } catch (StockAlreadyMatches) {
                $this->addFlash('warning', 'Stan się zgadza, nic nie zapisano.');

                return $this->redirectToRoute('inventory_stock_index');
            } catch (Exception $e) {
                if (!$this->addMovementError($form, $e, quantityField: 'counted')) {
                    throw $e;
                }
            }
        }

        return $this->render('inventory/stock/count.html.twig', ['form' => $form]);
    }

    /**
     * Shows a known movement error next to the field it is about.
     *
     * @param FormInterface<mixed> $form
     *
     * @return bool false when the exception is not a movement error and has to be rethrown
     */
    private function addMovementError(
        FormInterface $form,
        Exception $e,
        string $warehouseField = 'warehouseId',
        string $warehouseMessage = 'Ten magazyn już nie istnieje.',
        string $quantityField = 'quantity',
    ): bool {
        [$field, $message] = match (true) {
            $e instanceof InvalidQuantity => [$quantityField, 'Podaj ilość, np. 2 albo 2,5 (najwyżej 3 miejsca po przecinku).'],
            $e instanceof QuantityMustBeWhole => [$quantityField, 'Ten produkt liczy się w całych sztukach.'],
            $e instanceof InvalidMovement, $e instanceof InvalidReservation => [$quantityField, 'Ilość musi być większa od zera.'],
            $e instanceof InsufficientStock => [$quantityField, $this->insufficientStockMessage($e, $form)],
            $e instanceof ProductNotFound => ['productId', 'Ten produkt już nie istnieje.'],
            $e instanceof WarehouseNotFound => [$warehouseField, $warehouseMessage],
            $e instanceof InvalidExternalReference => ['document', 'Numer dokumentu: bez spacji i polskich liter, najwyżej 64 znaki.'],
            default => [null, null],
        };

        if (null === $field || !$form->has($field)) {
            return false;
        }
        $form->get($field)->addError(new FormError($message));

        return true;
    }

    /** @param FormInterface<mixed> $form */
    private function insufficientStockMessage(InsufficientStock $e, FormInterface $form): string
    {
        $productId = $form->has('productId') ? $form->get('productId')->getData() : null;
        $product = \is_string($productId) ? $this->catalog->find(ProductId::fromString($productId)) : null;
        $format = fn (Quantity $quantity): string => null === $product
            ? str_replace('.', ',', $quantity->toString())
            : str_replace('.', ',', $quantity->toString()).' '.$this->translator->trans($product->unit(), ['count' => (float) $quantity->toString()], 'units');

        return $e->reserved->isZero()
            ? \sprintf('Za mało towaru: na stanie jest tylko %s.', $format($e->available))
            : \sprintf('Za mało towaru: dostępne tylko %s, zarezerwowane: %s.', $format($e->available), $format($e->reserved));
    }

    /** @return array<string, string> label => product id */
    private function productChoices(): array
    {
        $choices = [];
        foreach ($this->catalog->all() as $product) {
            $choices[$product->sku().' · '.$product->name()] = (string) $product->id();
        }

        return $choices;
    }

    /** @return array<string, string> label => warehouse id */
    private function warehouseChoices(): array
    {
        $choices = [];
        foreach ($this->warehouses->all() as $warehouse) {
            $choices[$warehouse->code()->value().' · '.$warehouse->name()] = (string) $warehouse->id();
        }

        return $choices;
    }

    /** Documents typed in by hand; other systems send their own system name through the API. */
    private function reference(?string $document): ?ExternalReference
    {
        $document = trim($document ?? '');

        return '' === $document ? null : new ExternalReference(self::MANUAL_SYSTEM, $document);
    }
}
