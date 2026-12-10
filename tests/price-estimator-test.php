<?php

require_once dirname(__DIR__) . '/models/PriceEstimator.php';

$data = PriceEstimator::load(dirname(__DIR__) . '/models/price-data/sample-prices.csv');
$model = new PriceEstimator($data['train']);
$items = [];
foreach ($data['train'] as [$item, $condition, $accessories, $price]) {
    $items[$item][] = $price;
}

$modelError = $baselineError = 0.0;
foreach ($data['test'] as [$item, $condition, $accessories, $price]) {
    $result = $model->predict($item, $condition, $accessories);
    if (!$result || $result['estimate'] < $result['low'] || $result['estimate'] > $result['high']) {
        exit(1);
    }
    $modelError += abs($price - $result['estimate']);
    $baselineError += abs($price - array_sum($items[$item]) / count($items[$item]));
}
if ($model->predict('unsupported', 'good', 0) !== null) exit(1);
$count = count($data['test']);
printf("Synthetic holdout (%d examples): KNN MAE %.2f EGP, per-item mean baseline MAE %.2f EGP\n",
    $count, $modelError / $count, $baselineError / $count);
