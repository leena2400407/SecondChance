<?php
require_once dirname(__DIR__) . '/includes/admin-user-validation.php';
require_once __DIR__ . '/Database.php';

require_once __DIR__ . '/environment.php';
$config = secondChanceConfig();
$servername = $config['host'];
$USERNAME = $config['username'];
$PASSWORD = $config['password'];
$DB = $config['database'];
unset($config);


try {
    $conn = Database::getInstance(
        $servername,
        $USERNAME,
        $PASSWORD,
        $DB
    )->getConnection();
} catch (mysqli_sql_exception $e) {
    error_log($e->getMessage());

    http_response_code(500);
    exit("Database connection failed. Please try again later.");
}
?>