<?php

function canShowMenuItem(string $visibility, bool $signedIn, bool $admin): bool
{
    return match ($visibility) {
        'public' => true,
        'authenticated' => $signedIn,
        'admin' => $signedIn && $admin,
        default => false,
    };
}

function loadNavigation(mysqli $connection, bool $signedIn, bool $admin): array
{
    $groups = [];
    $result = $connection->query(
        'SELECT id, parent_id, label, path, visibility
         FROM menu_items WHERE is_active = 1 ORDER BY sort_order, id'
    );

    while ($item = $result->fetch_assoc()) {
        if (canShowMenuItem($item['visibility'], $signedIn, $admin)) {
            $groups[(int) $item['parent_id']][] = $item;
        }
    }

    return $groups;
}
