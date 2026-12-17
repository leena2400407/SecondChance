<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/SecondChance/includes/db.php';
require_once dirname(__DIR__, 2) . '/SecondChance/models/chat.php';

/** Database integration tests for conversation access, messaging and deal agreement. */
final class ChatAgreementIntegrationTest extends TestCase
{
    private mysqli $connection;
    private int $buyerId;
    private int $sellerId;
    private int $outsiderId;
    private int $categoryId;
    private int $productId;

    protected function setUp(): void
    {
        global $conn;
        $this->connection = $conn;
        $this->connection->begin_transaction();

        $this->buyerId = $this->createUser('buyer');
        $this->sellerId = $this->createUser('seller');
        $this->outsiderId = $this->createUser('outsider');

        $categoryName = 'PHPUnit Chat ' . bin2hex(random_bytes(5));
        $stmt = $this->connection->prepare('INSERT INTO categories (name) VALUES (?)');
        $stmt->bind_param('s', $categoryName);
        $stmt->execute();
        $this->categoryId = (int) $this->connection->insert_id;
        $stmt->close();

        $title = 'Chat agreement fixture';
        $description = 'Chat integration fixture';
        $price = 450.00;
        $condition = 'good';
        $image = 'uploads/products/phpunit-chat.jpg';
        $cash = 1;
        $stmt = $this->connection->prepare(
            "INSERT INTO products (seller_id, category_id, title, description, price, item_condition, image, accepts_cash, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'available')"
        );
        $stmt->bind_param(
            'iissdssi',
            $this->sellerId,
            $this->categoryId,
            $title,
            $description,
            $price,
            $condition,
            $image,
            $cash
        );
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

    private function createUser(string $prefix): int
    {
        $email = 'phpunit_chat_' . $prefix . '_' . bin2hex(random_bytes(6)) . '@example.test';
        $first = 'Chat';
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

    private function startConversation(): int
    {
        $result = findOrCreateConversationForProduct($this->connection, $this->productId, $this->buyerId);
        return (int) $result['conversation_id'];
    }

    public function testBuyerCanStartConversationAndRepeatedStartReusesIt(): void
    {
        $first = findOrCreateConversationForProduct($this->connection, $this->productId, $this->buyerId);
        $second = findOrCreateConversationForProduct($this->connection, $this->productId, $this->buyerId);

        $this->assertTrue($first['created']);
        $this->assertFalse($second['created']);
        $this->assertSame($first['conversation_id'], $second['conversation_id']);

        $rows = chatRows(
            $this->connection,
            'SELECT buyer_id, seller_id, agreed_price, payment_method FROM conversations WHERE id = ?',
            'i',
            [$first['conversation_id']]
        );
        $this->assertSame($this->buyerId, (int) $rows[0]['buyer_id']);
        $this->assertSame($this->sellerId, (int) $rows[0]['seller_id']);
        $this->assertSame(450.0, (float) $rows[0]['agreed_price']);
        $this->assertSame('Cash on Meetup', $rows[0]['payment_method']);
    }

    public function testSellerCannotStartNewConversationForOwnListing(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('You are the seller of this product.');
        findOrCreateConversationForProduct($this->connection, $this->productId, $this->sellerId);
    }

    public function testUnavailableProductCannotStartNewConversation(): void
    {
        $stmt = $this->connection->prepare("UPDATE products SET status = 'sold' WHERE id = ?");
        $stmt->bind_param('i', $this->productId);
        $stmt->execute();
        $stmt->close();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no longer available');
        findOrCreateConversationForProduct($this->connection, $this->productId, $this->buyerId);
    }

    public function testConversationDetailIsVisibleOnlyToParticipants(): void
    {
        $conversationId = $this->startConversation();

        $buyerView = loadConversationDetail($this->connection, $conversationId, $this->buyerId);
        $sellerView = loadConversationDetail($this->connection, $conversationId, $this->sellerId);
        $outsiderView = loadConversationDetail($this->connection, $conversationId, $this->outsiderId);

        $this->assertSame('buyer', $buyerView['role']);
        $this->assertSame('seller', $sellerView['role']);
        $this->assertNull($outsiderView);
    }

    public function testMessagesCanBeInsertedAndLoadedWithCursor(): void
    {
        $conversationId = $this->startConversation();
        $this->assertSame(1, insertChatMessage($this->connection, $conversationId, $this->buyerId, 'text', 'First message'));
        $first = loadConversationMessages($this->connection, $conversationId, $this->buyerId);
        $this->assertCount(1, $first);
        $this->assertTrue($first[0]['is_mine']);

        $this->assertSame(1, insertChatMessage($this->connection, $conversationId, $this->sellerId, 'text', 'Reply'));
        $afterFirst = loadConversationMessages($this->connection, $conversationId, $this->buyerId, $first[0]['id']);
        $this->assertCount(1, $afterFirst);
        $this->assertSame('Reply', $afterFirst[0]['body']);
        $this->assertFalse($afterFirst[0]['is_mine']);
    }

    public function testUpdatingAgreementTermsResetsBothConfirmations(): void
    {
        $conversationId = $this->startConversation();
        setDealConfirmation($this->connection, 'buyer_confirmed', $conversationId);
        setDealConfirmation($this->connection, 'seller_confirmed', $conversationId);

        $affected = updateChatTerms(
            $this->connection,
            425.50,
            'Main Gate',
            'Wednesday 1 PM',
            'Cash on Meetup',
            'Bring the item',
            $conversationId
        );
        $this->assertSame(1, $affected);

        $rows = chatRows(
            $this->connection,
            'SELECT agreed_price, meetup_location, buyer_confirmed, seller_confirmed FROM conversations WHERE id = ?',
            'i',
            [$conversationId]
        );
        $this->assertSame('425.50', (string) $rows[0]['agreed_price']);
        $this->assertSame('Main Gate', $rows[0]['meetup_location']);
        $this->assertSame(0, (int) $rows[0]['buyer_confirmed']);
        $this->assertSame(0, (int) $rows[0]['seller_confirmed']);
    }

    public function testBothPartiesCanConfirmAndCompleteDeal(): void
    {
        $conversationId = $this->startConversation();
        $buyerLock = lockDealConfirmation($this->connection, $conversationId, $this->buyerId);
        $outsiderLock = lockDealConfirmation($this->connection, $conversationId, $this->outsiderId);
        $this->assertCount(1, $buyerLock);
        $this->assertSame([], $outsiderLock);

        setDealConfirmation($this->connection, 'buyer_confirmed', $conversationId);
        setDealConfirmation($this->connection, 'seller_confirmed', $conversationId);
        $this->assertSame(1, completeChatDeal($this->connection, $conversationId));

        $rows = chatRows(
            $this->connection,
            'SELECT status, buyer_confirmed, seller_confirmed, completed_at FROM conversations WHERE id = ?',
            'i',
            [$conversationId]
        );
        $this->assertSame('completed', $rows[0]['status']);
        $this->assertSame(1, (int) $rows[0]['buyer_confirmed']);
        $this->assertSame(1, (int) $rows[0]['seller_confirmed']);
        $this->assertNotNull($rows[0]['completed_at']);
    }

    public function testOnlySellerCanLockListingForSaleAndMarkItSold(): void
    {
        $conversationId = $this->startConversation();
        $this->assertSame([], lockListingSale($this->connection, $conversationId, $this->buyerId));
        $sellerRows = lockListingSale($this->connection, $conversationId, $this->sellerId);
        $this->assertCount(1, $sellerRows);

        $this->assertSame(1, markChatListingSold($this->connection, $sellerRows[0], $this->sellerId));
        $product = chatRows($this->connection, 'SELECT status FROM products WHERE id = ?', 'i', [$this->productId]);
        $this->assertSame('sold', $product[0]['status']);
    }
}
