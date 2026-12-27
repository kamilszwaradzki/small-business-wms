<?php

declare(strict_types=1);

namespace App\Tests\Functional\Inventory;

use App\Catalog\Application\CreateProduct;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Identity\Domain\Model\Role;
use App\Inventory\Application\CreateWarehouse;
use App\Inventory\Application\ReceiveStock;
use App\Inventory\Application\ReserveStock;
use App\Inventory\Domain\Model\MovementType;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\StockMovementRepository;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use App\Tests\Functional\LogsInUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class StockIssueTest extends WebTestCase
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
        $this->receive($this->shrimps, '3');
        $this->receive($this->boxes, '10');
    }

    public function testRequiresLogin(): void
    {
        $this->client->request('GET', '/stock/issue');

        self::assertResponseRedirects('/login');
    }

    public function testIssuesStockWithReference(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->submit($this->shrimps, '1', 'WZ/7/2026');

        self::assertResponseRedirects('/stock');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Wydano towar.');
        self::assertSelectorTextContains('tbody', 'SHR-1 Shrimps WH-POZ 2 kg');

        $movements = self::getContainer()->get(StockMovementRepository::class)->forProduct($this->shrimps);
        self::assertCount(2, $movements);
        self::assertSame(MovementType::ISSUE, $movements[0]->type());
        self::assertSame('manual:WZ/7/2026', $movements[0]->reference()?->toString());
    }

    public function testRejectsIssuingMoreThanOnHand(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->submit($this->shrimps, '3,5');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="issue_stock"]', 'Za mało towaru: na stanie jest tylko 3 kg.');
        self::assertCount(1, self::getContainer()->get(StockMovementRepository::class)->forProduct($this->shrimps));
    }

    public function testExplainsThatTheRestIsReserved(): void
    {
        $this->bus()->dispatch(new ReserveStock(ReservationId::generate(), $this->shrimps, $this->warehouseId, Quantity::fromString('2'), new ExternalReference('tms', 'ORD-1'), UserId::generate()));
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->submit($this->shrimps, '2');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="issue_stock"]', 'Za mało towaru: dostępne tylko 1 kg, zarezerwowane: 2 kg.');
    }

    public function testRejectsFractionOfBoxes(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->submit($this->boxes, '1,5');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="issue_stock"]', 'Ten produkt liczy się w całych sztukach.');
    }

    private function submit(ProductId $productId, string $quantity, ?string $document = null): void
    {
        $crawler = $this->client->request('GET', '/stock/issue');
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->selectButton('Wydaj')->form([
            'issue_stock[productId]' => (string) $productId,
            'issue_stock[warehouseId]' => (string) $this->warehouseId,
            'issue_stock[quantity]' => $quantity,
            'issue_stock[document]' => $document ?? '',
        ]));
    }

    private function givenProduct(string $sku, string $name, Unit $unit): ProductId
    {
        $id = ProductId::generate();
        $this->bus()->dispatch(new CreateProduct($id, new Sku($sku), $name, $unit, null));

        return $id;
    }

    private function receive(ProductId $productId, string $quantity): void
    {
        $this->bus()->dispatch(new ReceiveStock(StockMovementId::generate(), $productId, $this->warehouseId, Quantity::fromString($quantity), null, UserId::generate()));
    }

    private function bus(): CommandBus
    {
        return self::getContainer()->get(CommandBus::class);
    }
}
