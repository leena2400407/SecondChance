<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/AdminDashboardRepository.php';

/** Database-backed integration tests; all writes are rolled back. */
final class AdminDashboardRepositoryTest extends TestCase
{
    private mysqli $connection;
    private AdminDashboardRepository $repository;

    protected function setUp(): void
    {
        global $conn;
        $this->connection = $conn;
        $this->connection->begin_transaction();
        $this->repository = new AdminDashboardRepository($this->connection);
    }

    protected function tearDown(): void
    {
        if ($this->connection->errno === 0) {
            $this->connection->rollback();
        }
    }

    public function testFindListingsReturnsArray(): void
    {
        $this->assertIsArray($this->repository->findListings());
    }

    public function testRecordActivityInsertsActivityForActor(): void
    {
        $actorId = 1;
        $action = 'phpunit_test';
        $targetId = 987654;

        $this->repository->recordActivity($actorId, $action, $targetId);

        $statement = $this->connection->prepare(
            'SELECT action, target_id FROM admin_activity WHERE admin_id = ? AND action = ? AND target_id = ?'
        );
        $statement->bind_param('isi', $actorId, $action, $targetId);
        $statement->execute();
        $row = $statement->get_result()->fetch_assoc();
        $statement->close();

        $this->assertNotFalse($row);
        $this->assertSame($action, $row['action']);
        $this->assertSame($targetId, (int) $row['target_id']);
    }
}
