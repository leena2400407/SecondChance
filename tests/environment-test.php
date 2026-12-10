<?php
require_once dirname(__DIR__) . '/includes/environment.php';
$config = secondChanceConfig();
$hosted = in_array('--hosted-fixture', $argv ?? [], true);
$expected = $hosted
    ? ['host' => 'fixture.invalid', 'username' => 'fixture', 'password' => 'fixture', 'database' => 'fixture', 'base_url' => '']
    : ['host' => 'localhost', 'username' => 'root', 'password' => '', 'database' => 'sch', 'base_url' => '/SecondChance'];
$passed = $config === $expected;
echo $passed ? "PASS - environment settings\n" : "FAIL - environment settings\n";
exit($passed ? 0 : 1);
