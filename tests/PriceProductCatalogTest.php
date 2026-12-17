<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/models/PriceProductCatalog.php';
final class PriceProductCatalogTest extends TestCase
{
    public function testReturnsAllSupportedProductLabels(): void
    {
        $labels = PriceProductCatalog::labels();

        $this->assertCount(8, $labels);
        $this->assertContains('Arduino Uno Rev3 Starter Kit', $labels);
        $this->assertContains('Casio fx-991EX ClassWiz', $labels);
    }

    public function testMatchesArduinoAlias(): void
    {
        $matches = PriceProductCatalog::match('Arduino Uno');

        $this->assertSame('arduino_uno', $matches[0]['id']);
    }

    public function testMatchesCalculatorAlias(): void
    {
        $matches = PriceProductCatalog::match('fx991ex');

        $this->assertSame('casio_991', $matches[0]['id']);
    }

    public function testMatchingIsCaseInsensitive(): void
    {
        $matches = PriceProductCatalog::match('RASPBERRY PI 4 MODEL B 4GB');

        $this->assertSame('raspberry_pi', $matches[0]['id']);
    }

    public function testReturnsEmptyArrayForUnsupportedProduct(): void
    {
        $this->assertSame([], PriceProductCatalog::match('unknown product'));
    }

    public function testReturnsEmptyArrayForEmptyInput(): void
    {
        $this->assertSame([], PriceProductCatalog::match(''));
    }
}
