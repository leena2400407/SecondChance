<?php

require_once dirname(__DIR__) . '/models/listing-rules.php';
require_once dirname(__DIR__) . '/models/navigation.php';
require_once dirname(__DIR__) . '/models/reviews.php';

require_once dirname(__DIR__) . '/models/request-validation.php';

$cases = [
    'accepts a positive product ID' => [requestInteger('15', 1), 15],
    'rejects a product ID with trailing text' => [requestInteger('15x', 1), null],
    'rejects an array as a product ID' => [requestInteger(['15'], 1), null],
    'rejects zero for a required product ID' => [requestInteger('0', 1), null],
    'accepts zero as a message cursor' => [requestInteger('0', 0), 0],
    'rejects array input for chat text' => [hasValidChatFieldTypes(['body' => ['text']], ['body'], []), false],
    'accepts valid chat request fields' => [
        hasValidChatFieldTypes(['body' => 'Hello', 'conversation_id' => '2'], ['body'], ['conversation_id' => 1]),
        true,
    ],
    'accepts minimum price' => [isValidListingPrice('0.01'), true],
    'accepts maximum price' => [isValidListingPrice('99999999.99'), true],
    'accepts whole price' => [isValidListingPrice('450'), true],
    'rejects empty price' => [isValidListingPrice(''), false],
    'rejects zero price' => [isValidListingPrice('0.00'), false],
    'rejects negative price' => [isValidListingPrice('-5'), false],
    'rejects excessive price' => [isValidListingPrice('100000000'), false],
    'rejects extra decimal places' => [isValidListingPrice('4.125'), false],
    'rejects scientific notation' => [isValidListingPrice('1e3'), false],
    'hides available listing' => [sellerListingStatusAfter('available', 'hide'), 'hidden'],
    'restores hidden listing' => [sellerListingStatusAfter('hidden', 'restore'), 'available'],
    'marks available listing sold' => [sellerListingStatusAfter('available', 'sold'), 'sold'],
    'marks hidden listing sold' => [sellerListingStatusAfter('hidden', 'sold'), 'sold'],
    'relists sold listing' => [sellerListingStatusAfter('sold', 'relist'), 'available'],
    'rejects restore on available listing' => [sellerListingStatusAfter('available', 'restore'), null],
    'rejects sale of reserved listing' => [sellerListingStatusAfter('reserved', 'sold'), null],
    'rejects unknown action' => [sellerListingStatusAfter('available', 'invalid'), null],
    'allows editing available listing' => [isSellerListingEditable('available'), true],
    'blocks editing and deleting reserved listing' => [isSellerListingEditable('reserved'), false],
    'guest sees public item' => [canShowMenuItem('public', false, false), true],
    'guest cannot see member item' => [canShowMenuItem('authenticated', false, false), false],
    'member sees member item' => [canShowMenuItem('authenticated', true, false), true],
    'member cannot see admin item' => [canShowMenuItem('admin', true, false), false],
    'admin sees admin item' => [canShowMenuItem('admin', true, true), true],
    'unknown menu visibility is hidden' => [canShowMenuItem('invalid', true, true), false],
];

$stream = fopen('php://temp', 'w+');
fwrite($stream, str_repeat('x', 200));
$reviews = [['name' => 'Test', 'quote' => 'Works']];
$cases['writes over a longer review file'] = [writeStoredReviews($stream, $reviews), null];
rewind($stream);
$cases['reads back saved reviews'] = [readStoredReviews($stream), $reviews];
fclose($stream);

$failures = 0;
foreach ($cases as $name => [$actual, $expected]) {
    $passed = $actual === $expected;
    printf("%s - %s%s", $passed ? 'PASS' : 'FAIL', $name, PHP_EOL);
    if (!$passed) {
        $failures++;
    }
}

printf("%d/%d passed%s", count($cases) - $failures, count($cases), PHP_EOL);
exit($failures === 0 ? 0 : 1);
