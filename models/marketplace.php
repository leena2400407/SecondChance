<?php

function countStudents($conn)
{
    return $conn->query("SELECT COUNT(*) AS total FROM users WHERE role = 'user'");
}

function getSoldListingTotals($conn)
{
    return $conn->query(
        "SELECT COUNT(*) AS sold_count, COALESCE(SUM(price), 0) AS sold_total
        FROM products
        WHERE status = 'sold' AND admin_hidden = 0"
    );
}

function getMarketplaceCategories($conn)
{
    return $conn->query('SELECT id, name FROM categories ORDER BY name ASC');
}

function getAvailableListings($conn)
{
    return $conn->query(
        "SELECT p.id, p.category_id, p.title, p.description, p.price,
        p.item_condition, p.image, p.instapay_account, p.accepts_cash,
        COALESCE(c.name, 'Uncategorized') AS category_name,
        u.fname, u.lname
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN users u ON u.id = p.seller_id
        WHERE p.status = 'available' AND p.admin_hidden = 0
        ORDER BY p.id DESC"
    );
}
