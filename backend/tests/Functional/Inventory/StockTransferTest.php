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

final class StockTransferTest extends WebTestCase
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
        $this->bus()->dispatch(new ReceiveStock(StockMovementId::generate(), $this->shrimps, $this->poznan, Quantity::fromString('3'), null, UserId::generate()));
    }

    public function testRequiresLogin(): void
    {
        $this->client->request('GET', '/stock/transfer');

        self::assertResponseRedirects('/login');
    }

    public function testTransfersStock(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->submit($this->poznan, $this->gdansk, '1', 'tms', 'TRF-3');

        self::assertResponseRedirects('/stock');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Przesunięto towar.');
        $rows = $crawler->filter('tbody tr')->each(static fn ($row): string => preg_replace('/\s+/', ' ', trim($row->text())) ?? '');
        self::assertSame(['SHR-1 Shrimps WH-GDA 1 kg', 'SHR-1 Shrimps WH-POZ 2 kg'], $rows);

        $movements = self::getContainer()->get(StockMovementRepository::class)->forProduct($this->shrimps);
        self::assertCount(2, $movements);
        self::assertSame(MovementType::TRANSFER, $movements[0]->type());
        self::assertSame('tms:TRF-3', $movements[0]->reference()?->toString());
    }

    public function testRejectsSameWarehouse(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->submit($this->poznan, $this->poznan, '1');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="transfer_stock"]', 'Wybierz inny magazyn niż źródłowy.');
        $this->assertOnlyTheReceipt();
    }

    public function testRejectsTransferringMoreThanOnHand(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->submit($this->poznan, $this->gdansk, '3,5');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="transfer_stock"]', 'Za mało towaru na stanie.');
        $this->assertOnlyTheReceipt();
    }

    public function testRejectsZeroQuantity(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->submit($this->poznan, $this->gdansk, '0');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="transfer_stock"]', 'Ilość musi być większa od zera.');
        $this->assertOnlyTheReceipt();
    }

    private function submit(WarehouseId $from, WarehouseId $to, string $quantity, ?string $system = null, ?string $id = null): void
    {
        $crawler = $this->client->request('GET', '/stock/transfer');
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->selectButton('Przesuń')->form([
            'transfer_stock[productId]' => (string) $this->shrimps,
            'transfer_stock[fromWarehouseId]' => (string) $from,
            'transfer_stock[toWarehouseId]' => (string) $to,
            'transfer_stock[quantity]' => $quantity,
            'transfer_stock[referenceSystem]' => $system ?? '',
            'transfer_stock[referenceId]' => $id ?? '',
        ]));
    }

    private function assertOnlyTheReceipt(): void
    {
        self::assertCount(1, self::getContainer()->get(StockMovementRepository::class)->forProduct($this->shrimps));
    }

    private function givenWarehouse(string $code): WarehouseId
    {
        $id = WarehouseId::generate();
        $this->bus()->dispatch(new CreateWarehouse($id, new WarehouseCode($code), 'Warehouse '.$code, null));

        return $id;
    }

    private function bus(): CommandBus
    {
        return self::getContainer()->get(CommandBus::class);
    }
}
