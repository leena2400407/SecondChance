<?php

final class PriceProductCatalog
{
    private const PRODUCTS = [
        'arduino_uno' => ['Arduino Uno Rev3 Starter Kit', ['arduino uno rev3', 'arduino uno r3', 'arduino uno']],
        'casio_991' => ['Casio fx-991EX ClassWiz', ['fx991ex', 'fx 991ex', 'fx 991 ex']],
        'casio_991es_plus' => ['Casio fx-991ES PLUS', ['fx991esplus', 'fx991es plus', 'fx 991es plus', 'fx 991 es plus', 'fx991 es plus']],
        'ti84_calc' => ['TI-84 Plus CE', ['ti84 plus ce', 'ti 84 plus ce']],
        'stewart_calc' => ['Stewart Calculus: Early Transcendentals', ['stewart calculus', 'calculus early transcendentals']],
        'medical_coat' => ['Medical lab coat and dissection set', ['medical lab coat and dissection set', 'lab coat dissection kit']],
        'architecture_set' => ['Rotring pens and T-square set', ['rotring pens and t square', 'rotring technical pens', 'rotring']],
        'raspberry_pi' => ['Raspberry Pi 4 Model B (4GB)', ['raspberry pi 4 model b 4gb', 'raspberry pi 4b 4gb']],
    ];

    public static function labels(): array
    {
        return array_map(static fn(array $product): string => $product[0], self::PRODUCTS);
    }

    public static function match(string $text): array
    {
        $normalized = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($text)));
        $matches = [];
        foreach (self::PRODUCTS as $id => [$label, $aliases]) {
            foreach ($aliases as $alias) {
                if (str_contains(' ' . $normalized . ' ', ' ' . $alias . ' ')) {
                    $matches[] = ['id' => $id, 'label' => $label];
                    break;
                }
            }
        }
        return $matches;
    }
}
