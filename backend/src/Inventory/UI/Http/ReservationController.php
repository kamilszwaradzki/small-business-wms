<?php

declare(strict_types=1);

namespace App\Inventory\UI\Http;

use App\Inventory\Application\FulfilReservation;
use App\Inventory\Application\ReleaseReservation;
use App\Inventory\Application\ReservationNotFound;
use App\Inventory\Domain\Model\ReservationAlreadyClosed;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Repository\ReservationRepository;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Shared\Application\Catalog\ProductCatalog;
use App\Shared\Application\CommandBus;
use App\Shared\Application\CurrentUser;
use App\Shared\Application\UserDirectory;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class ReservationController extends AbstractController
{
    public function __construct(
        private readonly ReservationRepository $reservations,
        private readonly ProductCatalog $catalog,
        private readonly WarehouseRepository $warehouses,
        private readonly UserDirectory $users,
        private readonly CommandBus $commandBus,
        private readonly CurrentUser $currentUser,
    ) {
    }

    #[Route('/reservations', name: 'inventory_reservation_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('inventory/reservation/index.html.twig', ['rows' => $this->rows()]);
    }

    #[Route('/reservations/{id}/release', name: 'inventory_reservation_release', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function release(string $id, Request $request): Response
    {
        $this->assertCsrfToken('release-reservation-'.$id, $request);

        try {
            $this->commandBus->dispatch(new ReleaseReservation(ReservationId::fromString($id)));
            $this->addFlash('success', 'Zwolniono rezerwację.');
        } catch (ReservationNotFound) {
            throw $this->createNotFoundException();
        } catch (ReservationAlreadyClosed) {
            $this->addFlash('warning', 'Ta rezerwacja jest już zamknięta.');
        }

        return $this->redirectToRoute('inventory_reservation_index');
    }

    #[Route('/reservations/{id}/fulfil', name: 'inventory_reservation_fulfil', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function fulfil(string $id, Request $request): Response
    {
        $this->assertCsrfToken('fulfil-reservation-'.$id, $request);

        try {
            $this->commandBus->dispatch(new FulfilReservation(ReservationId::fromString($id), StockMovementId::generate(), $this->currentUser->id()));
            $this->addFlash('success', 'Wydano zarezerwowany towar.');
        } catch (ReservationNotFound) {
            throw $this->createNotFoundException();
        } catch (ReservationAlreadyClosed) {
            $this->addFlash('warning', 'Ta rezerwacja jest już zamknięta.');
        }

        return $this->redirectToRoute('inventory_reservation_index');
    }

    private function assertCsrfToken(string $tokenId, Request $request): void
    {
        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /** @return list<array{id: string, order: string, productId: string, sku: string, name: string, unit: string, warehouse: string, quantity: string, createdAt: DateTimeImmutable, author: string}> */
    private function rows(): array
    {
        $reservations = $this->reservations->active();

        $productIds = [];
        $authors = [];
        foreach ($reservations as $reservation) {
            $productIds[(string) $reservation->productId()] = $reservation->productId();
            $authors[(string) $reservation->createdBy()] = $reservation->createdBy();
        }
        $products = $this->catalog->findMany(array_values($productIds));
        $names = $this->users->namesFor(array_values($authors));
        $warehouseCodes = [];
        foreach ($this->warehouses->all() as $warehouse) {
            $warehouseCodes[(string) $warehouse->id()] = $warehouse->code()->value();
        }

        $rows = [];
        foreach ($reservations as $reservation) {
            $product = $products[(string) $reservation->productId()] ?? null;
            $warehouse = $warehouseCodes[(string) $reservation->warehouseId()] ?? null;
            if (null === $product || null === $warehouse) {
                continue;
            }

            $rows[] = [
                'id' => (string) $reservation->id(),
                'order' => $reservation->reference()->id(),
                'productId' => (string) $product->id(),
                'sku' => $product->sku(),
                'name' => $product->name(),
                'unit' => $product->unit(),
                'warehouse' => $warehouse,
                'quantity' => $reservation->quantity()->toString(),
                'createdAt' => $reservation->createdAt(),
                // created_by has no foreign key, so the author may be gone (ADR 0003).
                'author' => $names[(string) $reservation->createdBy()] ?? 'nieznany',
            ];
        }

        return $rows;
    }
}
