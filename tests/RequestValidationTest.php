<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/models/request-validation.php';

final class RequestValidationTest extends TestCase
{
    public function testAcceptsPositiveIntegerString(): void
    {
        $this->assertSame(15, requestInteger('15', 1));
    }

    public function testRejectsIntegerWithTrailingText(): void
    {
        $this->assertNull(requestInteger('15x', 1));
    }

    public function testRejectsArrayAsInteger(): void
    {
        $this->assertNull(requestInteger(['15'], 1));
    }

    public function testRejectsZeroWhenMinimumIsOne(): void
    {
        $this->assertNull(requestInteger('0', 1));
    }

    public function testAcceptsZeroWhenMinimumIsZero(): void
    {
        $this->assertSame(0, requestInteger('0', 0));
    }

    public function testRejectsArrayForChatText(): void
    {
        $this->assertFalse(hasValidChatFieldTypes(['body' => ['text']], ['body'], []));
    }

    public function testAcceptsValidChatFields(): void
    {
        $this->assertTrue(hasValidChatFieldTypes(
            ['body' => 'Hello', 'conversation_id' => '2'],
            ['body'],
            ['conversation_id' => 1]
        ));
    }
}
