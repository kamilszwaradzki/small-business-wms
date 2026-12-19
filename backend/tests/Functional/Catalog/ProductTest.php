<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Catalog\Domain\Model\Product;
use App\Catalog\Domain\Model\Sku;
use App\Catalog\Domain\Model\Unit;
use App\Catalog\Domain\Repository\ProductRepository;
use App\Identity\Domain\Model\Role;
use App\Shared\Domain\Model\ProductId;
use App\Tests\Functional\LogsInUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ProductTest extends WebTestCase
{
    use LogsInUsers;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testListRequiresLogin(): void
    {
        $this->client->request('GET', '/products');

        self::assertResponseRedirects('/login');
    }

    public function testWarehouseUserSeesListWithoutAdminActions(): void
    {
        $this->givenProduct('SHR-1', 'Krewetki', Unit::KG);
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', '/products');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'SHR-1');
        self::assertSelectorTextContains('table', 'Krewetki');
        self::assertSelectorTextContains('table', 'kg');
        self::assertSelectorNotExists('a[href="/products/new"]');
        self::assertSelectorTextNotContains('table', 'Edytuj');
    }

    public function testSearchFiltersBySkuOrName(): void
    {
        $this->givenProduct('SHR-1', 'Krewetki', Unit::KG);
        $this->givenProduct('CLM-2', 'Małże', Unit::BOX);
        $this->logIn($this->client, Role::WAREHOUSE);

        $crawler = $this->client->request('GET', '/products?q=kre');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'Krewetki');
        self::assertSelectorTextNotContains('table', 'Małże');
        self::assertSame('kre', $crawler->filter('input[name="q"]')->attr('value'));
    }

    public function testSearchWithoutResultsSaysSo(): void
    {
        $this->givenProduct('SHR-1', 'Krewetki', Unit::KG);
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', '/products?q=tuna');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('table');
        self::assertSelectorTextContains('main', 'Nie znaleziono produktów.');
    }

    public function testWarehouseUserCannotOpenCreateForm(): void
    {
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', '/products/new');

        self::assertResponseStatusCodeSame(403);
    }

    public function testWarehouseUserCannotOpenEditForm(): void
    {
        $product = $this->givenProduct('SHR-1', 'Krewetki', Unit::KG);
        $this->logIn($this->client, Role::WAREHOUSE);

        $this->client->request('GET', '/products/'.$product->id().'/edit');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCreatesProduct(): void
    {
        $this->logIn($this->client, Role::ADMIN);
        $this->client->request('GET', '/products/new');

        $this->client->submitForm('Zapisz', [
            'product[sku]' => ' shr-1 ',
            'product[name]' => 'Krewetki',
            'product[unit]' => 'kg',
            'product[description]' => '',
        ]);

        self::assertResponseRedirects('/products');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Produkt został dodany.');
        self::assertSelectorTextContains('table', 'SHR-1');

        $saved = $this->products()->bySku(new Sku('SHR-1'));
        self::assertNotNull($saved);
        self::assertSame('Krewetki', $saved->name());
        self::assertSame(Unit::KG, $saved->unit());
        self::assertNull($saved->description());
    }

    public function testCreateRejectsTakenSku(): void
    {
        $this->givenProduct('SHR-1', 'Krewetki', Unit::KG);
        $this->logIn($this->client, Role::ADMIN);
        $this->client->request('GET', '/products/new');

        $this->client->submitForm('Zapisz', [
            'product[sku]' => 'shr-1',
            'product[name]' => 'Duplicate',
            'product[unit]' => 'pcs',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'Ten SKU jest już zajęty.');
        self::assertCount(1, $this->products()->search(null));
    }

    public function testCreateRejectsInvalidInput(): void
    {
        $this->logIn($this->client, Role::ADMIN);
        $this->client->request('GET', '/products/new');

        $this->client->submitForm('Zapisz', [
            'product[sku]' => '-bad',
            'product[name]' => '   ',
            'product[unit]' => '',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'SKU: 1–32 znaki');
        self::assertSelectorTextContains('main form', 'Podaj nazwę produktu.');
        self::assertSelectorTextContains('main form', 'Wybierz jednostkę.');
        self::assertSame([], $this->products()->search(null));
    }

    public function testCreateRejectsUnitOutsideTheListInPolish(): void
    {
        $this->logIn($this->client, Role::ADMIN);
        $crawler = $this->client->request('GET', '/products/new');

        $form = $crawler->selectButton('Zapisz')->form([
            'product[sku]' => 'SHR-1',
            'product[name]' => 'Krewetki',
        ]);
        $values = $form->getPhpValues();
        $values['product']['unit'] = 'xyz';
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'Wybrana wartość jest nieprawidłowa.');
        self::assertSame([], $this->products()->search(null));
    }

    public function testAdminEditsNameUnitAndDescriptionButNotSku(): void
    {
        $product = $this->givenProduct('SHR-1', 'Krewetki', Unit::KG);
        $this->logIn($this->client, Role::ADMIN);
        $crawler = $this->client->request('GET', '/products/'.$product->id().'/edit');

        self::assertResponseIsSuccessful();
        self::assertSame('disabled', $crawler->filter('#product_sku')->attr('disabled'));

        $form = $crawler->selectButton('Zapisz')->form([
            'product[name]' => 'King prawns',
            'product[unit]' => 'box',
            'product[description]' => '12 per box',
        ]);
        $values = $form->getPhpValues();
        $values['product']['sku'] = 'HACK';
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects('/products');
        $saved = $this->products()->byId($product->id());
        self::assertNotNull($saved);
        self::assertSame('SHR-1', $saved->sku()->value());
        self::assertSame('King prawns', $saved->name());
        self::assertSame(Unit::BOX, $saved->unit());
        self::assertSame('12 per box', $saved->description());
    }

    public function testEditUnknownProductReturns404(): void
    {
        $this->logIn($this->client, Role::ADMIN);

        $this->client->request('GET', '/products/'.ProductId::generate().'/edit');

        self::assertResponseStatusCodeSame(404);
    }

    private function givenProduct(string $sku, string $name, Unit $unit): Product
    {
        $product = new Product(ProductId::generate(), new Sku($sku), $name, $unit, null);
        $this->products()->save($product);

        return $product;
    }

    private function products(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }
}
