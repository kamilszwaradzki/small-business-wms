<?php

declare(strict_types=1);

namespace App\Catalog\UI\Http;

use App\Catalog\Application\CreateProduct;
use App\Catalog\Application\ProductNotFound;
use App\Catalog\Application\SkuTaken;
use App\Catalog\Application\UpdateProduct;
use App\Catalog\Domain\Model\InvalidDescription;
use App\Catalog\Domain\Model\InvalidName;
use App\Catalog\Domain\Model\InvalidSku;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Repository\ProductRepository;
use App\Catalog\UI\Http\Form\ProductData;
use App\Catalog\UI\Http\Form\ProductType;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\Model\ProductId;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ProductController extends AbstractController
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly CommandBus $commandBus,
    ) {
    }

    #[Route('/products', name: 'catalog_product_index', methods: ['GET'])]
    public function index(#[MapQueryParameter] ?string $q = null): Response
    {
        return $this->render('catalog/product/index.html.twig', [
            'products' => $this->products->search($q),
            'q' => trim($q ?? ''),
            'unitLabels' => UnitLabel::all(),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/products/new', name: 'catalog_product_new', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $data = new ProductData();
        $form = $this->createForm(ProductType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->unit);
            try {
                $this->commandBus->dispatch(new CreateProduct(
                    ProductId::generate(),
                    new Sku($data->sku ?? ''),
                    $data->name ?? '',
                    $data->unit,
                    $data->description,
                ));

                $this->addFlash('success', 'Produkt został dodany.');

                return $this->redirectToRoute('catalog_product_index');
            } catch (SkuTaken) {
                $form->get('sku')->addError(new FormError('Ten SKU jest już zajęty.'));
            } catch (InvalidSku) {
                $form->get('sku')->addError(new FormError('Nieprawidłowy SKU.'));
            } catch (InvalidName) {
                $form->get('name')->addError(new FormError('Nieprawidłowa nazwa.'));
            } catch (InvalidDescription) {
                $form->get('description')->addError(new FormError('Nieprawidłowy opis.'));
            }
        }

        return $this->render('catalog/product/new.html.twig', ['form' => $form]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/products/{id}/edit', name: 'catalog_product_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $product = $this->products->byId(ProductId::fromString($id));
        if (null === $product) {
            throw $this->createNotFoundException();
        }

        $data = ProductData::fromProduct($product);
        $form = $this->createForm(ProductType::class, $data, ['is_edit' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->unit);
            try {
                $this->commandBus->dispatch(new UpdateProduct($product->id(), $data->name ?? '', $data->unit, $data->description));

                $this->addFlash('success', 'Zmiany zostały zapisane.');

                return $this->redirectToRoute('catalog_product_index');
            } catch (ProductNotFound) {
                throw $this->createNotFoundException();
            } catch (InvalidName) {
                $form->get('name')->addError(new FormError('Nieprawidłowa nazwa.'));
            } catch (InvalidDescription) {
                $form->get('description')->addError(new FormError('Nieprawidłowy opis.'));
            }
        }

        return $this->render('catalog/product/edit.html.twig', ['form' => $form, 'product' => $product]);
    }
}
