<?php

function toolsQuery(
    mysqli $conn,
    string $sql,
    string $types,
    array $values
): mysqli_stmt {
    $statement = $conn->prepare($sql);
    $statement->bind_param($types, ...$values);
    $statement->execute();

    return $statement;
}

function setAdminListingVisibility($conn, $hidden, $targetId)
{
    return toolsQuery(
        $conn,
        'UPDATE products SET admin_hidden = ?
        WHERE id = ? AND admin_hidden = ?',
        'iii',
        [$hidden, $targetId, 1 - $hidden]
    );
}

function addCategory($conn, $name)
{
    return toolsQuery(
        $conn,
        'INSERT INTO categories (name) VALUES (?)',
        's',
        [$name]
    );
}

function renameCategory($conn, $name, $targetId)
{
    return toolsQuery(
        $conn,
        'UPDATE categories SET name = ? WHERE id = ?',
        'si',
        [$name, $targetId]
    );
}

function deleteCategory($conn, $targetId)
{
    return toolsQuery(
        $conn,
        'DELETE FROM categories WHERE id = ?',
        'i',
        [$targetId]
    );
}

function insertAdminActivity($conn, $userId, $action, $targetId)
{
    return toolsQuery(
        $conn,
        'INSERT INTO admin_activity (admin_id, action, target_id) VALUES (?, ?, ?)',
        'isi',
        [$userId, $action, $targetId]
    );
}

function getModerationCategories($conn)
{
    return $conn->query(
        'SELECT id, name FROM categories ORDER BY name'
    );
}

function getAdminActivity($conn)
{
    return $conn->query(
        "SELECT a.admin_id, a.action, a.target_id, a.created_at,
        CONCAT(u.fname, ' ', u.lname) AS admin_name
        FROM admin_activity AS a
        LEFT JOIN users AS u ON u.id = a.admin_id
        ORDER BY a.id DESC
        LIMIT 100"
    );
}
