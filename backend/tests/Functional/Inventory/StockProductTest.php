<?php

declare(strict_types=1);

namespace App\Tests\Functional\Inventory;

use App\Catalog\Application\CreateProduct;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Identity\Domain\Model\Role;
use App\Identity\Domain\Model\User;
use App\Identity\Domain\Repository\UserRepository;
use App\Inventory\Application\AdjustStock;
use App\Inventory\Application\CreateWarehouse;
use App\Inventory\Application\IssueStock;
use App\Inventory\Application\ReceiveStock;
use App\Inventory\Application\ReserveStock;
use App\Inventory\Application\TransferStock;
use App\Inventory\Domain\Model\ReservationId;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\Model\Email;
use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use App\Tests\Functional\LogsInUsers;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class StockProductTest extends WebTestCase
{
    use LogsInUsers;

    private KernelBrowser $client;
    private ProductId $shrimps;
    private WarehouseId $poznan;
    private WarehouseId $gdansk;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->shrimps = ProductId::generate();
        $this->bus()->dispatch(new CreateProduct($this->shrimps, new Sku('SHR-1'), 'Shrimps', Unit::KG, null));
        $this->poznan = $this->givenWarehouse('WH-POZ');
        $this->gdansk = $this->givenWarehouse('WH-GDA');
    }

    public function testRequiresLogin(): void
    {
        $this->client->request('GET', $this->url());

        self::assertResponseRedirects('/login');
    }

    public function testShowsStockInEveryWarehouseAndHistoryNewestFirst(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);
        $this->receiveThroughForm('5', 'PZ/1/2026');
        $unknownUser = UserId::generate();
        $this->bus()->dispatch(new IssueStock(StockMovementId::generate(), $this->shrimps, $this->poznan, Quantity::fromString('1'), null, $unknownUser));
        $this->bus()->dispatch(new TransferStock(StockMovementId::generate(), $this->shrimps, $this->poznan, $this->gdansk, Quantity::fromString('2'), null, $unknownUser));
        $this->bus()->dispatch(new AdjustStock(StockMovementId::generate(), $this->shrimps, $this->poznan, Quantity::fromString('0.5'), false, 'damaged box', $unknownUser));
        $this->bus()->dispatch(new AdjustStock(StockMovementId::generate(), $this->shrimps, $this->gdansk, Quantity::fromString('0.25'), true, 'found on a pallet', $unknownUser));
        $this->bus()->dispatch(new ReserveStock(ReservationId::generate(), $this->shrimps, $this->poznan, Quantity::fromString('1'), new ExternalReference('tms', 'ORD-1'), $unknownUser));

        $crawler = $this->client->request('GET', $this->url());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'SHR-1 · Shrimps');
        self::assertSame(['WH-GDA 2,25 kg 0 kg 2,25 kg', 'WH-POZ 1,5 kg 1 kg 0,5 kg'], $this->rows($crawler, '#levels'));

        // Columns after the date: type, quantity, from, to, document, reason, who.
        $history = array_map(static fn (string $row): string => preg_replace('/^\S+ \S+ /', '', $row) ?? '', $this->rows($crawler, '#history'));
        self::assertSame([
            'Korekta +0,25 kg — WH-GDA — found on a pallet nieznany',
            'Korekta -0,5 kg WH-POZ — — damaged box nieznany',
            'Przesunięcie 2 kg WH-POZ WH-GDA — — nieznany',
            'Wydanie 1 kg WH-POZ — — — nieznany',
            'Przyjęcie 5 kg — WH-POZ PZ/1/2026 — warehouse@example.com',
        ], $history);
    }

    /** created_by has no foreign key, so deleting a user keeps the movement and drops the name (ADR 0003). */
    public function testShowsDeletedAuthorAsUnknown(): void
    {
        $leaverId = UserId::generate();
        self::getContainer()->get(UserRepository::class)->save(new User($leaverId, new Email('leaver@example.com'), 'unused-hash', Role::WAREHOUSE));
        $this->bus()->dispatch(new ReceiveStock(StockMovementId::generate(), $this->shrimps, $this->poznan, Quantity::fromString('1'), null, $leaverId));
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', $this->url());
        self::assertSelectorTextContains('#history tbody', 'leaver@example.com');

        self::getContainer()->get(Connection::class)->executeStatement('DELETE FROM identity_users WHERE id = :id', ['id' => (string) $leaverId]);
        $crawler = $this->client->request('GET', $this->url());

        self::assertCount(1, $crawler->filter('#history tbody tr'));
        self::assertSelectorTextNotContains('#history tbody', 'leaver@example.com');
        self::assertStringEndsWith('nieznany', $this->rows($crawler, '#history')[0]);
    }

    public function testShowsProductWithoutMovements(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', $this->url());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#levels', 'Ten produkt nie był jeszcze w żadnym magazynie.');
        self::assertSelectorTextContains('#history', 'Brak ruchów.');
        self::assertSelectorNotExists('#history nav');
    }

    public function testPagesHistoryFiftyAtATime(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);
        for ($i = 0; $i < 51; ++$i) {
            $this->bus()->dispatch(new ReceiveStock(StockMovementId::generate(), $this->shrimps, $this->poznan, Quantity::fromString('1'), null, UserId::generate()));
        }

        $first = $this->client->request('GET', $this->url());
        self::assertCount(50, $first->filter('#history tbody tr'));
        self::assertSelectorExists('#history a[rel="next"][href="'.$this->url().'?page=2"]');
        self::assertSelectorNotExists('#history a[rel="prev"]');

        $second = $this->client->request('GET', $this->url().'?page=2');
        self::assertCount(1, $second->filter('#history tbody tr'));
        self::assertSelectorExists('#history a[rel="prev"][href="'.$this->url().'?page=1"]');
        self::assertSelectorNotExists('#history a[rel="next"]');
    }

    public function testInvalidPageShowsTheFirstOne(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);
        $this->bus()->dispatch(new ReceiveStock(StockMovementId::generate(), $this->shrimps, $this->poznan, Quantity::fromString('1'), null, UserId::generate()));

        foreach (['abc', '-3', '0'] as $page) {
            $crawler = $this->client->request('GET', $this->url().'?page='.$page);

            self::assertResponseIsSuccessful();
            self::assertCount(1, $crawler->filter('#history tbody tr'), 'page='.$page);
        }
    }

    public function testUnknownProductReturns404(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', '/stock/products/'.ProductId::generate());

        self::assertResponseStatusCodeSame(404);
    }

    public function testStockAndProductListsLinkToTheProductPage(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);
        $this->bus()->dispatch(new ReceiveStock(StockMovementId::generate(), $this->shrimps, $this->poznan, Quantity::fromString('1'), null, UserId::generate()));

        $this->client->request('GET', '/stock');
        self::assertSelectorExists('tbody a[href="'.$this->url().'"]');

        $this->client->request('GET', '/products');
        self::assertSelectorExists('tbody a[href="'.$this->url().'"]');
    }

    private function receiveThroughForm(string $quantity, string $document): void
    {
        $crawler = $this->client->request('GET', '/stock/receive');
        $this->client->submit($crawler->selectButton('Przyjmij')->form([
            'receive_stock[productId]' => (string) $this->shrimps,
            'receive_stock[warehouseId]' => (string) $this->poznan,
            'receive_stock[quantity]' => $quantity,
            'receive_stock[document]' => $document,
        ]));
        self::assertResponseRedirects('/stock');
    }

    /** @return list<string> */
    private function rows(Crawler $crawler, string $section): array
    {
        return $crawler->filter($section.' tbody tr')->each(static fn (Crawler $row): string => preg_replace('/\s+/', ' ', trim($row->text())) ?? '');
    }

    private function url(): string
    {
        return '/stock/products/'.$this->shrimps;
    }

    private function givenWarehouse(string $code): WarehouseId
    {
        $id = WarehouseId::generate();
        $this->bus()->dispatch(new CreateWarehouse($id, new WarehouseCode($code), $code, null));

        return $id;
    }

    private function bus(): CommandBus
    {
        return self::getContainer()->get(CommandBus::class);
    }
}
