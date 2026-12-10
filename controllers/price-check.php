<?php

if (!defined('SECONDCHANCE_ROUTE')) {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/models/PriceEstimator.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['error' => 'Use POST for price estimates.']);
    return;
}

require_once dirname(__DIR__) . '/models/PriceProductCatalog.php';

if (($_POST['action'] ?? '') === 'catalog') {
    echo json_encode(['products' => PriceProductCatalog::labels()]);
    return;
}

if (($_POST['action'] ?? '') === 'identify') {
    if (isset($_FILES['photo'])) {
        http_response_code(422);
        echo json_encode(['error' => 'Photo recognition runs in the browser. Refresh the page and try again.']);
        return;
    }
    $name = $_POST['name'] ?? '';
    if (!is_string($name) || strlen($name) > 200) {
        http_response_code(422);
        echo json_encode(['error' => 'Enter a model name of up to 200 bytes.']);
        return;
    }
    echo json_encode(['matches' => PriceProductCatalog::match($name)]);
    return;
}

$item = $_POST['item'] ?? null;
$condition = $_POST['condition'] ?? null;
$accessories = $_POST['accessories'] ?? null;
if (!is_string($item) || !preg_match('/\A[a-z0-9_]{1,40}\z/', $item)
    || !isset(PriceProductCatalog::labels()[$item])
    || !is_string($condition) || !isset(PriceEstimator::CONDITION[$condition])
    || !in_array($accessories, ['0', '1'], true)) {
    http_response_code(422);
    echo json_encode(['error' => 'Choose a valid item, condition, and accessories option.']);
    return;
}

try {
    $data = PriceEstimator::load(dirname(__DIR__) . '/models/price-data/sample-prices.csv');
    $model = new PriceEstimator($data['train']);
    $prediction = $model->predict($item, $condition, (int) $accessories);
    if ($prediction === null) {
        http_response_code(422);
        echo json_encode(['error' => 'There are too few examples for this item.']);
        return;
    }
    echo json_encode($prediction + ['data_source' => 'Synthetic demo data']);
} catch (RuntimeException $e) {
    error_log($e->getMessage());
    http_response_code(503);
    echo json_encode(['error' => 'Price estimates are temporarily unavailable.']);
}
