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
require_once dirname(__DIR__) . '/includes/listing-functions.php';

$previewErrors = [];
$listingPublished = !empty($_SESSION['listing_published']);
unset($_SESSION['listing_published']);

$categories = [];
$categoryRows = getListingFormCategories($conn);
while ($row = $categoryRows->fetch_assoc()) {
    $categories[(int) $row['id']] = $row['name'];
}

$conditions = [
    'like_new' => 'Like New',
    'good' => 'Good',
    'fair' => 'Fair'
];

$title = '';
$category = '';
$condition = '';
$description = '';
$price = '';
$instapay = '';
$acceptsCod = true;

$sellerId = (int) $_SESSION['user_id'];
$editId = null;

if (isset($_GET['id'])) {
    $editId = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $listing = $editId ? (findSellerListingForEdit($editId, $sellerId)[0] ?? null) : null;

    if (!$listing) {
        http_response_code(404);
        exit('Listing not found.');
    }

    if (!isSellerListingEditable($listing['status'])) {
        http_response_code(409);
        exit('Resolve the reservation before editing this listing.');
    }

    $title = $listing['title'];
    $category = (string) $listing['category_id'];
    $condition = $listing['item_condition'];
    $description = $listing['description'];
    $price = (string) $listing['price'];
    $instapay = $listing['instapay_account'] ?? '';
    $acceptsCod = (bool) $listing['accepts_cash'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = formText('title');
    $category = formText('category');
    $condition = formText('item_condition');
    $description = formText('description');
    $price = formText('price');
    $instapay = formText('instapay_number');
    $acceptsCod = ($_POST['accepts_cod'] ?? '') === '1';

    // Validate the CSRF token.
    if (!validToken()) {
        $previewErrors[] =
            'Please refresh the page and try again.';
    }

    // Validate title.
    if (mb_strlen($title) < 3 || mb_strlen($title) > 150) {
        $previewErrors[] =
            'Title must contain 3 to 150 characters.';
    }

    // Validate category and condition.
    if (!array_key_exists($category, $categories)) {
        $previewErrors[] = 'Choose a valid category.';
    }

    if (!array_key_exists($condition, $conditions)) {
        $previewErrors[] = 'Choose a valid condition.';
    }

    // Validate description.
    if (
        mb_strlen($description) < 10
        || mb_strlen($description) > 3000
    ) {
        $previewErrors[] =
            'Description must contain 10 to 3000 characters.';
    }

    // Validate price format and range.
    if (!isValidListingPrice($price)) {
        $previewErrors[] =
            'Enter a price from 0.01 to 99999999.99, '
            . 'with up to two decimal places.';
    }

    // Validate the optional Instapay number.
    if (
        $instapay !== ''
        && !validPhoneNumber($instapay)
    ) {
        $previewErrors[] =
            'Instapay number must contain 7 to 15 digits, '
            . 'with an optional leading +.';
    }

    // Validate the checkbox value if submitted.
    if (isset($_POST['accepts_cod']) && !$acceptsCod) {
        $previewErrors[] =
            'Invalid cash on delivery option.';
    }

    // Require at least one payment option.
    if (!$acceptsCod && $instapay === '') {
        $previewErrors[] =
            'Enter an Instapay number or accept cash on delivery.';
    }

    if (!$previewErrors) {
        $imagePath = null;

        $inTransaction = false;

        try {
            $file = $_FILES['image'] ?? null;
            if ($editId === null || ($file !== null && ($file['error'] ?? null) !== UPLOAD_ERR_NO_FILE)) {
                $imagePath = listingUpload($file);
            }
            if ($editId === null && $imagePath === null) {
                throw new RuntimeException('Please choose a product image.');
            }

            $categoryId = (int) $category;
            $instapayAccount = $instapay === '' ? null : $instapay;
            $acceptsCash = $acceptsCod ? 1 : 0;

            if ($editId !== null) {
                $conn->begin_transaction();
                $inTransaction = true;

                $current = lockListingForEdit($editId, $sellerId)[0] ?? null;

                if (!$current || !isSellerListingEditable($current['status'])) {
                    throw new RuntimeException('This listing is no longer available for editing.');
                }

                $statement = prepareListingUpdate($conn);
                $statement->bind_param(
                    'issssssiii',
                    $categoryId, $title, $description, $price, $condition,
                    $imagePath, $instapayAccount, $acceptsCash, $editId, $sellerId
                );
                $statement->execute();
                $conn->commit();
                $inTransaction = false;
                $_SESSION['seller_flash'] = 'Listing updated.';
                header('Location: seller.php', true, 303);
                exit;
            }

            $statement = prepareListingInsert($conn);
            $statement->bind_param(
                'iissssssi',
                $sellerId,
                $categoryId,
                $title,
                $description,
                $price,
                $condition,
                $imagePath,
                $instapayAccount,
                $acceptsCash
            );
            $statement->execute();

            $_SESSION['listing_published'] = true;
            header('Location: product-form.php', true, 303);
            exit;
        } catch (RuntimeException $exception) {
            if ($inTransaction) {
                $conn->rollback();
            }

            if ($imagePath !== null && is_file(dirname(__DIR__) . '/' . $imagePath)) {
                unlink(dirname(__DIR__) . '/' . $imagePath);
            }

            if ($exception instanceof mysqli_sql_exception) {
                error_log($exception->getMessage());
                $previewErrors[] = 'Could not save the listing. Please try again.';
            } else {
                $previewErrors[] = $exception->getMessage();
            }
        }
    }
}

require dirname(__DIR__) . '/views/product-form.php';
