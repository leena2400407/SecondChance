<?php

if (!defined('SECONDCHANCE_ROUTE')) {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/models/marketplace.php';
require_once dirname(__DIR__) . '/models/reviews.php';

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/models/wishlist.php';
require_once dirname(__DIR__) . '/includes/wishlist.php';

$savedProducts = isLoggedIn() ? wishlistIds((int) $_SESSION['user_id']) : [];

$studentCount = 0;
$rehomedCount = 0;
$savedTotal = 0.0;
$dbCategories = [];
$dbProducts = [];

try {
    $userRow = countStudents($conn)->fetch_assoc();
    $studentCount = (int) ($userRow['total'] ?? 0);

    $productRow = getSoldListingTotals($conn)->fetch_assoc();
    $rehomedCount = (int) ($productRow['sold_count'] ?? 0);
    $savedTotal = (float) ($productRow['sold_total'] ?? 0);

    $catResult = getMarketplaceCategories($conn);
    if ($catResult) {
        $dbCategories = $catResult->fetch_all(MYSQLI_ASSOC);
    }

    $prodResult = getAvailableListings($conn);
    if ($prodResult) {
        $dbProducts = $prodResult->fetch_all(MYSQLI_ASSOC);
    }
} catch (mysqli_sql_exception $e) {
    error_log($e->getMessage());
}


$reviews = []; // Start with real reviews on the deployed website.

$reviewsFile = dirname(__DIR__) . '/data/reviews.json';
$reviewErrors = [];
$reviewFlash = $_SESSION['review_flash'] ?? '';
unset($_SESSION['review_flash']);

$reviewModerationError = $_SESSION['review_moderation_error'] ?? '';
unset($_SESSION['review_moderation_error']);

$reviewName = isLoggedIn() ? ($_SESSION['full_name'] ?? $_SESSION['fname'] ?? '') : '';
$reviewQuote = '';
$editReviewId = '';
$showReviewForm = false;


function canEditStoredReview(array $item, string $reviewId): bool
{
    if (isAdmin()) {
        return true;
    }

    $currentUserId = isLoggedIn() ? (int) ($_SESSION['user_id'] ?? 0) : 0;
    $ownerId = isset($item['user_id']) ? (int) $item['user_id'] : 0;

    if ($ownerId > 0) {
        return $currentUserId > 0 && $ownerId === $currentUserId;
    }

    $sessionIds = $_SESSION['my_review_ids'] ?? [];
    if (is_array($sessionIds) && in_array($reviewId, $sessionIds, true)) {
        return true;
    }

    // Allow editing legacy entries saved before IDs/ownership were attached.
    return empty($item['id']);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && formText('action') === 'delete_review') {

    if (!isAdmin() || !validToken()) {
        http_response_code(403);
        exit('You are not authorized to delete reviews.');
    }

    $deleteError = deleteStoredReview(
        $reviewsFile,
        formText('review_id')
    );

    if ($deleteError === null) {
        $_SESSION['review_flash'] = 'Review deleted successfully.';
    } else {
        $_SESSION['review_moderation_error'] = $deleteError;
    }

    header('Location: index.php#testimonialsSection');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && in_array(formText('action'), ['add_review', 'edit_review'], true)) {
    $reviewAction = formText('action');
    $showReviewForm = true;
    $reviewName = formText('reviewer_name');
    $reviewQuote = formText('review_quote');
    $editReviewId = $reviewAction === 'edit_review' ? formText('review_id') : '';

    if (!validToken()) {
        $reviewErrors[] = 'Please refresh the page and try again.';
    }

    if ($reviewAction === 'edit_review' && $editReviewId === '') {
        $reviewErrors[] = 'Invalid review selected for editing.';
    }

    if (mb_strlen($reviewName) < 2 || mb_strlen($reviewName) > 60) {
        $reviewErrors[] = 'Name must contain 2 to 60 characters.';
    }

    if (mb_strlen($reviewQuote) < 10 || mb_strlen($reviewQuote) > 500) {
        $reviewErrors[] = 'Review must contain 10 to 500 characters.';
    }

    if (!$reviewErrors) {
        $dir = dirname($reviewsFile);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            $reviewErrors[] = 'Could not prepare the reviews storage folder.';
        } else {
            $fp = @fopen($reviewsFile, 'c+');
            if (!$fp || !flock($fp, LOCK_EX)) {
                if ($fp) {
                    fclose($fp);
                }
                $reviewErrors[] = 'Could not save your review. Please try again.';
            } else {
                $stored = readStoredReviews($fp);

                if ($reviewAction === 'add_review') {
                    $newReviewId = bin2hex(random_bytes(8));
                    array_unshift($stored, [
                        'id' => $newReviewId,
                        'user_id' => isLoggedIn() ? (int) $_SESSION['user_id'] : null,
                        'name' => $reviewName,
                        'quote' => $reviewQuote,
                        'created_at' => date('c'),
                    ]);

                    if (!isset($_SESSION['my_review_ids']) || !is_array($_SESSION['my_review_ids'])) {
                        $_SESSION['my_review_ids'] = [];
                    }
                    $_SESSION['my_review_ids'][] = $newReviewId;
                } else {
                    $foundAndUpdated = false;
                    foreach ($stored as $idx => $item) {
                        if (!is_array($item)) {
                            continue;
                        }
                        $itemId = reviewFallbackId($item);
                        if ($itemId === $editReviewId) {
                            if (!canEditStoredReview($item, $itemId)) {
                                $reviewErrors[] = 'You can only edit your own review.';
                                break;
                            }
                            $stored[$idx]['id'] = $itemId;
                            if (!isset($stored[$idx]['user_id']) && isLoggedIn()) {
                                $stored[$idx]['user_id'] = (int) $_SESSION['user_id'];
                            }
                            $stored[$idx]['name'] = $reviewName;
                            $stored[$idx]['quote'] = $reviewQuote;
                            $stored[$idx]['updated_at'] = date('c');

                            if (!isset($_SESSION['my_review_ids']) || !is_array($_SESSION['my_review_ids'])) {
                                $_SESSION['my_review_ids'] = [];
                            }
                            if (!in_array($itemId, $_SESSION['my_review_ids'], true)) {
                                $_SESSION['my_review_ids'][] = $itemId;
                            }
                            $foundAndUpdated = true;
                            break;
                        }
                    }

                    if (!$reviewErrors && !$foundAndUpdated) {
                        $reviewErrors[] = 'The selected review could not be found.';
                    }
                }

                if (!$reviewErrors) {
                    $saveError = writeStoredReviews($fp, $stored);
                    if ($saveError !== null) {
                        $reviewErrors[] = $saveError;
                    }
                }

                flock($fp, LOCK_UN);
                fclose($fp);
            }
        }

        if (!$reviewErrors) {
            $_SESSION['review_flash'] = $reviewAction === 'edit_review'
                ? 'Your review has been updated.'
                : 'Thank you! Your review has been added.';
            header('Location: index.php#testimonialsSection');
            exit;
        }
    }
}

foreach (loadStoredReviews($reviewsFile) as $review) {
    $id = reviewFallbackId($review);
    $reviews[] = [
        'id' => $id,
        'name' => $review['name'],
        'quote' => $review['quote'],
        'can_edit' => canEditStoredReview($review, $id),
    ];
}
$slideProducts = array_slice($dbProducts, 0, 6);

require dirname(__DIR__) . '/views/index.php';
