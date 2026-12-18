<?php

declare(strict_types=1);

namespace App\Inventory\UI\Http;

use App\Inventory\Application\CreateWarehouse;
use App\Inventory\Application\CreateWarehouseHandler;
use App\Inventory\Application\UpdateWarehouse;
use App\Inventory\Application\UpdateWarehouseHandler;
use App\Inventory\Application\WarehouseCodeTaken;
use App\Inventory\Application\WarehouseNotFound;
use App\Inventory\Domain\Model\InvalidAddress;
use App\Inventory\Domain\Model\InvalidName;
use App\Inventory\Domain\Model\InvalidWarehouseCode;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Inventory\UI\Http\Form\WarehouseData;
use App\Inventory\UI\Http\Form\WarehouseType;
use App\Shared\Domain\Model\WarehouseId;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class WarehouseController extends AbstractController
{
    public function __construct(private readonly WarehouseRepository $warehouses)
    {
    }

    #[Route('/warehouses', name: 'inventory_warehouse_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('inventory/warehouse/index.html.twig', [
            'warehouses' => $this->warehouses->all(),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/warehouses/new', name: 'inventory_warehouse_new', methods: ['GET', 'POST'])]
    public function create(Request $request, CreateWarehouseHandler $createWarehouse): Response
    {
        $data = new WarehouseData();
        $form = $this->createForm(WarehouseType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $createWarehouse(new CreateWarehouse(
                    WarehouseId::generate(),
                    new WarehouseCode($data->code ?? ''),
                    $data->name ?? '',
                    $data->address,
                ));

                $this->addFlash('success', 'Magazyn został dodany.');

                return $this->redirectToRoute('inventory_warehouse_index');
            } catch (WarehouseCodeTaken) {
                $form->get('code')->addError(new FormError('Ten kod jest już zajęty.'));
            } catch (InvalidWarehouseCode $e) {
                $form->get('code')->addError(new FormError($e->getMessage()));
            } catch (InvalidName $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            } catch (InvalidAddress $e) {
                $form->get('address')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('inventory/warehouse/new.html.twig', ['form' => $form]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/warehouses/{id}/edit', name: 'inventory_warehouse_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request, UpdateWarehouseHandler $updateWarehouse): Response
    {
        $warehouse = $this->warehouses->byId(WarehouseId::fromString($id));
        if (null === $warehouse) {
            throw $this->createNotFoundException();
        }

        $data = WarehouseData::fromWarehouse($warehouse);
        $form = $this->createForm(WarehouseType::class, $data, ['is_edit' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $updateWarehouse(new UpdateWarehouse($warehouse->id(), $data->name ?? '', $data->address));

                $this->addFlash('success', 'Zmiany zostały zapisane.');

                return $this->redirectToRoute('inventory_warehouse_index');
            } catch (WarehouseNotFound) {
                throw $this->createNotFoundException();
            } catch (InvalidName $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            } catch (InvalidAddress $e) {
                $form->get('address')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('inventory/warehouse/edit.html.twig', ['form' => $form, 'warehouse' => $warehouse]);
    }
}
