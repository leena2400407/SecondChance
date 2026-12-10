<?php

function loadStoredReviews(string $filePath): array
{
    if (!is_file($filePath)) {
        return [];
    }

    $raw = @file_get_contents($filePath);
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }

    $valid = [];
    foreach ($decoded as $item) {
        if (
            is_array($item)
            && is_string($item['name'] ?? null)
            && is_string($item['quote'] ?? null)
        ) {
            $valid[] = $item;
        }
    }

    return $valid;
}

function readStoredReviews($stream): array
{
    $raw = stream_get_contents($stream);
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($decoded) ? $decoded : [];
}

function writeStoredReviews($stream, array $reviews): ?string
{
    $encoded = json_encode($reviews, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($encoded === false) {
        return 'Could not encode your review.';
    }

    $payload = $encoded . PHP_EOL;
    if (!rewind($stream) || fwrite($stream, $payload) !== strlen($payload)
        || !ftruncate($stream, strlen($payload)) || !fflush($stream)) {
        return 'Could not save your review. Please try again.';
    }
    return null;
}
