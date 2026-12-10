<?php

if (!defined('SECONDCHANCE_ROUTE')) {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/models/listings.php';
require_once dirname(__DIR__) . '/models/listing-rules.php';

require_once dirname(__DIR__) . '/includes/auth.php';
requireLogin();
require_once dirname(__DIR__) . '/includes/db.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$sellerId = (int) $_SESSION['user_id'];
$errors = [];
$products = [];
$stats = ['available' => 0, 'reserved' => 0, 'sold' => 0, 'hidden' => 0];
$total = 0;
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 12;
$query = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
$status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
$labels = ['available' => 'Available', 'reserved' => 'Reserved', 'sold' => 'Sold', 'hidden' => 'Hidden'];

if (!isset($labels[$status])) {
    $status = '';
}

$flash = $_SESSION['seller_flash'] ?? '';
unset($_SESSION['seller_flash']);

function sellerImage($path)
{
    if (!is_string($path)) {
        return null;
    }

    $path = str_replace('\\', '/', $path);

    if (!preg_match('~\Auploads/(?:products/)?[a-zA-Z0-9_-]+\.(?:jpg|jpeg|png|webp)\z~i', $path)) {
        return null;
    }

    return is_file(dirname(__DIR__) . '/' . $path) ? $path : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $inTransaction = false;
    $action = '';

    try {
        if (!validToken()) {
            throw new RuntimeException('Your form expired. Refresh the page and try again.');
        }

        $id = filter_var(
            $_POST['product_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        $action = $_POST['action'] ?? '';

        if (!$id || !in_array($action, ['hide', 'restore', 'sold', 'relist', 'delete'], true)) {
            throw new RuntimeException('Choose a valid product action.');
        }

        mysqli_begin_transaction($conn);
        $inTransaction = true;

        $owned = lockSellerListing($id, $sellerId);

        if (!$owned) {
            throw new RuntimeException('This listing does not belong to your account.');
        }

        $current = $owned[0]['status'];

        if ($action === 'delete') {
            if (!isSellerListingEditable($current)) {
                throw new RuntimeException('Resolve the reservation before deleting this listing.');
            }

            $statement = deleteSellerListing($id, $sellerId);
            if (mysqli_stmt_affected_rows($statement) !== 1) {
                throw new RuntimeException('The listing could not be deleted.');
            }
            mysqli_stmt_close($statement);
            mysqli_commit($conn);
            $inTransaction = false;
            $_SESSION['seller_flash'] = 'Listing deleted.';
            header('Location: seller.php', true, 303);
            exit;
        }

        $nextStatus = sellerListingStatusAfter($current, $action);
        if ($nextStatus === null) {
            throw new RuntimeException(match ($action) {
                'hide' => 'Only available products can be hidden.',
                'restore' => 'Only hidden products can be restored.',
                'sold' => 'Only available or hidden listings can be marked as sold.',
                'relist' => 'Only sold listings can be listed again.',
            });
        }

        $stmt = changeSellerListingStatus($nextStatus, $id, $sellerId, $current);

        $changed = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);

        if ($changed !== 1) {
            throw new RuntimeException('The listing was not updated. Refresh and try again.');
        }

        mysqli_commit($conn);
        $inTransaction = false;

        $_SESSION['seller_flash'] = [
            'hide' => 'Listing hidden successfully.',
            'restore' => 'Listing is available again.',
            'sold' => 'Listing marked as sold.',
            'relist' => 'Listing is available again.'
        ][$action];

        header('Location: seller.php');
        exit;
    } catch (Throwable $e) {
        if ($inTransaction) {
            mysqli_rollback($conn);
        }

        if ($e instanceof mysqli_sql_exception) {
            error_log($e->getMessage());
            if ($action === 'delete') {
                $errors[] = (int) $e->getCode() === 1451
                    ? 'This listing has linked records, such as conversations. Use Hide listing if it is available.'
                    : 'Could not delete the listing. Please try again.';
            } else {
                $errors[] = 'Could not update the listing. Confirm that products.status supports available, hidden and sold, then try again. The PHP error log contains the database error.';
            }
        } else {
            $errors[] = $e->getMessage();
        }
    }
}

try {
    $columnRows = getProductColumns();
    $columns = array_column($columnRows, 'Field');

    // Accept common product-name columns while the schema is being aligned.
    $titleColumn = null;

    foreach (['title', 'product_title', 'name', 'product_name'] as $candidate) {
        if (in_array($candidate, $columns, true)) {
            $titleColumn = $candidate;
            break;
        }
    }

    $missing = array_diff(['id', 'seller_id', 'category_id', 'price', 'status'], $columns);

    if (!$titleColumn || $missing) {
        throw new RuntimeException(
            'The products table needs a product-name column and the id, seller_id, category_id, price, and status columns. Check its Structure in phpMyAdmin.'
        );
    }

    $counts = countSellerListingsByStatus($sellerId);

    foreach ($counts as $count) {
        if (isset($stats[$count['status']])) {
            $stats[$count['status']] = (int) $count['quantity'];
        }
    }

    $where = ' WHERE p.seller_id = ?';
    $types = 'i';
    $values = [$sellerId];

    if ($query !== '') {
        $where .= ' AND p.`' . $titleColumn . '` LIKE ?';
        $types .= 's';
        $values[] = '%' . $query . '%';
    }

    if ($status !== '') {
        $where .= ' AND p.status = ?';
        $types .= 's';
        $values[] = $status;
    }

    $total = (int) countFilteredSellerListings($where, $types, $values)[0]['quantity'];

    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;

    $imageField = in_array('image', $columns, true) ? 'p.image' : 'NULL';
    $dateField = in_array('created_at', $columns, true) ? 'p.created_at' : 'NULL';

    $products = getFilteredSellerListings($titleColumn, $imageField, $dateField, $where, $perPage, $offset, $types, $values);
} catch (Throwable $e) {
    error_log($e->getMessage());
    $errors[] = $e instanceof mysqli_sql_exception
        ? 'Could not load your listings. Check the products and categories tables.'
        : $e->getMessage();
}

require dirname(__DIR__) . '/views/seller.php';
