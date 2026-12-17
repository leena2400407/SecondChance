<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/models/PriceEstimator.php';

final class PriceEstimatorTest extends TestCase
{
    public function testLoadsTrainingAndHoldoutData(): void
    {
        $data = PriceEstimator::load(dirname(__DIR__) . '/models/price-data/sample-prices.csv');

        $this->assertNotEmpty($data['train']);
        $this->assertNotEmpty($data['test']);
        $this->assertCount(4, $data['train'][0]);
    }

    public function testReturnsNullForUnsupportedItem(): void
    {
        $data = PriceEstimator::load(dirname(__DIR__) . '/models/price-data/sample-prices.csv');
        $model = new PriceEstimator($data['train']);

        $this->assertNull($model->predict('unsupported', 'good', 0));
    }

    public function testPredictionHasExpectedFieldsAndRange(): void
    {
        $data = PriceEstimator::load(dirname(__DIR__) . '/models/price-data/sample-prices.csv');
        $model = new PriceEstimator($data['train']);
        [$item, $condition, $accessories] = $data['test'][0];
        $result = $model->predict($item, $condition, $accessories);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('estimate', $result);
        $this->assertArrayHasKey('low', $result);
        $this->assertArrayHasKey('high', $result);
        $this->assertArrayHasKey('comparables', $result);
        $this->assertGreaterThanOrEqual($result['low'], $result['estimate']);
        $this->assertLessThanOrEqual($result['high'], $result['estimate']);
        $this->assertSame(4, $result['comparables']);
    }

    public function testKnnOutperformsPerItemMeanBaselineOnHoldoutSet(): void
    {
        $data = PriceEstimator::load(dirname(__DIR__) . '/models/price-data/sample-prices.csv');
        $model = new PriceEstimator($data['train']);
        $pricesByItem = [];
        foreach ($data['train'] as [$item, $condition, $accessories, $price]) {
            $pricesByItem[$item][] = $price;
        }

        $modelError = 0.0;
        $baselineError = 0.0;
        foreach ($data['test'] as [$item, $condition, $accessories, $actual]) {
            $prediction = $model->predict($item, $condition, $accessories);
            $this->assertNotNull($prediction);
            $modelError += abs($actual - $prediction['estimate']);
            $mean = array_sum($pricesByItem[$item]) / count($pricesByItem[$item]);
            $baselineError += abs($actual - $mean);
        }

        $count = count($data['test']);
        $this->assertGreaterThan(0, $count);
        $this->assertLessThan($baselineError / $count, $modelError / $count);
    }
}
