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
function reviewFallbackId(array $item): string
{
    $existingId = $item['id'] ?? '';
    if (is_string($existingId) && $existingId !== '') {
        return $existingId;
    }

    return substr(
        sha1(($item['name'] ?? '') . '|' . ($item['created_at'] ?? '') . '|' . ($item['quote'] ?? '')),
        0,
        16
    );
}

/** Delete one review under an exclusive lock. */
function deleteStoredReview(string $filePath, string $reviewId): ?string
{
    if (!preg_match('/\A[a-f0-9]{16}\z/', $reviewId)) {
        return 'Invalid review selected.';
    }

    $stream = @fopen($filePath, 'r+');

    if (!$stream) {
        return 'The review could not be found or opened.';
    }

    if (!flock($stream, LOCK_EX)) {
        fclose($stream);
        return 'Could not lock reviews. Please try again.';
    }

    try {
        $raw = stream_get_contents($stream);
        $stored = is_string($raw) ? json_decode($raw, true) : null;

        if (!is_array($stored)) {
            return 'Could not read saved reviews. No reviews were deleted.';
        }

        foreach ($stored as $index => $item) {
            if (is_array($item) && reviewFallbackId($item) === $reviewId) {
                unset($stored[$index]);

                return writeStoredReviews(
                    $stream,
                    array_values($stored)
                );
            }
        }

        return 'The selected review could not be found.';

    } finally {
        flock($stream, LOCK_UN);
        fclose($stream);
    }
}
