<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/wishlist.php';

$_SESSION['csrf_token'] = 'test-token';

ob_start();
wishlistButton(42, 'catalog', false, 'test-button');
$saveButton = ob_get_clean();

ob_start();
wishlistButton(42, 'profile', true, 'test-button');
$removeButton = ob_get_clean();

$_SESSION['wishlist_notice'] = '<notice>';
ob_start();
wishlistNotice();
$notice = ob_get_clean();

$cases = [
    'rendering does not load the wishlist database model' => !function_exists('wishlistIds'),
    'save button submits product and action' => str_contains($saveButton, 'name="product_id" value="42"')
        && str_contains($saveButton, 'name="action" value="save"'),
    'remove button preserves pressed state' => str_contains($removeButton, 'name="action" value="remove"')
        && str_contains($removeButton, 'aria-pressed="true"'),
    'wishlist button contains CSRF token' => str_contains($saveButton, 'value="test-token"'),
    'notice is escaped and consumed' => str_contains($notice, '&lt;notice&gt;')
        && !isset($_SESSION['wishlist_notice']),
];

require_once dirname(__DIR__) . '/models/wishlist.php';
$cases['wishlist model loads its query helper'] = function_exists('listingRows');
$cases['invalid image path is rejected'] = listingImage('../includes/db.php') === null;
$cases['missing upload is optional'] = listingUpload(['error' => UPLOAD_ERR_NO_FILE]) === null;

$passed = 0;
foreach ($cases as $name => $result) {
    echo ($result ? 'PASS' : 'FAIL') . ' - ' . $name . PHP_EOL;
    $passed += (int) $result;
}
printf("%d/%d passed\n", $passed, count($cases));
exit($passed === count($cases) ? 0 : 1);
