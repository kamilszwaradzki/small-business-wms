<?php

declare(strict_types=1);

namespace App\Tests\Functional\Inventory;

use App\Catalog\Application\CreateProduct;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Identity\Domain\Model\Role;
use App\Identity\UI\Security\SecurityUser;
use App\Inventory\Application\CreateWarehouse;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\StockMovementRepository;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\WarehouseId;
use App\Tests\Functional\LogsInUsers;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class StockReceiveTest extends WebTestCase
{
    use LogsInUsers;

    private KernelBrowser $client;
    private ProductId $shrimps;
    private ProductId $boxes;
    private WarehouseId $warehouseId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->shrimps = $this->givenProduct('SHR-1', 'Shrimps', Unit::KG);
        $this->boxes = $this->givenProduct('BOX-1', 'Boxes', Unit::BOX);
        $this->warehouseId = WarehouseId::generate();
        $this->bus()->dispatch(new CreateWarehouse($this->warehouseId, new WarehouseCode('WH-POZ'), 'Poznań', null));
    }

    public function testRequiresLogin(): void
    {
        $this->client->request('GET', '/stock/receive');

        self::assertResponseRedirects('/login');
    }

    public function testReceivesStockWithReference(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->submit($this->shrimps, '2,5', 'tms', 'SHP-1');

        self::assertResponseRedirects('/stock');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Przyjęto towar.');
        self::assertSelectorTextContains('tbody', 'SHR-1 Shrimps WH-POZ 2,5 kg');

        $movements = self::getContainer()->get(StockMovementRepository::class)->forProduct($this->shrimps);
        self::assertCount(1, $movements);
        self::assertSame('tms:SHP-1', $movements[0]->reference()?->toString());
    }

    public function testRecordsWhoReceivedTheStock(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->submit($this->shrimps, '1');

        $movements = self::getContainer()->get(StockMovementRepository::class)->forProduct($this->shrimps);
        $user = $this->client->getContainer()->get('security.token_storage')->getToken()?->getUser();
        self::assertInstanceOf(SecurityUser::class, $user);
        self::assertCount(1, $movements);
        self::assertTrue($movements[0]->createdBy()->equals($user->id()));
    }

    /** @return iterable<string, array{string, ?string, ?string, string}> */
    public static function invalidInputs(): iterable
    {
        yield 'fraction of boxes' => ['boxes', '2,5', null, 'Ten produkt liczy się w całych sztukach.'];
        yield 'not a number' => ['shrimps', 'abc', null, 'Podaj ilość'];
        yield 'zero' => ['shrimps', '0', null, 'Ilość musi być większa od zera.'];
        yield 'only half of reference' => ['shrimps', '1', 'tms', 'Podaj system i numer dokumentu'];
    }

    #[DataProvider('invalidInputs')]
    public function testShowsErrorAndStoresNothing(string $product, string $quantity, ?string $system, string $error): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);
        $productId = 'boxes' === $product ? $this->boxes : $this->shrimps;

        $this->submit($productId, $quantity, $system);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="receive_stock"]', $error);
        self::assertSame([], self::getContainer()->get(StockMovementRepository::class)->forProduct($productId));
    }

    private function submit(ProductId $productId, string $quantity, ?string $system = null, ?string $id = null): void
    {
        $crawler = $this->client->request('GET', '/stock/receive');
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->selectButton('Przyjmij')->form([
            'receive_stock[productId]' => (string) $productId,
            'receive_stock[warehouseId]' => (string) $this->warehouseId,
            'receive_stock[quantity]' => $quantity,
            'receive_stock[referenceSystem]' => $system ?? '',
            'receive_stock[referenceId]' => $id ?? '',
        ]));
    }

    private function givenProduct(string $sku, string $name, Unit $unit): ProductId
    {
        $id = ProductId::generate();
        $this->bus()->dispatch(new CreateProduct($id, new Sku($sku), $name, $unit, null));

        return $id;
    }

    private function bus(): CommandBus
    {
        return self::getContainer()->get(CommandBus::class);
    }
}
