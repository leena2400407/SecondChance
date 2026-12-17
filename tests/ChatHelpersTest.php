<?php
use PHPUnit\Framework\TestCase;
require_once dirname(__DIR__, 2) . '/SecondChance/models/chat.php';

final class ChatHelpersTest extends TestCase
{
    public function testFormatsEgpAmounts(): void
    {
        $this->assertSame('Not set', formatEgp(null));
        $this->assertSame('Not set', formatEgp(''));
        $this->assertSame('1,250.50 EGP', formatEgp(1250.5));
        $this->assertSame('0.00 EGP', formatEgp(0));
    }

    public function testCashIsPreferredWhenAccepted(): void
    {
        $this->assertSame('Cash on Meetup', defaultPaymentForProduct([
            'accepts_cash' => 1,
            'instapay_account' => 'seller@example'
        ]));
    }

    public function testInstapayIsUsedWhenCashIsNotAccepted(): void
    {
        $this->assertSame('InstaPay', defaultPaymentForProduct([
            'accepts_cash' => 0,
            'instapay_account' => 'seller@example'
        ]));
    }

    public function testCashIsFallbackWhenNoPaymentDetailsExist(): void
    {
        $this->assertSame('Cash on Meetup', defaultPaymentForProduct([
            'accepts_cash' => 0,
            'instapay_account' => ''
        ]));
    }

    public function testRejectsEmptyAndExternalImagePaths(): void
    {
        $this->assertNull(productImagePath(null));
        $this->assertNull(productImagePath(''));
        $this->assertNull(productImagePath('https://example.com/image.jpg'));
        $this->assertNull(productImagePath('../secret.jpg'));
        $this->assertNull(productImagePath('uploads/products/file.gif'));
    }
}
