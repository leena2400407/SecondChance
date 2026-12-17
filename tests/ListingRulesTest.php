<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/models/listing-rules.php';

final class ListingRulesTest extends TestCase
{
    public function testAcceptsValidPriceFormats(): void
    {
        foreach (['0.01', '99999999.99', '450'] as $price) {
            $this->assertTrue(isValidListingPrice($price), $price);
        }
    }

    public function testRejectsInvalidPriceFormats(): void
    {
        foreach (['', '0.00', '-5', '100000000', '4.125', '1e3'] as $price) {
            $this->assertFalse(isValidListingPrice($price), $price);
        }
    }

    /** @dataProvider listingTransitions */
    public function testListingStatusTransitions(string $status, string $action, ?string $expected): void
    {
        $this->assertSame($expected, sellerListingStatusAfter($status, $action));
    }

    public function listingTransitions(): array
    {
        return [
            'hide available' => ['available', 'hide', 'hidden'],
            'restore hidden' => ['hidden', 'restore', 'available'],
            'sell available' => ['available', 'sold', 'sold'],
            'sell hidden' => ['hidden', 'sold', 'sold'],
            'relist sold' => ['sold', 'relist', 'available'],
            'cannot restore available' => ['available', 'restore', null],
            'cannot sell reserved' => ['reserved', 'sold', null],
            'reject unknown action' => ['available', 'invalid', null],
        ];
    }

    public function testReservedListingCannotBeEdited(): void
    {
        $this->assertFalse(isSellerListingEditable('reserved'));
    }

    public function testAvailableListingCanBeEdited(): void
    {
        $this->assertTrue(isSellerListingEditable('available'));
    }
}
