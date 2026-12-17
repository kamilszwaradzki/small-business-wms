<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomeTest extends WebTestCase
{
    public function testHomePageRendersLayout(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('nav');
        self::assertSelectorExists('main');
        self::assertSelectorExists('nav a[aria-current="page"]');
        self::assertSelectorExists('link[href="/css/pico.min.css"]');
        self::assertSelectorExists('link[href="/css/app.css"]');
    }
}
