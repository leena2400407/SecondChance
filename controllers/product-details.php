<?php

if (!defined('SECONDCHANCE_ROUTE')) {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/models/listings.php';
require_once dirname(__DIR__) . '/models/request-validation.php';

// Start the existing authentication/session system
require_once dirname(__DIR__) . '/includes/auth.php';

// Check if the user is logged in
requireLogin();

// Connect to the existing MySQL database
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/models/wishlist.php';
require_once dirname(__DIR__) . '/includes/wishlist.php';
$savedProducts = wishlistIds((int) $_SESSION['user_id']);

// Get the product ID from the URL
$productId = requestInteger($_GET['id'] ?? null, 1) ?? 0;


// Initially, no product is selected
$productData = null;

// Check that the ID is valid
if ($productId > 0) {

    // Retrieve product information,
    // category name, and seller name
    // Prepare the SQL query
    $stmt = preparePublicListingLookup($conn);

    // Attach the product ID to the query
    $stmt->bind_param("i", $productId);

    // Execute the query
    $stmt->execute();

    // Get the result
    $result = $stmt->get_result();

    // Check if the product exists
    if ($result->num_rows === 1) {

        // Store the product information
        $row = $result->fetch_assoc();

        // Prepare data for the frontend
        $productData = [
            'id' => (int) $row['id'],
            'status' => $row['status'],
            'title' => $row['title'],
            'description' => $row['description'],
            'price' => (float) $row['price'],
            'condition' => ucfirst(
                str_replace('_', ' ', $row['item_condition'])
            ),
            'image' => $row['image'],
            'majorName' => $row['category_name'],
            'sellerName' => $row['fname'] . ' ' . $row['lname'],
            'sellerAvatar' => strtoupper(
                substr($row['fname'], 0, 1)
            ),
            'instapay' => !empty($row['instapay_account']),
            'deposit' => false,
            'exchange' => false
        ];
    }

    // Close the prepared statement
    $stmt->close();
}

require dirname(__DIR__) . '/views/product-details.php';
