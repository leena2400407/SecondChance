<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/UserRepository.php';
require_once dirname(__DIR__) . '/includes/CreateUserCommand.php';
require_once dirname(__DIR__) . '/includes/UpdateUserCommand.php';
require_once dirname(__DIR__) . '/includes/DeleteUserCommand.php';

/**
 * Database-backed integration tests for the user repository and command classes.
 * Each test runs inside a transaction and rolls back its changes.
 */
final class UserManagementIntegrationTest extends TestCase
{
    private mysqli $connection;
    private UserRepository $repository;
    private string $email;
    private int $userId;

    protected function setUp(): void
    {
        global $conn;
        $this->connection = $conn;
        $this->connection->begin_transaction();
        $this->repository = new UserRepository($this->connection);
        $this->email = 'phpunit_' . bin2hex(random_bytes(6)) . '@example.test';
        $this->userId = $this->repository->create(
            'Test', 'User', $this->email, null, 'user', password_hash('test-password', PASSWORD_DEFAULT)
        );
    }

    protected function tearDown(): void
    {
        if ($this->connection->errno === 0) {
            $this->connection->rollback();
        }
    }

    public function testCreateUserCommandCreatesUser(): void
    {
        $email = 'command_' . bin2hex(random_bytes(6)) . '@example.test';
        $command = new CreateUserCommand($this->repository);

        $id = $command->execute('Command', 'Created', $email, null, 'user', 'hash');

        $this->assertGreaterThan(0, $id);
        $statement = $this->connection->prepare('SELECT email FROM users WHERE id = ?');
        $statement->bind_param('i', $id);
        $statement->execute();
        $row = $statement->get_result()->fetch_assoc();
        $statement->close();
        $this->assertSame($email, $row['email']);
    }

    public function testRepositoryFindAllIncludesCreatedUser(): void
    {
        $users = $this->repository->findAll();
        $emails = array_column($users, 'email');

        $this->assertContains($this->email, $emails);
    }

    public function testUpdateUserCommandUpdatesUserFields(): void
    {
        $command = new UpdateUserCommand($this->repository);
        $updated = $command->execute(
            $this->userId, 'Updated', 'Person', $this->email, '01000000000', 'user', null
        );

        $this->assertTrue($updated);
        $statement = $this->connection->prepare('SELECT fname, lname, phone FROM users WHERE id = ?');
        $statement->bind_param('i', $this->userId);
        $statement->execute();
        $row = $statement->get_result()->fetch_assoc();
        $statement->close();

        $this->assertSame('Updated', $row['fname']);
        $this->assertSame('Person', $row['lname']);
        $this->assertSame('01000000000', $row['phone']);
    }

    public function testRepositoryLockExistingFindsExistingAndMissingUsers(): void
    {
        $this->assertTrue($this->repository->lockExisting($this->userId));
        $this->assertFalse($this->repository->lockExisting(2147483000));
    }

    public function testDeleteUserCommandDeletesStandardUser(): void
    {
        $command = new DeleteUserCommand($this->repository);

        $this->assertTrue($command->execute($this->userId));
        $this->assertFalse($command->execute($this->userId));
    }
}
