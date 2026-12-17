<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/includes/admin-user-validation.php';

final class AdminUserValidationTest extends TestCase
{
    public function testAcceptsValidEmail(): void
    {
        $this->assertTrue(isValidAdminUserEmail('student@example.com'));
    }

    public function testRejectsEmailWithoutAtSign(): void
    {
        $this->assertFalse(isValidAdminUserEmail('student.example.com'));
    }

    public function testRejectsEmptyEmail(): void
    {
        $this->assertFalse(isValidAdminUserEmail(''));
    }

    public function testRejectsEmailLongerThan255Bytes(): void
    {
        $email = str_repeat('a', 64) . '@' . str_repeat(str_repeat('b', 48) . '.', 4) . 'com';
        $this->assertGreaterThan(255, strlen($email));
        $this->assertFalse(isValidAdminUserEmail($email));
    }
}
