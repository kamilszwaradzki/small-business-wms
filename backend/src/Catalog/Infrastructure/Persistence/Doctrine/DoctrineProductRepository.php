<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine;

use App\Catalog\Application\SkuTaken;
use App\Catalog\Domain\Model\Product;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Repository\ProductRepository;
use App\Shared\Domain\Model\ProductId;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Override;

final readonly class DoctrineProductRepository implements ProductRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function save(Product $product): void
    {
        try {
            $this->entityManager->persist($product);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw new SkuTaken(\sprintf('SKU "%s" is already taken.', $product->sku()->value()), previous: $e);
        }
    }

    #[Override]
    public function byId(ProductId $productId): ?Product
    {
        return $this->entityManager
            ->getRepository(Product::class)
            ->findOneBy(['id' => $productId]);
    }

    #[Override]
    public function byIds(array $productIds): array
    {
        if ([] === $productIds) {
            return [];
        }

        return array_values(
            $this->entityManager
                ->getRepository(Product::class)
                ->findBy(['id' => $productIds]),
        );
    }

    #[Override]
    public function bySku(Sku $sku): ?Product
    {
        return $this->entityManager
            ->getRepository(Product::class)
            ->findOneBy(['sku.sku' => $sku->value()]);
    }

    /** @return list<Product> */
    #[Override]
    public function search(?string $query): array
    {
        $query = trim($query ?? '');
        if ('' === $query) {
            return array_values($this->entityManager
                ->getRepository(Product::class)
                ->findBy([], ['sku.sku' => 'ASC']));
        }
        $dql = 'SELECT p FROM App\Catalog\Domain\Model\Product p WHERE LOWER(p.sku.sku) LIKE :q OR LOWER(p.name) LIKE :q ORDER BY p.sku.sku ASC';
        $q = $this->entityManager->createQuery($dql);
        $q->setParameter('q', '%'.mb_strtolower(addcslashes($query, '\\%_')).'%');

        /** @var list<Product> $products */
        $products = $q->getResult();

        return $products;
    }
}
