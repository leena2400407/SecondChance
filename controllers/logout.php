<?php

if (!defined('SECONDCHANCE_ROUTE')) {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/includes/auth.php';

clearLoginSession();

header(
    'Location: ' . BASE_URL
    . '/login.php?message=logged_out'
);

exit;
