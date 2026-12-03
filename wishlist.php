<?php
require_once __DIR__ . '/includes/auth.php';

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

require_once __DIR__ . '/includes/db.php';

$userId = (int) $_SESSION['user_id'];

try {
    if ($action === 'save') {
        $statement = $conn->prepare(
            "INSERT INTO wishlist_items (user_id, product_id)
             SELECT ?, p.id
             FROM products AS p
             WHERE p.id = ?
               AND p.status = 'available'
               AND p.admin_hidden = 0
             ON DUPLICATE KEY UPDATE created_at = wishlist_items.created_at"
        );
    } else {
        $statement = $conn->prepare(
            'DELETE FROM wishlist_items WHERE user_id = ? AND product_id = ?'
        );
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