<?php
require_once __DIR__ . '/listing-functions.php';

function wishlistIds(int $userId): array
{
    $rows = listingRows(
        'SELECT product_id FROM wishlist_items WHERE user_id = ?',
        'i',
        [$userId]
    );

    return array_fill_keys(array_column($rows, 'product_id'), true);
}

function wishlistButton(
    int $productId,
    string $origin,
    bool $saved,
    string $class
): void {
    $label = $saved ? 'Remove from wishlist' : 'Add to wishlist';
    ?>
    <form method="post" action="wishlist.php">
        <input type="hidden" name="csrf_token"
               value="<?= escape($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="product_id" value="<?= $productId ?>">
        <input type="hidden" name="origin" value="<?= escape($origin) ?>">
        <input type="hidden" name="action" value="<?= $saved ? 'remove' : 'save' ?>">

        <button type="submit"
                class="<?= escape($class) ?>"
                aria-label="<?= escape($label) ?>"
                title="<?= escape($label) ?>"
                aria-pressed="<?= $saved ? 'true' : 'false' ?>">
            <?= $origin === 'profile' ? '×' : ($saved ? '♥' : '♡') ?>
        </button>
    </form>
    <?php
}

function wishlistNotice(): void
{
    if (isset($_SESSION['wishlist_notice'])) {
        echo '<p role="status">' . escape($_SESSION['wishlist_notice']) . '</p>';
        unset($_SESSION['wishlist_notice']);
    }
}