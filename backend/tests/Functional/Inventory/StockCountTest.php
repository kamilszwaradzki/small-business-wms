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
use App\Inventory\Domain\Model\ReservationStatus;
use App\Inventory\Domain\Model\StockMovement;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\ReservationRepository;
use App\Inventory\Domain\Repository\StockLevelRepository;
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

final class StockCountTest extends WebTestCase
{
    use LogsInUsers;

    private KernelBrowser $client;
    private ProductId $boxes;
    private WarehouseId $warehouseId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->boxes = ProductId::generate();
        $this->bus()->dispatch(new CreateProduct($this->boxes, new Sku('BOX-1'), 'Boxes', Unit::PCS, null));
        $this->warehouseId = WarehouseId::generate();
        $this->bus()->dispatch(new CreateWarehouse($this->warehouseId, new WarehouseCode('WH-POZ'), 'Poznań', null));
        $this->bus()->dispatch(new ReceiveStock(StockMovementId::generate(), $this->boxes, $this->warehouseId, Quantity::fromString('3'), null, UserId::generate()));
    }

    public function testWarehouseUserCannotCount(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', '/stock');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href="/stock/count"]');

        $this->client->request('GET', '/stock/count');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminSetsCountedStock(): void
    {
        $this->logIn($this->client, Role::ADMIN);

        $this->submit('7', 'yearly stocktake');

        self::assertResponseRedirects('/stock');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Zapisano stan z inwentaryzacji.');
        self::assertSelectorTextContains('tbody', 'BOX-1 Boxes WH-POZ 7 szt.');

        $movements = $this->movements();
        self::assertCount(2, $movements);
        self::assertSame(MovementType::ADJUSTMENT, $movements[0]->type());
        self::assertSame('4', $movements[0]->quantity()->toString());
        self::assertSame('Inwentaryzacja: yearly stocktake', $movements[0]->reason());
    }

    public function testAdminCountsZero(): void
    {
        $this->logIn($this->client, Role::ADMIN);

        $this->submit('0');

        self::assertResponseRedirects('/stock');
        $this->client->followRedirect();
        // The table leaves out empty stock, so the row is gone.
        self::assertSelectorTextNotContains('main', 'BOX-1');

        $movements = $this->movements();
        self::assertCount(2, $movements);
        self::assertSame('3', $movements[0]->quantity()->toString());
        self::assertTrue($this->warehouseId->equals($movements[0]->from() ?? self::fail('No source warehouse.')));
    }

    public function testCountBelowReservedStockReleasesYoungestReservation(): void
    {
        $older = ReservationId::generate();
        $younger = ReservationId::generate();
        $this->bus()->dispatch(new ReserveStock($older, $this->boxes, $this->warehouseId, Quantity::fromString('1'), new ExternalReference('tms', 'ORD-1'), UserId::generate()));
        $this->bus()->dispatch(new ReserveStock($younger, $this->boxes, $this->warehouseId, Quantity::fromString('2'), new ExternalReference('tms', 'ORD-2'), UserId::generate()));
        $this->logIn($this->client, Role::ADMIN);

        $this->submit('1');

        self::assertResponseRedirects('/stock');
        $reservations = self::getContainer()->get(ReservationRepository::class);
        self::assertTrue($reservations->byId($older)?->isActive());
        self::assertSame(ReservationStatus::RELEASED, $reservations->byId($younger)?->status());
        $level = self::getContainer()->get(StockLevelRepository::class)->forProduct($this->boxes)[0];
        self::assertSame('1', $level->onHand()->toString());
        self::assertSame('1', $level->reserved()->toString());
    }

    public function testMatchingCountStoresNothing(): void
    {
        $this->logIn($this->client, Role::ADMIN);

        $this->submit('3');

        self::assertResponseRedirects('/stock');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-warning', 'Stan się zgadza, nic nie zapisano.');
        self::assertCount(1, $this->movements());
    }

    public function testRejectsFractionOfPieces(): void
    {
        $this->logIn($this->client, Role::ADMIN);

        $this->submit('2,5');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="count_stock"]', 'Ten produkt liczy się w całych sztukach.');
        self::assertCount(1, $this->movements());
    }

    private function submit(string $counted, string $note = ''): void
    {
        $crawler = $this->client->request('GET', '/stock/count');
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->selectButton('Ustaw stan')->form([
            'count_stock[productId]' => (string) $this->boxes,
            'count_stock[warehouseId]' => (string) $this->warehouseId,
            'count_stock[counted]' => $counted,
            'count_stock[note]' => $note,
        ]));
    }

    /** @return list<StockMovement> */
    private function movements(): array
    {
        return self::getContainer()->get(StockMovementRepository::class)->forProduct($this->boxes);
    }

    private function bus(): CommandBus
    {
        return self::getContainer()->get(CommandBus::class);
    }
}
