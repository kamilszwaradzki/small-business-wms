<?php

declare(strict_types=1);

namespace App\Tests\Functional\Inventory;

use App\Catalog\Application\CreateProduct;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Identity\Domain\Model\Role;
use App\Inventory\Application\CreateWarehouse;
use App\Inventory\Application\ReceiveStock;
use App\Inventory\Domain\Model\MovementType;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\StockMovementRepository;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use App\Tests\Functional\LogsInUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class StockAdjustTest extends WebTestCase
{
    use LogsInUsers;

    private KernelBrowser $client;
    private ProductId $shrimps;
    private WarehouseId $warehouseId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->shrimps = ProductId::generate();
        $this->bus()->dispatch(new CreateProduct($this->shrimps, new Sku('SHR-1'), 'Shrimps', Unit::KG, null));
        $this->warehouseId = WarehouseId::generate();
        $this->bus()->dispatch(new CreateWarehouse($this->warehouseId, new WarehouseCode('WH-POZ'), 'Poznań', null));
        $this->bus()->dispatch(new ReceiveStock(StockMovementId::generate(), $this->shrimps, $this->warehouseId, Quantity::fromString('3'), null, UserId::generate()));
    }

    public function testWarehouseUserCannotAdjust(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', '/stock');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href="/stock/adjust"]');

        $this->client->request('GET', '/stock/adjust');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminAdjustsUpWithReason(): void
    {
        $this->logIn($this->client, Role::ADMIN);

        $this->submit('up', '1', 'found in stocktake');

        self::assertResponseRedirects('/stock');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Zapisano korektę.');
        self::assertSelectorTextContains('tbody', 'SHR-1 Shrimps WH-POZ 4 kg');

        $movements = self::getContainer()->get(StockMovementRepository::class)->forProduct($this->shrimps);
        self::assertCount(2, $movements);
        self::assertSame(MovementType::ADJUSTMENT, $movements[0]->type());
        self::assertSame('found in stocktake', $movements[0]->reason());
    }

    public function testAdminAdjustsDown(): void
    {
        $this->logIn($this->client, Role::ADMIN);

        $this->submit('down', '0,5', 'damaged');

        self::assertResponseRedirects('/stock');
        $this->client->followRedirect();
        self::assertSelectorTextContains('tbody', 'SHR-1 Shrimps WH-POZ 2,5 kg');
    }

    public function testRejectsAdjustingDownBelowZero(): void
    {
        $this->logIn($this->client, Role::ADMIN);

        $this->submit('down', '5', 'damaged');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="adjust_stock"]', 'Za mało towaru: na stanie jest tylko 3 kg.');
        $this->assertOnlyTheReceipt();
    }

    public function testRejectsBlankReason(): void
    {
        $this->logIn($this->client, Role::ADMIN);

        $this->submit('up', '1', '   ');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="adjust_stock"]', 'Podaj powód korekty.');
        $this->assertOnlyTheReceipt();
    }

    private function submit(string $direction, string $quantity, string $reason): void
    {
        $crawler = $this->client->request('GET', '/stock/adjust');
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->selectButton('Zapisz korektę')->form([
            'adjust_stock[productId]' => (string) $this->shrimps,
            'adjust_stock[warehouseId]' => (string) $this->warehouseId,
            'adjust_stock[direction]' => $direction,
            'adjust_stock[quantity]' => $quantity,
            'adjust_stock[reason]' => $reason,
        ]));
    }

    private function assertOnlyTheReceipt(): void
    {
        self::assertCount(1, self::getContainer()->get(StockMovementRepository::class)->forProduct($this->shrimps));
    }

    private function bus(): CommandBus
    {
        return self::getContainer()->get(CommandBus::class);
    }
}
