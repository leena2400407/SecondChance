<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/wishlist.php';

final class WishlistRenderingTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION['csrf_token'] = 'phpunit-token';
        unset($_SESSION['wishlist_notice']);
    }

    public function testSaveButtonContainsProductActionAndCsrfToken(): void
    {
        ob_start();
        wishlistButton(42, 'catalog', false, 'test-button');
        $html = ob_get_clean();

        $this->assertStringContainsString('name="product_id" value="42"', $html);
        $this->assertStringContainsString('name="action" value="save"', $html);
        $this->assertStringContainsString('value="phpunit-token"', $html);
    }

    public function testRemoveButtonPreservesPressedState(): void
    {
        ob_start();
        wishlistButton(42, 'profile', true, 'test-button');
        $html = ob_get_clean();

        $this->assertStringContainsString('name="action" value="remove"', $html);
        $this->assertStringContainsString('aria-pressed="true"', $html);
    }

    public function testWishlistNoticeIsEscapedAndConsumed(): void
    {
        $_SESSION['wishlist_notice'] = '<notice>';
        ob_start();
        wishlistNotice();
        $html = ob_get_clean();

        $this->assertStringContainsString('&lt;notice&gt;', $html);
        $this->assertArrayNotHasKey('wishlist_notice', $_SESSION);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testRenderingDoesNotLoadWishlistDatabaseModel(): void
    {
        $this->assertFalse(function_exists('wishlistIds'));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testWishlistModelLoadsItsQueryHelper(): void
    {
        require dirname(__DIR__) . '/models/wishlist.php';

        $this->assertTrue(function_exists('listingRows'));
        $this->assertTrue(function_exists('wishlistIds'));
    }


}
