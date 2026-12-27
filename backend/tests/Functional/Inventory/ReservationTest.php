<?php

declare(strict_types=1);

namespace App\Tests\Functional\Inventory;

use App\Catalog\Application\CreateProduct;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Identity\Domain\Model\Role;
use App\Inventory\Application\CreateWarehouse;
use App\Inventory\Application\ReceiveStock;
use App\Inventory\Application\ReleaseReservation;
use App\Inventory\Application\ReserveStock;
use App\Inventory\Domain\Model\MovementType;
use App\Inventory\Domain\Model\Reservation;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\ReservationStatus;
use App\Inventory\Domain\Model\StockLevel;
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
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ReservationTest extends WebTestCase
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
        $this->bus()->dispatch(new ReceiveStock(StockMovementId::generate(), $this->shrimps, $this->warehouseId, Quantity::fromString('5'), null, UserId::generate()));
    }

    public function testRequiresLogin(): void
    {
        $this->client->request('GET', '/reservations');

        self::assertResponseRedirects('/login');
    }

    public function testListsActiveReservations(): void
    {
        $this->givenReservation('ORD-1', '2');
        $this->bus()->dispatch(new ReleaseReservation($this->givenReservation('ORD-2', '1')));
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', '/reservations');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'tbody tr');
        self::assertSelectorTextContains('tbody tr', 'ORD-1 SHR-1 · Shrimps WH-POZ 2 kg');
    }

    public function testShowsWhenThereIsNothingReserved(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', '/reservations');

        self::assertSelectorTextContains('main', 'Brak aktywnych rezerwacji.');
    }

    public function testReservesStockForAnOrder(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->submit('1,5', 'ZAM/7/2026');

        self::assertResponseRedirects('/reservations');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Zarezerwowano towar.');
        self::assertSelectorTextContains('tbody tr', 'ZAM/7/2026 SHR-1 · Shrimps WH-POZ 1,5 kg');

        $reservations = self::getContainer()->get(ReservationRepository::class)->active();
        self::assertCount(1, $reservations);
        self::assertSame('manual:ZAM/7/2026', $reservations[0]->reference()->toString());
        self::assertSame('1.5', $this->level()->reserved()->toString());
    }

    public function testRequiresOrderNumber(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->submit('1', '  ');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="reserve_stock"]', 'Podaj numer zamówienia.');
    }

    public function testRejectsReservingMoreThanAvailable(): void
    {
        $this->givenReservation('ORD-1', '4');
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->submit('2', 'ORD-2');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="reserve_stock"]', 'Za mało towaru: dostępne tylko 1 kg, zarezerwowane: 4 kg.');
        self::assertCount(1, self::getContainer()->get(ReservationRepository::class)->active());
    }

    public function testRejectsZeroQuantity(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->submit('0', 'ORD-1');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="reserve_stock"]', 'Ilość musi być większa od zera.');
    }

    public function testReleasesReservation(): void
    {
        $id = $this->givenReservation('ORD-1', '2');
        $this->logIn($this->client, Role::WAREHOUSE);
        $crawler = $this->client->request('GET', '/reservations');

        $this->client->submit($crawler->selectButton('Zwolnij')->form());

        self::assertResponseRedirects('/reservations');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Zwolniono rezerwację.');
        self::assertSame(ReservationStatus::RELEASED, $this->reservation($id)?->status());
        self::assertSame('0', $this->level()->reserved()->toString());
        self::assertSame('5', $this->level()->onHand()->toString());
    }

    public function testFulfilsReservationWithAnIssue(): void
    {
        $id = $this->givenReservation('ORD-1', '2');
        $this->logIn($this->client, Role::WAREHOUSE);
        $crawler = $this->client->request('GET', '/reservations');

        $this->client->submit($crawler->filter('tbody')->selectButton('Wydaj')->form());

        self::assertResponseRedirects('/reservations');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Wydano zarezerwowany towar.');
        self::assertSame(ReservationStatus::FULFILLED, $this->reservation($id)?->status());
        self::assertSame('3', $this->level()->onHand()->toString());
        self::assertSame('0', $this->level()->reserved()->toString());

        $movements = self::getContainer()->get(StockMovementRepository::class)->forProduct($this->shrimps);
        self::assertSame(MovementType::ISSUE, $movements[0]->type());
        self::assertSame('tms:ORD-1', $movements[0]->reference()?->toString());
    }

    public function testClosedReservationCannotBeClosedAgain(): void
    {
        $id = $this->givenReservation('ORD-1', '2');
        $this->logIn($this->client, Role::WAREHOUSE);
        $crawler = $this->client->request('GET', '/reservations');
        $form = $crawler->selectButton('Zwolnij')->form();
        $this->bus()->dispatch(new ReleaseReservation($id));

        $this->client->submit($form);

        self::assertResponseRedirects('/reservations');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-warning', 'Ta rezerwacja jest już zamknięta.');
    }

    public function testRejectsInvalidCsrfToken(): void
    {
        $id = $this->givenReservation('ORD-1', '2');
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('POST', '/reservations/'.$id.'/fulfil', ['_token' => 'wrong']);

        self::assertResponseStatusCodeSame(403);
        self::assertTrue($this->reservation($id)?->isActive());
    }

    private function submit(string $quantity, string $order): void
    {
        $crawler = $this->client->request('GET', '/reservations/new');
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->selectButton('Zarezerwuj')->form([
            'reserve_stock[productId]' => (string) $this->shrimps,
            'reserve_stock[warehouseId]' => (string) $this->warehouseId,
            'reserve_stock[quantity]' => $quantity,
            'reserve_stock[document]' => $order,
        ]));
    }

    private function givenReservation(string $order, string $quantity): ReservationId
    {
        $id = ReservationId::generate();
        $this->bus()->dispatch(new ReserveStock($id, $this->shrimps, $this->warehouseId, Quantity::fromString($quantity), new ExternalReference('tms', $order), UserId::generate()));

        return $id;
    }

    private function reservation(ReservationId $id): ?Reservation
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(ReservationRepository::class)->byId($id);
    }

    private function level(): StockLevel
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(StockLevelRepository::class)->forProduct($this->shrimps)[0] ?? self::fail('The product has no stock level.');
    }

    private function bus(): CommandBus
    {
        return self::getContainer()->get(CommandBus::class);
    }
}
