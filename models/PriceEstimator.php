<?php

final class PriceEstimator
{
    public const CONDITION = ['fair' => 0, 'good' => 1, 'like_new' => 2, 'new' => 3];

    public function __construct(private array $training)
    {
    }

    public static function load(string $path): array
    {
        $file = fopen($path, 'r');
        if ($file === false) {
            throw new RuntimeException('Price dataset unavailable.');
        }

        try {
            $sets = ['train' => [], 'test' => []];
            if (fgetcsv($file, 0, ',', '"', '') !== ['item', 'condition', 'accessories', 'price_egp', 'split']) {
                throw new RuntimeException('Invalid price dataset header.');
            }
            while (($row = fgetcsv($file, 0, ',', '"', '')) !== false) {
                if ($row === [null]) continue;
                if (count($row) !== 5) throw new RuntimeException('Invalid price dataset row.');
                [$item, $condition, $accessories, $price, $split] = $row;
                if (!preg_match('/\A[a-z0-9_]+\z/', $item) || !isset(self::CONDITION[$condition], $sets[$split])
                    || !in_array($accessories, ['0', '1'], true) || !is_numeric($price)
                    || !is_finite((float) $price) || (float) $price <= 0) {
                    throw new RuntimeException('Invalid price dataset values.');
                }
                $sets[$split][] = [$item, $condition, (int) $accessories, (float) $price];
            }
            return $sets;
        } finally {
            fclose($file);
        }
    }

    public function predict(string $item, string $condition, int $accessories): ?array
    {
        $neighbors = [];
        foreach ($this->training as [$rowItem, $rowCondition, $rowAccessories, $price]) {
            if ($rowItem !== $item) continue;

            $distance = 2 * abs(self::CONDITION[$condition] - self::CONDITION[$rowCondition])
                + abs($accessories - $rowAccessories);
            $neighbors[] = [$distance, $price];
        }
        if (count($neighbors) < 4) return null;

        usort($neighbors, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        $closest = array_slice($neighbors, 0, 4);
        $prices = array_column($closest, 1);
        $total = $weights = 0.0;
        foreach ($closest as [$distance, $price]) {
            $weight = 1 / (1 + $distance);
            $total += $price * $weight;
            $weights += $weight;
        }

        return [
            'estimate' => round($total / $weights, 2),
            'low' => round(min($prices), 2),
            'high' => round(max($prices), 2),
            'comparables' => count($closest),
        ];
    }
}
