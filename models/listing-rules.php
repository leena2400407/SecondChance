<?php

function isValidListingPrice(string $price): bool
{
    return preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', $price) === 1
        && (float) $price >= 0.01
        && (float) $price <= 99999999.99;
}

function sellerListingStatusAfter(string $status, string $action): ?string
{
    return match ($action) {
        'hide' => $status === 'available' ? 'hidden' : null,
        'restore' => $status === 'hidden' ? 'available' : null,
        'sold' => in_array($status, ['available', 'hidden'], true) ? 'sold' : null,
        'relist' => $status === 'sold' ? 'available' : null,
        default => null,
    };
}

function isSellerListingEditable(string $status): bool
{
    return $status !== 'reserved';
}
