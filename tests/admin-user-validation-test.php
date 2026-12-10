<?php

require_once dirname(__DIR__) . '/includes/admin-user-validation.php';

$cases = [
    'accepts a valid email' => ['student@example.com', true],
    'rejects a missing @' => ['student.example.com', false],
    'rejects an empty email' => ['', false],
    'rejects an email longer than 255 bytes' => [
        str_repeat('a', 64) . '@' . str_repeat(str_repeat('b', 48) . '.', 4) . 'com',
        false,
    ],
];

$failures = 0;

foreach ($cases as $name => [$email, $expected]) {
    $passed = isValidAdminUserEmail($email) === $expected;
    echo ($passed ? 'PASS' : 'FAIL') . " — $name" . PHP_EOL;

    if (!$passed) {
        $failures++;
    }
}

printf("%d/%d passed%s", count($cases) - $failures, count($cases), PHP_EOL);
exit($failures === 0 ? 0 : 1);