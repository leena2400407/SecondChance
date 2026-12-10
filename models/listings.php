<?php

require_once dirname(__DIR__) . '/includes/listing-functions.php';

function getListingFormCategories($conn)
{
    return $conn->query('SELECT id, name FROM categories ORDER BY name');
}

function findSellerListingForEdit($editId, $sellerId)
{
    return listingRows(
        'SELECT category_id, title, item_condition, description, price,
        instapay_account, accepts_cash, status
        FROM products WHERE id = ? AND seller_id = ?',
        'ii',
        [$editId, $sellerId]
    );
}

function lockListingForEdit($editId, $sellerId)
{
    return listingRows(
        'SELECT status FROM products WHERE id = ? AND seller_id = ? FOR UPDATE',
        'ii',
        [$editId, $sellerId]
    );
}

function prepareListingUpdate($conn)
{
    return $conn->prepare(
        'UPDATE products
        SET category_id = ?, title = ?, description = ?, price = ?,
        item_condition = ?, image = COALESCE(?, image),
        instapay_account = ?, accepts_cash = ?
        WHERE id = ? AND seller_id = ?'
    );
}

function prepareListingInsert($conn)
{
    return $conn->prepare(
        "INSERT INTO products (
        seller_id, category_id, title, description, price,
        item_condition, image, instapay_account, accepts_cash, status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'available')"
    );
}

function preparePublicListingLookup($conn)
{
    return $conn->prepare("SELECT
        p.id,
        p.title,
        p.description,
        p.price,
        p.item_condition,
        p.image,
        p.instapay_account,
        p.accepts_cash,
        p.status,
        c.name AS category_name,
        u.fname,
        u.lname
        FROM products p
        INNER JOIN categories c
        ON p.category_id = c.id
        INNER JOIN users u
        ON p.seller_id = u.id
        WHERE p.id = ?
        AND p.admin_hidden = 0
        LIMIT 1");
}

function sellerStatement($sql, $types = '', $values = [])
{
    global $conn;

    $stmt = mysqli_prepare($conn, $sql);

    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$values);
    }

    mysqli_stmt_execute($stmt);
    return $stmt;
}

function sellerRows($sql, $types = '', $values = [])
{
    $stmt = sellerStatement($sql, $types, $values);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    return $rows;
}

// Display only local product-upload paths; do not accept arbitrary URLs.

function lockSellerListing($id, $sellerId)
{
    return sellerRows(
        'SELECT id, status FROM products WHERE id = ? AND seller_id = ? FOR UPDATE',
        'ii',
        [$id, $sellerId]
    );
}

function deleteSellerListing($id, $sellerId)
{
    return sellerStatement(
        'DELETE FROM products WHERE id = ? AND seller_id = ?',
        'ii',
        [$id, $sellerId]
    );
}

function changeSellerListingStatus($nextStatus, $id, $sellerId, $current)
{
    return sellerStatement(
        'UPDATE products SET status = ? WHERE id = ? AND seller_id = ? AND status = ?',
        'siis',
        [$nextStatus, $id, $sellerId, $current]
    );
}

function getProductColumns()
{
    return sellerRows('SHOW COLUMNS FROM products');
}

function countSellerListingsByStatus($sellerId)
{
    return sellerRows(
        'SELECT status, COUNT(*) AS quantity FROM products WHERE seller_id = ? GROUP BY status',
        'i',
        [$sellerId]
    );
}

function countFilteredSellerListings($where, $types, $values)
{
    return sellerRows(
        'SELECT COUNT(*) AS quantity FROM products p' . $where,
        $types,
        $values
    );
}

function getFilteredSellerListings($titleColumn, $imageField, $dateField, $where, $perPage, $offset, $types, $values)
{
    return sellerRows(
        'SELECT p.id, p.`' . $titleColumn . '` AS title, p.price, p.status,
        ' . $imageField . ' AS image, ' . $dateField . ' AS created_at,
        c.name AS category
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id' . $where . '
        ORDER BY p.id DESC
        LIMIT ' . $perPage . ' OFFSET ' . $offset,
        $types,
        $values
    );
}
