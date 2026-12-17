<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/SecondChance/includes/db.php';
require_once dirname(__DIR__, 2) . '/SecondChance/models/listings.php';

/** Integration tests for listing persistence and seller ownership constraints. */
final class ListingOperationsIntegrationTest extends TestCase
{
    private mysqli $connection;
    private int $sellerId;
    private int $otherUserId;
    private int $categoryId;
    private int $productId;

    protected function setUp(): void
    {
        global $conn;
        $this->connection = $conn;
        $this->connection->begin_transaction();

        $this->sellerId = $this->createUser('seller');
        $this->otherUserId = $this->createUser('other');
        $this->categoryId = $this->createCategory();
        $this->productId = $this->createListing('Integration listing');
    }

    protected function tearDown(): void
    {
        if ($this->connection instanceof mysqli) {
            $this->connection->rollback();
        }
    }

    private function createUser(string $prefix): int
    {
        $email = 'phpunit_' . $prefix . '_' . bin2hex(random_bytes(6)) . '@example.test';
        $first = 'Test';
        $last = ucfirst($prefix);
        $password = password_hash('test-password', PASSWORD_DEFAULT);
        $stmt = $this->connection->prepare(
            "INSERT INTO users (fname, lname, email, password, role) VALUES (?, ?, ?, ?, 'user')"
        );
        $stmt->bind_param('ssss', $first, $last, $email, $password);
        $stmt->execute();
        $id = (int) $this->connection->insert_id;
        $stmt->close();
        return $id;
    }

    private function createCategory(): int
    {
        $name = 'PHPUnit Listing ' . bin2hex(random_bytes(5));
        $stmt = $this->connection->prepare('INSERT INTO categories (name) VALUES (?)');
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $id = (int) $this->connection->insert_id;
        $stmt->close();
        return $id;
    }

    private function createListing(string $title): int
    {
        $description = 'Listing integration fixture';
        $price = 125.50;
        $condition = 'good';
        $image = 'uploads/products/phpunit-fixture.jpg';
        $instapay = null;
        $cash = 1;
        $stmt = prepareListingInsert($this->connection);
        $stmt->bind_param(
            'iissdsssi',
            $this->sellerId,
            $this->categoryId,
            $title,
            $description,
            $price,
            $condition,
            $image,
            $instapay,
            $cash
        );
        $stmt->execute();
        $id = (int) $this->connection->insert_id;
        $stmt->close();
        return $id;
    }

    public function testSellerCanLoadOwnListingForEditing(): void
    {
        $rows = findSellerListingForEdit($this->productId, $this->sellerId);

        $this->assertCount(1, $rows);
        $this->assertSame('Integration listing', $rows[0]['title']);
        $this->assertSame('available', $rows[0]['status']);
    }

    public function testSellerCannotLoadAnotherUsersListingForEditing(): void
    {
        $this->assertSame([], findSellerListingForEdit($this->productId, $this->otherUserId));
    }

    public function testSellerCanUpdateOwnListing(): void
    {
        $title = 'Updated integration listing';
        $description = 'Updated description';
        $price = 199.00;
        $condition = 'like_new';
        $image = null;
        $instapay = 'seller@example.test';
        $cash = 0;

        $stmt = prepareListingUpdate($this->connection);
        $stmt->bind_param(
            'issdsssiii',
            $this->categoryId,
            $title,
            $description,
            $price,
            $condition,
            $image,
            $instapay,
            $cash,
            $this->productId,
            $this->sellerId
        );
        $this->assertTrue($stmt->execute());
        $stmt->close();

        $rows = findSellerListingForEdit($this->productId, $this->sellerId);
        $this->assertSame($title, $rows[0]['title']);
        $this->assertSame('199.00', (string) $rows[0]['price']);
    }

    public function testStatusChangeRequiresMatchingCurrentStatusAndSeller(): void
    {
        $stmt = changeSellerListingStatus('hidden', $this->productId, $this->sellerId, 'available');
        $this->assertSame(1, mysqli_stmt_affected_rows($stmt));
        mysqli_stmt_close($stmt);

        $stmt = changeSellerListingStatus('sold', $this->productId, $this->otherUserId, 'hidden');
        $this->assertSame(0, mysqli_stmt_affected_rows($stmt));
        mysqli_stmt_close($stmt);

        $rows = findSellerListingForEdit($this->productId, $this->sellerId);
        $this->assertSame('hidden', $rows[0]['status']);
    }

    public function testSellerCanDeleteOwnListingButNotAnotherUsersListing(): void
    {
        $stmt = deleteSellerListing($this->productId, $this->otherUserId);
        $this->assertSame(0, mysqli_stmt_affected_rows($stmt));
        mysqli_stmt_close($stmt);

        $stmt = deleteSellerListing($this->productId, $this->sellerId);
        $this->assertSame(1, mysqli_stmt_affected_rows($stmt));
        mysqli_stmt_close($stmt);

        $this->assertSame([], findSellerListingForEdit($this->productId, $this->sellerId));
    }
}
