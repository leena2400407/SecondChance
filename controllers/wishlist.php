<?php

if (!defined('SECONDCHANCE_ROUTE')) {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/models/wishlist.php';

require_once dirname(__DIR__) . '/includes/auth.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

requireLogin();

if (!validToken()) {
    http_response_code(403);
    exit('Refresh the page and try again.');
}

$productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
$action = $_POST['action'] ?? '';

if (!$productId || !in_array($action, ['save', 'remove'], true)) {
    http_response_code(400);
    exit('Invalid wishlist request.');
}

require_once dirname(__DIR__) . '/includes/db.php';

$userId = (int) $_SESSION['user_id'];

try {
    if ($action === 'save') {
        $statement = prepareWishlistSave($conn);
    } else {
        $statement = prepareWishlistRemoval($conn);
    }

    $statement->bind_param('ii', $userId, $productId);
    $statement->execute();
} catch (mysqli_sql_exception $exception) {
    error_log($exception->getMessage());
    $_SESSION['wishlist_notice'] = 'Could not update your wishlist. Please try again.';
}

$destination = match ($_POST['origin'] ?? '') {
    'profile' => 'profile.php#wishlist',
    'details' => 'product-details.php?id=' . $productId,
    default => 'index.php#showcaseSection',
};

header('Location: ' . $destination, true, 303);
exit;
