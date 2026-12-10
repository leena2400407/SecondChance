<?php

function prepareLoginLookup($conn)
{
    return mysqli_prepare(
        $conn,
        'SELECT id, fname, lname, password, role
        FROM users
        WHERE email = ?
        LIMIT 1'
    );
}

function prepareSignupEmailLookup($conn)
{
    return mysqli_prepare(
        $conn,
        'SELECT id FROM users WHERE email = ? LIMIT 1'
    );
}

function prepareAccountInsert($conn)
{
    return mysqli_prepare(
        $conn,
        'INSERT INTO users
        (fname, lname, email, password, phone, role)
        VALUES (?, ?, ?, ?, ?, ?)'
    );
}

function prepareProfileLookup($conn)
{
    return mysqli_prepare(
        $conn,
        'SELECT id, fname, lname, email, phone, password, created_at
        FROM users WHERE id = ? LIMIT 1'
    );
}

function prepareProfileWishlist($conn)
{
    return mysqli_prepare(
        $conn,
        "SELECT
        p.id,
        p.title,
        p.price,
        p.image,
        COALESCE(c.name, 'Uncategorized') AS category_name
        FROM wishlist_items wi
        INNER JOIN products p
        ON p.id = wi.product_id
        LEFT JOIN categories c
        ON c.id = p.category_id
        WHERE wi.user_id = ?
        AND p.admin_hidden = 0
        ORDER BY wi.created_at DESC"
);
}

function prepareProfileUpdate($conn)
{
    return mysqli_prepare(
        $conn,
        'UPDATE users
        SET fname = ?, lname = ?, phone = ?
        WHERE id = ?'
    );
}

function preparePasswordUpdate($conn)
{
    return mysqli_prepare(
        $conn,
        'UPDATE users
        SET password = ?
        WHERE id = ? AND BINARY password = ?'
    );
}
