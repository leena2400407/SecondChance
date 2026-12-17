<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/includes/environment.php';

final class EnvironmentTest extends TestCase
{
    public function testReturnsExpectedLocalConfiguration(): void
    {
        $this->assertSame([
            'host' => 'localhost',
            'username' => 'root',
            'password' => '',
            'database' => 'sch',
            'base_url' => '/SecondChance',
        ], secondChanceConfig());
    }
}
