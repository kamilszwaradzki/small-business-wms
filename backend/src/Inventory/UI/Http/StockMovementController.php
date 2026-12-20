<?php

declare(strict_types=1);

namespace App\Inventory\UI\Http;

use App\Inventory\Application\IssueStock;
use App\Inventory\Application\ProductNotFound;
use App\Inventory\Application\QuantityMustBeWhole;
use App\Inventory\Application\ReceiveStock;
use App\Inventory\Application\TransferStock;
use App\Inventory\Application\WarehouseNotFound;
use App\Inventory\Domain\Model\InsufficientStock;
use App\Inventory\Domain\Model\InvalidMovement;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Inventory\UI\Http\Form\IssueStockData;
use App\Inventory\UI\Http\Form\IssueStockType;
use App\Inventory\UI\Http\Form\ReceiveStockData;
use App\Inventory\UI\Http\Form\ReceiveStockType;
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
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class StockMovementController extends AbstractController
{
    public function __construct(
        private readonly ProductCatalog $catalog,
        private readonly WarehouseRepository $warehouses,
        private readonly CommandBus $commandBus,
        private readonly CurrentUser $currentUser,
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
                    $this->reference($data->referenceSystem, $data->referenceId),
                    $this->currentUser->id(),
                ));

                $this->addFlash('success', 'Przyjęto towar.');

                return $this->redirectToRoute('inventory_stock_index');
            } catch (InvalidQuantity) {
                $form->get('quantity')->addError(new FormError('Podaj ilość, np. 2 albo 2,5 (najwyżej 3 miejsca po przecinku).'));
            } catch (QuantityMustBeWhole) {
                $form->get('quantity')->addError(new FormError('Ten produkt liczy się w całych sztukach.'));
            } catch (InvalidMovement) {
                $form->get('quantity')->addError(new FormError('Ilość musi być większa od zera.'));
            } catch (InvalidExternalReference|MissingReferencePart) {
                $form->get('referenceId')->addError(new FormError('Podaj system i numer dokumentu (bez spacji) albo zostaw oba pola puste.'));
            } catch (ProductNotFound) {
                $form->get('productId')->addError(new FormError('Ten produkt już nie istnieje.'));
            } catch (WarehouseNotFound) {
                $form->get('warehouseId')->addError(new FormError('Ten magazyn już nie istnieje.'));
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
                    $this->reference($data->referenceSystem, $data->referenceId),
                    $this->currentUser->id(),
                ));

                $this->addFlash('success', 'Wydano towar.');

                return $this->redirectToRoute('inventory_stock_index');
            } catch (InvalidQuantity) {
                $form->get('quantity')->addError(new FormError('Podaj ilość, np. 2 albo 2,5 (najwyżej 3 miejsca po przecinku).'));
            } catch (QuantityMustBeWhole) {
                $form->get('quantity')->addError(new FormError('Ten produkt liczy się w całych sztukach.'));
            } catch (InvalidMovement) {
                $form->get('quantity')->addError(new FormError('Ilość musi być większa od zera.'));
            } catch (InvalidExternalReference|MissingReferencePart) {
                $form->get('referenceId')->addError(new FormError('Podaj system i numer dokumentu (bez spacji) albo zostaw oba pola puste.'));
            } catch (ProductNotFound) {
                $form->get('productId')->addError(new FormError('Ten produkt już nie istnieje.'));
            } catch (WarehouseNotFound) {
                $form->get('warehouseId')->addError(new FormError('Ten magazyn już nie istnieje.'));
            } catch (InsufficientStock) {
                $form->get('quantity')->addError(new FormError('Za mało towaru na stanie.'));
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
                    $this->reference($data->referenceSystem, $data->referenceId),
                    $this->currentUser->id(),
                ));

                $this->addFlash('success', 'Przesunięto towar.');

                return $this->redirectToRoute('inventory_stock_index');
            } catch (InvalidQuantity) {
                $form->get('quantity')->addError(new FormError('Podaj ilość, np. 2 albo 2,5 (najwyżej 3 miejsca po przecinku).'));
            } catch (QuantityMustBeWhole) {
                $form->get('quantity')->addError(new FormError('Ten produkt liczy się w całych sztukach.'));
            } catch (InvalidMovement) {
                // The form already rejects the same warehouse twice, so here it is a zero quantity.
                $form->get('quantity')->addError(new FormError('Ilość musi być większa od zera.'));
            } catch (InvalidExternalReference|MissingReferencePart) {
                $form->get('referenceId')->addError(new FormError('Podaj system i numer dokumentu (bez spacji) albo zostaw oba pola puste.'));
            } catch (ProductNotFound) {
                $form->get('productId')->addError(new FormError('Ten produkt już nie istnieje.'));
            } catch (WarehouseNotFound) {
                $form->get('fromWarehouseId')->addError(new FormError('Jeden z magazynów już nie istnieje.'));
            } catch (InsufficientStock) {
                $form->get('quantity')->addError(new FormError('Za mało towaru na stanie.'));
            }
        }

        return $this->render('inventory/stock/transfer.html.twig', ['form' => $form]);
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

    private function reference(?string $system, ?string $id): ?ExternalReference
    {
        $system = trim($system ?? '');
        $id = trim($id ?? '');
        if ('' === $system && '' === $id) {
            return null;
        }
        if ('' === $system || '' === $id) {
            throw new MissingReferencePart();
        }

        return new ExternalReference($system, $id);
    }
}
