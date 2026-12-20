<?php

declare(strict_types=1);

namespace App\Tests\Functional\Inventory;

use App\Catalog\Application\CreateProduct;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Identity\Domain\Model\Role;
use App\Inventory\Application\ReceiveStock;
use App\Inventory\Domain\Model\StockMovementId;
use App\Inventory\Domain\Model\Warehouse;
use App\Inventory\Domain\Model\WarehouseCode;
use App\Inventory\Domain\Repository\WarehouseRepository;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\Model\ProductId;
use App\Shared\Domain\Model\Quantity;
use App\Shared\Domain\Model\UserId;
use App\Shared\Domain\Model\WarehouseId;
use App\Tests\Functional\LogsInUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WarehouseTest extends WebTestCase
{
    use LogsInUsers;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testListRequiresLogin(): void
    {
        $this->client->request('GET', '/warehouses');

        self::assertResponseRedirects('/login');
    }

    public function testWarehouseUserSeesListWithoutAdminActions(): void
    {
        $this->givenWarehouse('WH-01', 'Main warehouse');
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', '/warehouses');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'WH-01');
        self::assertSelectorTextContains('table', 'Main warehouse');
        self::assertSelectorNotExists('a[href="/warehouses/new"]');
        self::assertSelectorTextNotContains('table', 'Edytuj');
        self::assertSelectorNotExists('form[action$="/delete"]');
    }

    public function testWarehouseUserCannotOpenCreateForm(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', '/warehouses/new');

        self::assertResponseStatusCodeSame(403);
    }

    public function testWarehouseUserCannotOpenEditForm(): void
    {
        $warehouse = $this->givenWarehouse('WH-01', 'Main warehouse');
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', '/warehouses/'.$warehouse->id().'/edit');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCreatesWarehouse(): void
    {
        $this->logIn($this->client, Role::ADMIN);
        $this->client->request('GET', '/warehouses/new');

        $this->client->submitForm('Zapisz', [
            'warehouse[code]' => ' wh-02 ',
            'warehouse[name]' => 'Cold store',
            'warehouse[address]' => '',
        ]);

        self::assertResponseRedirects('/warehouses');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Magazyn został dodany.');
        self::assertSelectorTextContains('table', 'WH-02');

        $saved = $this->warehouses()->byCode(new WarehouseCode('WH-02'));
        self::assertNotNull($saved);
        self::assertSame('Cold store', $saved->name());
        self::assertNull($saved->address());
    }

    public function testCreateRejectsTakenCode(): void
    {
        $this->givenWarehouse('WH-01', 'Main warehouse');
        $this->logIn($this->client, Role::ADMIN);
        $this->client->request('GET', '/warehouses/new');

        $this->client->submitForm('Zapisz', [
            'warehouse[code]' => 'wh-01',
            'warehouse[name]' => 'Duplicate',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'Ten kod jest już zajęty.');
        self::assertCount(1, $this->warehouses()->all());
    }

    public function testCreateRejectsBlankNameAndInvalidCode(): void
    {
        $this->logIn($this->client, Role::ADMIN);
        $this->client->request('GET', '/warehouses/new');

        $this->client->submitForm('Zapisz', [
            'warehouse[code]' => 'W',
            'warehouse[name]' => '   ',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'Podaj nazwę magazynu.');
        self::assertSelectorTextContains('main form', 'Kod: 2–10 znaków');
        self::assertSame([], $this->warehouses()->all());
    }

    public function testAdminEditsNameAndAddressButNotCode(): void
    {
        $warehouse = $this->givenWarehouse('WH-01', 'Main warehouse');
        $this->logIn($this->client, Role::ADMIN);
        $crawler = $this->client->request('GET', '/warehouses/'.$warehouse->id().'/edit');

        self::assertResponseIsSuccessful();
        self::assertSame('disabled', $crawler->filter('#warehouse_code')->attr('disabled'));

        $form = $crawler->selectButton('Zapisz')->form([
            'warehouse[name]' => 'Renamed',
            'warehouse[address]' => 'Port 1, Gdynia',
        ]);
        $values = $form->getPhpValues();
        $values['warehouse']['code'] = 'HACK';
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects('/warehouses');
        $saved = $this->warehouses()->byId($warehouse->id());
        self::assertNotNull($saved);
        self::assertSame('WH-01', $saved->code()->value());
        self::assertSame('Renamed', $saved->name());
        self::assertSame('Port 1, Gdynia', $saved->address());
    }

    public function testEditUnknownWarehouseReturns404(): void
    {
        $this->logIn($this->client, Role::ADMIN);

        $this->client->request('GET', '/warehouses/'.WarehouseId::generate().'/edit');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAdminDeletesWarehouseWithoutMovements(): void
    {
        $warehouse = $this->givenWarehouse('WH-01', 'Main warehouse');
        $this->logIn($this->client, Role::ADMIN);

        $this->clickDelete($warehouse);

        self::assertResponseRedirects('/warehouses');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Magazyn został usunięty.');
        self::assertSelectorTextContains('main', 'Brak magazynów.');
        self::assertNull($this->warehouses()->byId($warehouse->id()));
    }

    public function testAdminCannotDeleteWarehouseWithMovements(): void
    {
        $warehouse = $this->givenWarehouse('WH-01', 'Main warehouse');
        $productId = ProductId::generate();
        $bus = self::getContainer()->get(CommandBus::class);
        $bus->dispatch(new CreateProduct($productId, new Sku('SHR-1'), 'Shrimps', Unit::KG, null));
        $bus->dispatch(new ReceiveStock(StockMovementId::generate(), $productId, $warehouse->id(), Quantity::fromString('1'), null, UserId::generate()));
        $this->logIn($this->client, Role::ADMIN);

        $this->clickDelete($warehouse);

        self::assertResponseRedirects('/warehouses');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Nie można usunąć magazynu, który ma ruchy towaru.');
        self::assertSelectorTextContains('table', 'WH-01');
        self::assertNotNull($this->warehouses()->byId($warehouse->id()));
    }

    public function testWarehouseUserCannotDelete(): void
    {
        $warehouse = $this->givenWarehouse('WH-01', 'Main warehouse');
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('POST', '/warehouses/'.$warehouse->id().'/delete');

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->warehouses()->byId($warehouse->id()));
    }

    public function testDeleteWithInvalidTokenDoesNothing(): void
    {
        $warehouse = $this->givenWarehouse('WH-01', 'Main warehouse');
        $this->logIn($this->client, Role::ADMIN);

        $this->client->request('POST', '/warehouses/'.$warehouse->id().'/delete', ['_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->warehouses()->byId($warehouse->id()));
    }

    private function clickDelete(Warehouse $warehouse): void
    {
        $crawler = $this->client->request('GET', '/warehouses');
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->filter('form[action="/warehouses/'.$warehouse->id().'/delete"]')->form());
    }

    private function givenWarehouse(string $code, string $name): Warehouse
    {
        $warehouse = new Warehouse(WarehouseId::generate(), new WarehouseCode($code), $name, null);
        $this->warehouses()->save($warehouse);

        return $warehouse;
    }

    private function warehouses(): WarehouseRepository
    {
        return self::getContainer()->get(WarehouseRepository::class);
    }
}
