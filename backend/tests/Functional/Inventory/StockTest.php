<?php

declare(strict_types=1);

namespace App\Tests\Functional\Inventory;

use App\Catalog\Application\CreateProduct;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Identity\Domain\Model\Role;
use App\Inventory\Application\CreateWarehouse;
use App\Inventory\Application\IssueStock;
use App\Inventory\Application\ReceiveStock;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use App\Tests\Functional\LogsInUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class StockTest extends WebTestCase
{
    use LogsInUsers;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testRequiresLogin(): void
    {
        $this->client->request('GET', '/stock');

        self::assertResponseRedirects('/login');
    }

    public function testShowsStockPerProductAndWarehouse(): void
    {
        $shrimps = $this->givenProduct('SHR-1', 'Shrimps', Unit::KG);
        $boxes = $this->givenProduct('BOX-1', 'Boxes', Unit::BOX);
        $poznan = $this->givenWarehouse('WH-POZ');
        $this->receive($shrimps, $poznan, '2.5');
        $this->receive($boxes, $poznan, '40');
        $this->logIn($this->client, Role::WAREHOUSE);

        $crawler = $this->client->request('GET', '/stock');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('nav a[href="/stock"][aria-current="page"]');
        $rows = $crawler->filter('tbody tr')->each(static fn ($row): string => preg_replace('/\s+/', ' ', trim($row->text())) ?? '');
        self::assertSame([
            'BOX-1 Boxes WH-POZ 40 kartonów 0 kartonów 40 kartonów',
            'SHR-1 Shrimps WH-POZ 2,5 kg 0 kg 2,5 kg',
        ], $rows);
    }

    public function testHidesEmptiedStock(): void
    {
        $shrimps = $this->givenProduct('SHR-1', 'Shrimps', Unit::KG);
        $poznan = $this->givenWarehouse('WH-POZ');
        $this->receive($shrimps, $poznan, '1');
        $this->bus()->dispatch(new IssueStock(StockMovementId::generate(), $shrimps, $poznan, Quantity::fromString('1'), null, UserId::generate()));
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', '/stock');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Brak towaru na stanie.');
        self::assertSelectorNotExists('table');
    }

    private function givenProduct(string $sku, string $name, Unit $unit): ProductId
    {
        $id = ProductId::generate();
        $this->bus()->dispatch(new CreateProduct($id, new Sku($sku), $name, $unit, null));

        return $id;
    }

    private function givenWarehouse(string $code): WarehouseId
    {
        $id = WarehouseId::generate();
        $this->bus()->dispatch(new CreateWarehouse($id, new WarehouseCode($code), 'Warehouse '.$code, null));

        return $id;
    }

    private function receive(ProductId $productId, WarehouseId $warehouseId, string $quantity): void
    {
        $this->bus()->dispatch(new ReceiveStock(StockMovementId::generate(), $productId, $warehouseId, Quantity::fromString($quantity), null, UserId::generate()));
    }

    private function bus(): CommandBus
    {
        return self::getContainer()->get(CommandBus::class);
    }
}
