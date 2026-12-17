<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/models/admin-tools.php';
require_once dirname(__DIR__) . '/models/marketplace.php';
require_once dirname(__DIR__) . '/models/wishlist.php';

/** Database integration tests. Every test rolls back its fixture data. */
final class MarketplaceAdminWishlistIntegrationTest extends TestCase
{
    private mysqli $connection;
    private int $userId;
    private int $categoryId;
    private int $productId;

    protected function setUp(): void
    {
        global $conn;
        $this->connection = $conn;
        $this->connection->begin_transaction();

        $email = 'phpunit_feature_' . bin2hex(random_bytes(6)) . '@example.test';
        $stmt = $this->connection->prepare(
            "INSERT INTO users (fname, lname, email, password, role) VALUES (?, ?, ?, ?, 'user')"
        );
        $first = 'PHPUnit';
        $last = 'Feature';
        $password = password_hash('test-password', PASSWORD_DEFAULT);
        $stmt->bind_param('ssss', $first, $last, $email, $password);
        $stmt->execute();
        $this->userId = (int) $this->connection->insert_id;
        $stmt->close();

        $categoryName = 'PHPUnit Category ' . bin2hex(random_bytes(4));
        $stmt = $this->connection->prepare('INSERT INTO categories (name) VALUES (?)');
        $stmt->bind_param('s', $categoryName);
        $stmt->execute();
        $this->categoryId = (int) $this->connection->insert_id;
        $stmt->close();

        $title = 'PHPUnit Available Listing';
        $description = 'Integration test fixture';
        $price = 125.50;
        $condition = 'good';
        $image = 'uploads/products/test.jpg';
        $stmt = $this->connection->prepare(
            "INSERT INTO products (seller_id, category_id, title, description, price, item_condition, image, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'available')"
        );
        $stmt->bind_param('iissdss', $this->userId, $this->categoryId, $title, $description, $price, $condition, $image);
        $stmt->execute();
        $this->productId = (int) $this->connection->insert_id;
        $stmt->close();
    }

    protected function tearDown(): void
    {
        if ($this->connection instanceof mysqli) {
            $this->connection->rollback();
        }
    }

    public function testMarketplaceReturnsAvailableListingAndCategory(): void
    {
        $listings = getAvailableListings($this->connection)->fetch_all(MYSQLI_ASSOC);
        $categories = getMarketplaceCategories($this->connection)->fetch_all(MYSQLI_ASSOC);

        $matchingListings = array_values(array_filter(
            $listings,
            fn(array $row): bool => (int) $row['id'] === $this->productId
        ));
        $matchingCategories = array_values(array_filter(
            $categories,
            fn(array $row): bool => (int) $row['id'] === $this->categoryId
        ));

        $this->assertCount(1, $matchingListings);
        $this->assertSame('PHPUnit Available Listing', $matchingListings[0]['title']);
        $this->assertCount(1, $matchingCategories);
    }

    public function testMarketplaceStudentCountIncludesFixtureUser(): void
    {
        $result = countStudents($this->connection)->fetch_assoc();
        $this->assertGreaterThan(0, (int) $result['total']);
    }

    public function testWishlistCanSaveReadAndRemoveAvailableProduct(): void
    {
        $save = prepareWishlistSave($this->connection);
        $save->bind_param('ii', $this->userId, $this->productId);
        $this->assertTrue($save->execute());
        $save->close();

        $saved = wishlistIds($this->userId);
        $this->assertArrayHasKey($this->productId, $saved);

        $remove = prepareWishlistRemoval($this->connection);
        $remove->bind_param('ii', $this->userId, $this->productId);
        $this->assertTrue($remove->execute());
        $remove->close();

        $this->assertArrayNotHasKey($this->productId, wishlistIds($this->userId));
    }

    public function testAdminCategoryCanBeAddedRenamedAndDeleted(): void
    {
        $original = 'PHPUnit Admin ' . bin2hex(random_bytes(4));
        $renamed = $original . ' Renamed';

        $insert = addCategory($this->connection, $original);
        $this->assertSame(1, $insert->affected_rows);
        $insert->close();
        $categoryId = (int) $this->connection->insert_id;

        $update = renameCategory($this->connection, $renamed, $categoryId);
        $this->assertSame(1, $update->affected_rows);
        $update->close();

        $delete = deleteCategory($this->connection, $categoryId);
        $this->assertSame(1, $delete->affected_rows);
        $delete->close();
    }

    public function testAdminActivityCanBeRecorded(): void
    {
        $statement = insertAdminActivity($this->connection, $this->userId, 'phpunit_audit', $this->productId);
        $this->assertSame(1, $statement->affected_rows);
        $statement->close();
    }
}
