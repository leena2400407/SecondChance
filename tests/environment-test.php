<?php

require_once dirname(__DIR__) . '/includes/environment.php';

$config = secondChanceConfig();

$expected = [
    'host' => 'localhost',
    'username' => 'root',
    'password' => '',
    'database' => 'sch',
    'base_url' => '/SecondChance',
];

$passed = $config === $expected;

echo $passed
    ? "PASS - Local environment settings\n"
    : "FAIL - Local environment settings\n";

exit($passed ? 0 : 1);