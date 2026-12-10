<?php

/** One shared database connection per PHP request. */
final class Database
{
    private static ?Database $instance = null;
    private mysqli $connection;

    private function __construct(string $host, string $username, string $password, string $database)
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->connection = mysqli_connect($host, $username, $password, $database);
        mysqli_set_charset($this->connection, 'utf8mb4');
    }

    public static function getInstance(string $host, string $username, string $password, string $database): self
    {
        if (self::$instance === null) {
            self::$instance = new self($host, $username, $password, $database);
        }

        return self::$instance;
    }

    public function getConnection(): mysqli
    {
        return $this->connection;
    }

    private function __clone(): void
    {
    }

    public function __wakeup(): void
    {
        throw new LogicException('Cannot unserialize a Database singleton.');
    }
}
