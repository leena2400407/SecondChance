<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/includes/db.php';

class DatabaseTest extends TestCase
{
    public function testRepeatedCallsReturnSameInstance(): void
    {
        global $servername, $USERNAME, $PASSWORD, $DB;

        $first = Database::getInstance(
            $servername, $USERNAME, $PASSWORD, $DB
        );

        $second = Database::getInstance(
            $servername, $USERNAME, $PASSWORD, $DB
        );

        $this->assertSame($first, $second);
    }

    public function testRepeatedCallsReturnSameConnection(): void
    {
        global $conn;

        $first = Database::getInstance(
            'localhost', 'root', '', 'sch'
        );

        $second = Database::getInstance(
            'localhost', 'root', '', 'sch'
        );

        $this->assertSame(
            $first->getConnection(),
            $second->getConnection()
        );
    }

    public function testExistingConnectionUsesSingleton(): void
    {
        global $conn;

        $this->assertSame(
            Database::getInstance('localhost', 'root', '', 'sch')
                ->getConnection(),
            $conn
        );
    }

    public function testConstructorIsPrivate(): void
    {
        $reflection = new ReflectionClass(Database::class);

        $this->assertTrue(
            $reflection->getConstructor()->isPrivate()
        );
    }

    public function testInstancePropertyIsPrivateAndStatic(): void
    {
        $reflection = new ReflectionClass(Database::class);
        $property = $reflection->getProperty('instance');

        $this->assertTrue($property->isPrivate());
        $this->assertTrue($property->isStatic());
    }

    public function testCloningIsBlocked(): void
    {
        $instance = Database::getInstance(
            'localhost', 'root', '', 'sch'
        );

        $this->expectException(Error::class);

        clone $instance;
    }

    public function testUnserializationIsBlocked(): void
    {
        $this->expectException(LogicException::class);

        unserialize('O:8:"Database":0:{}');
    }

    public function testConnectionUsesUtf8mb4(): void
    {
        global $conn;

        $this->assertSame(
            'utf8mb4',
            $conn->character_set_name()
        );
    }

    public function testDatabaseRespondsToQuery(): void
    {
        global $conn;

        $result = $conn->query('SELECT 1');

        $this->assertSame(1, (int) $result->fetch_row()[0]);
    }
}
