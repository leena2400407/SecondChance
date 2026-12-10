<?php

require_once dirname(__DIR__) . '/includes/listing-functions.php';

function prepareWishlistSave($conn)
{
    return $conn->prepare(
        "INSERT INTO wishlist_items (user_id, product_id)
        SELECT ?, p.id
        FROM products AS p
        WHERE p.id = ?
        AND p.status = 'available'
        AND p.admin_hidden = 0
        ON DUPLICATE KEY UPDATE created_at = wishlist_items.created_at"
    );
}

function prepareWishlistRemoval($conn)
{
    return $conn->prepare(
        'DELETE FROM wishlist_items WHERE user_id = ? AND product_id = ?'
    );
}

function wishlistIds(int $userId): array
{
    $rows = listingRows(
        'SELECT product_id FROM wishlist_items WHERE user_id = ?',
        'i',
        [$userId]
    );

    return array_fill_keys(array_column($rows, 'product_id'), true);
}
