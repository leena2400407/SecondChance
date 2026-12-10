<?php

function chatRows(mysqli $conn, string $sql, string $types = '', array $values = []): array
{
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$values);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $rows = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];
    mysqli_stmt_close($stmt);
    return $rows;
}

function chatExecute(mysqli $conn, string $sql, string $types = '', array $values = []): int
{
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$values);
    }
    mysqli_stmt_execute($stmt);
    $affected = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);
    return $affected;
}

function ensureChatSchema(mysqli $conn): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $convCols = array_column(chatRows($conn, 'SHOW COLUMNS FROM conversations'), 'Field');
    $convAdditions = [
        'agreed_price' => 'ADD COLUMN agreed_price DECIMAL(10,2) NULL DEFAULT NULL AFTER seller_id',
        'meetup_location' => 'ADD COLUMN meetup_location VARCHAR(255) NULL DEFAULT NULL AFTER agreed_price',
        'meetup_time' => 'ADD COLUMN meetup_time VARCHAR(120) NULL DEFAULT NULL AFTER meetup_location',
        'payment_method' => 'ADD COLUMN payment_method VARCHAR(60) NULL DEFAULT NULL AFTER meetup_time',
        'agreement_notes' => 'ADD COLUMN agreement_notes TEXT NULL DEFAULT NULL AFTER payment_method',
        'buyer_confirmed' => 'ADD COLUMN buyer_confirmed TINYINT(1) NOT NULL DEFAULT 0 AFTER agreement_notes',
        'seller_confirmed' => 'ADD COLUMN seller_confirmed TINYINT(1) NOT NULL DEFAULT 0 AFTER buyer_confirmed',
        'status' => "ADD COLUMN status ENUM('open','completed') NOT NULL DEFAULT 'open' AFTER seller_confirmed",
        'completed_at' => 'ADD COLUMN completed_at TIMESTAMP NULL DEFAULT NULL AFTER status'
    ];

    $alterParts = [];
    foreach ($convAdditions as $col => $ddl) {
        if (!in_array($col, $convCols, true)) {
            $alterParts[] = $ddl;
        }
    }
    if ($alterParts) {
        mysqli_query($conn, 'ALTER TABLE conversations ' . implode(', ', $alterParts));
    }

    $msgCols = array_column(chatRows($conn, 'SHOW COLUMNS FROM messages'), 'Field');
    if (!in_array('message_type', $msgCols, true)) {
        mysqli_query(
            $conn,
            "ALTER TABLE messages ADD COLUMN message_type VARCHAR(30) NOT NULL DEFAULT 'text' AFTER sender_id"
        );
    }
}

function formatEgp($amount): string
{
    if ($amount === null || $amount === '') {
        return 'Not set';
    }
    return number_format((float) $amount, 2) . ' EGP';
}

function productImagePath(?string $path): ?string
{
    if (!is_string($path) || $path === '') {
        return null;
    }
    $path = str_replace('\\', '/', $path);
    if (!preg_match('~\Auploads/(?:products/)?[a-zA-Z0-9_-]+\.(?:jpg|jpeg|png|webp)\z~i', $path)) {
        return null;
    }
    return is_file(dirname(__DIR__) . '/' . $path) ? $path : null;
}

function defaultPaymentForProduct(array $product): string
{
    $acceptsCash = (int) ($product['accepts_cash'] ?? 1) === 1;
    $hasInstapay = trim((string) ($product['instapay_account'] ?? '')) !== '';
    if ($acceptsCash) {
        return 'Cash on Meetup';
    }
    if ($hasInstapay) {
        return 'InstaPay';
    }
    return 'Cash on Meetup';
}

function findOrCreateConversationForProduct(mysqli $conn, int $productId, int $userId): array
{
    $products = chatRows(
        $conn,
        'SELECT id, seller_id, title, price, status, admin_hidden, accepts_cash, instapay_account
         FROM products WHERE id = ? LIMIT 1',
        'i',
        [$productId]
    );

    if (!$products) {
        throw new RuntimeException('Product not found.');
    }

    $product = $products[0];
    if ((int) $product['admin_hidden'] === 1) {
        throw new RuntimeException('This product is currently unavailable.');
    }

    $sellerId = (int) $product['seller_id'];
    if ($sellerId === $userId) {
        $existing = chatRows(
            $conn,
            'SELECT id FROM conversations WHERE product_id = ? AND seller_id = ? ORDER BY id DESC LIMIT 1',
            'ii',
            [$productId, $userId]
        );
        if (!$existing) {
            throw new RuntimeException('You are the seller of this product. Waiting for buyers to message you.');
        }
        return ['conversation_id' => (int) $existing[0]['id'], 'created' => false];
    }

    $existing = chatRows(
        $conn,
        'SELECT id FROM conversations WHERE product_id = ? AND buyer_id = ? AND seller_id = ? LIMIT 1',
        'iii',
        [$productId, $userId, $sellerId]
    );

    if ($existing) {
        return ['conversation_id' => (int) $existing[0]['id'], 'created' => false];
    }

    if ($product['status'] !== 'available') {
        throw new RuntimeException('This product is no longer available for new chats.');
    }

    $defaultPrice = (float) $product['price'];
    $defaultPayment = defaultPaymentForProduct($product);

    $stmt = mysqli_prepare(
        $conn,
        'INSERT INTO conversations (product_id, buyer_id, seller_id, agreed_price, payment_method)
         VALUES (?, ?, ?, ?, ?)'
    );
    mysqli_stmt_bind_param($stmt, 'iiids', $productId, $userId, $sellerId, $defaultPrice, $defaultPayment);
    mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    return ['conversation_id' => $newId, 'created' => true];
}

function loadConversationDetail(mysqli $conn, int $conversationId, int $userId): ?array
{
    $rows = chatRows(
        $conn,
        "SELECT
            c.id,
            c.product_id,
            c.buyer_id,
            c.seller_id,
            c.agreed_price,
            c.meetup_location,
            c.meetup_time,
            c.payment_method,
            c.agreement_notes,
            c.buyer_confirmed,
            c.seller_confirmed,
            c.status,
            c.completed_at,
            c.created_at,
            p.title AS product_title,
            p.price AS asking_price,
            p.status AS product_status,
            p.image AS product_image,
            p.accepts_cash,
            p.instapay_account,
            p.item_condition,
            cat.name AS category_name,
            TRIM(CONCAT(buyer.fname, ' ', buyer.lname)) AS buyer_name,
            TRIM(CONCAT(seller.fname, ' ', seller.lname)) AS seller_name
         FROM conversations c
         INNER JOIN products p ON p.id = c.product_id
         LEFT JOIN categories cat ON cat.id = p.category_id
         INNER JOIN users buyer ON buyer.id = c.buyer_id
         INNER JOIN users seller ON seller.id = c.seller_id
         WHERE c.id = ? AND (c.buyer_id = ? OR c.seller_id = ?)
         LIMIT 1",
        'iii',
        [$conversationId, $userId, $userId]
    );

    if (!$rows) {
        return null;
    }

    $c = $rows[0];
    $isSeller = ((int) $c['seller_id'] === $userId);

    return [
        'id' => (int) $c['id'],
        'product_id' => (int) $c['product_id'],
        'buyer_id' => (int) $c['buyer_id'],
        'seller_id' => (int) $c['seller_id'],
        'role' => $isSeller ? 'seller' : 'buyer',
        'partner_name' => $isSeller ? $c['buyer_name'] : $c['seller_name'],
        'partner_role' => $isSeller ? 'Buyer' : 'Seller',
        'buyer_name' => $c['buyer_name'],
        'seller_name' => $c['seller_name'],
        'product_title' => $c['product_title'],
        'asking_price' => (float) $c['asking_price'],
        'product_status' => $c['product_status'],
        'product_image' => productImagePath($c['product_image']),
        'category_name' => $c['category_name'] ?? 'Campus Item',
        'accepts_cash' => (int) $c['accepts_cash'] === 1,
        'instapay_account' => $c['instapay_account'] ?? '',
        'agreed_price' => $c['agreed_price'] !== null ? (float) $c['agreed_price'] : null,
        'meetup_location' => $c['meetup_location'] ?? '',
        'meetup_time' => $c['meetup_time'] ?? '',
        'payment_method' => $c['payment_method'] ?? defaultPaymentForProduct($c),
        'agreement_notes' => $c['agreement_notes'] ?? '',
        'buyer_confirmed' => (int) $c['buyer_confirmed'] === 1,
        'seller_confirmed' => (int) $c['seller_confirmed'] === 1,
        'status' => $c['status'],
        'completed_at' => $c['completed_at'],
        'created_at' => $c['created_at']
    ];
}

function loadConversationMessages(mysqli $conn, int $conversationId, int $userId, int $afterId = 0): array
{
    $sql = "SELECT
                m.id,
                m.conversation_id,
                m.sender_id,
                m.message_type,
                m.body,
                m.created_at,
                TRIM(CONCAT(u.fname, ' ', u.lname)) AS sender_name
            FROM messages m
            INNER JOIN users u ON u.id = m.sender_id
            WHERE m.conversation_id = ?";
    $types = 'i';
    $params = [$conversationId];

    if ($afterId > 0) {
        $sql .= ' AND m.id > ?';
        $types .= 'i';
        $params[] = $afterId;
    }

    $sql .= ' ORDER BY m.id ASC';

    $rows = chatRows($conn, $sql, $types, $params);
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            'id' => (int) $row['id'],
            'conversation_id' => (int) $row['conversation_id'],
            'sender_id' => (int) $row['sender_id'],
            'sender_name' => $row['sender_name'],
            'is_mine' => ((int) $row['sender_id'] === $userId),
            'message_type' => $row['message_type'] ?: 'text',
            'body' => $row['body'],
            'created_at' => $row['created_at']
        ];
    }
    return $out;
}

function loadSidebarData(mysqli $conn, int $userId): array
{
    // 1. Every product the user sells gets its own section
    $sellerProductsRows = chatRows(
        $conn,
        "SELECT p.id, p.title, p.price, p.status, p.image, cat.name AS category_name
         FROM products p
         LEFT JOIN categories cat ON cat.id = p.category_id
         WHERE p.seller_id = ? AND p.admin_hidden = 0
         ORDER BY p.id DESC",
        'i',
        [$userId]
    );

    $sellerThreadsRows = chatRows(
        $conn,
        "SELECT
            c.id,
            c.product_id,
            c.buyer_id,
            c.agreed_price,
            c.meetup_location,
            c.buyer_confirmed,
            c.seller_confirmed,
            c.status,
            c.created_at,
            TRIM(CONCAT(buyer.fname, ' ', buyer.lname)) AS buyer_name,
            (SELECT m.body FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message,
            (SELECT m.message_type FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message_type,
            (SELECT m.created_at FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message_at,
            (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = c.id) AS message_count
         FROM conversations c
         INNER JOIN users buyer ON buyer.id = c.buyer_id
         WHERE c.seller_id = ?
         ORDER BY COALESCE(last_message_at, c.created_at) DESC, c.id DESC",
        'i',
        [$userId]
    );

    $threadsByProduct = [];
    foreach ($sellerThreadsRows as $row) {
        $pid = (int) $row['product_id'];
        $threadsByProduct[$pid][] = [
            'id' => (int) $row['id'],
            'product_id' => $pid,
            'partner_name' => $row['buyer_name'],
            'partner_role' => 'Buyer',
            'role' => 'seller',
            'agreed_price' => $row['agreed_price'] !== null ? (float) $row['agreed_price'] : null,
            'meetup_location' => $row['meetup_location'] ?? '',
            'buyer_confirmed' => (int) $row['buyer_confirmed'] === 1,
            'seller_confirmed' => (int) $row['seller_confirmed'] === 1,
            'status' => $row['status'],
            'last_message' => $row['last_message'] ?? 'No messages yet — start discussing terms',
            'last_message_type' => $row['last_message_type'] ?? 'text',
            'last_activity' => $row['last_message_at'] ?? $row['created_at'],
            'message_count' => (int) $row['message_count']
        ];
    }

    $sellingProducts = [];
    foreach ($sellerProductsRows as $p) {
        $pid = (int) $p['id'];
        $threads = $threadsByProduct[$pid] ?? [];
        $sellingProducts[] = [
            'product_id' => $pid,
            'title' => $p['title'],
            'price' => (float) $p['price'],
            'status' => $p['status'],
            'image' => productImagePath($p['image']),
            'category_name' => $p['category_name'] ?? 'Campus Item',
            'thread_count' => count($threads),
            'threads' => $threads
        ];
    }

    // 2. Conversations where the user is the Buyer
    $buyingRows = chatRows(
        $conn,
        "SELECT
            c.id,
            c.product_id,
            c.seller_id,
            c.agreed_price,
            c.meetup_location,
            c.buyer_confirmed,
            c.seller_confirmed,
            c.status,
            c.created_at,
            p.title AS product_title,
            p.price AS asking_price,
            p.status AS product_status,
            p.admin_hidden AS product_admin_hidden,
            p.image AS product_image,
            cat.name AS category_name,
            TRIM(CONCAT(seller.fname, ' ', seller.lname)) AS seller_name,
            (SELECT m.body FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message,
            (SELECT m.message_type FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message_type,
            (SELECT m.created_at FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message_at,
            (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = c.id) AS message_count
         FROM conversations c
         INNER JOIN products p ON p.id = c.product_id
         LEFT JOIN categories cat ON cat.id = p.category_id
         INNER JOIN users seller ON seller.id = c.seller_id
         WHERE c.buyer_id = ?
         ORDER BY COALESCE(last_message_at, c.created_at) DESC, c.id DESC",
        'i',
        [$userId]
    );

    $buyingThreads = [];
    foreach ($buyingRows as $row) {
        $effectiveStatus = ((int) $row['product_admin_hidden'] === 1) ? 'hidden' : $row['product_status'];
        $buyingThreads[] = [
            'id' => (int) $row['id'],
            'product_id' => (int) $row['product_id'],
            'product_title' => $row['product_title'],
            'category_name' => $row['category_name'] ?? 'Campus Item',
            'asking_price' => (float) $row['asking_price'],
            'product_status' => $effectiveStatus,
            'product_image' => productImagePath($row['product_image']),
            'partner_name' => $row['seller_name'],
            'partner_role' => 'Seller',
            'role' => 'buyer',
            'agreed_price' => $row['agreed_price'] !== null ? (float) $row['agreed_price'] : null,
            'meetup_location' => $row['meetup_location'] ?? '',
            'buyer_confirmed' => (int) $row['buyer_confirmed'] === 1,
            'seller_confirmed' => (int) $row['seller_confirmed'] === 1,
            'status' => $row['status'],
            'last_message' => $row['last_message'] ?? 'Start negotiating price & meetup spot',
            'last_message_type' => $row['last_message_type'] ?? 'text',
            'last_activity' => $row['last_message_at'] ?? $row['created_at'],
            'message_count' => (int) $row['message_count']
        ];
    }

    return [
        'selling_products' => $sellingProducts,
        'buying_threads' => $buyingThreads
    ];
}

function lockChatParticipants($conn, $convId, $currentUserId)
{
    return chatRows(
        $conn,
        'SELECT id, buyer_id, seller_id, status FROM conversations WHERE id = ? AND (buyer_id = ? OR seller_id = ?) FOR UPDATE',
        'iii',
        [(int) $convId, $currentUserId, $currentUserId]
    );
}

function updateChatPrice($conn, $offerPrice, $convId)
{
    return chatExecute(
        $conn,
        'UPDATE conversations SET agreed_price = ?, buyer_confirmed = 0, seller_confirmed = 0 WHERE id = ?',
        'di',
        [$offerPrice, (int) $convId]
    );
}

function updateChatMeetup($conn, $location, $time, $convId)
{
    return chatExecute(
        $conn,
        'UPDATE conversations SET meetup_location = ?, meetup_time = ?, buyer_confirmed = 0, seller_confirmed = 0 WHERE id = ?',
        'ssi',
        [$location, $time !== '' ? $time : null, (int) $convId]
    );
}

function insertChatMessage($conn, $convId, $currentUserId, $messageType, $body)
{
    return chatExecute(
        $conn,
        'INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, ?, ?)',
        'iiss',
        [(int) $convId, $currentUserId, $messageType, $body]
    );
}

function lockChatTerms($conn, $convId, $currentUserId)
{
    return chatRows(
        $conn,
        'SELECT id, status FROM conversations WHERE id = ? AND (buyer_id = ? OR seller_id = ?) FOR UPDATE',
        'iii',
        [(int) $convId, $currentUserId, $currentUserId]
    );
}

function updateChatTerms($conn, $price, $location, $time, $payment, $notes, $convId)
{
    return chatExecute(
        $conn,
        'UPDATE conversations
        SET agreed_price = ?,
        meetup_location = ?,
        meetup_time = ?,
        payment_method = ?,
        agreement_notes = ?,
        buyer_confirmed = 0,
        seller_confirmed = 0
        WHERE id = ?',
        'sssssi',
        [
        number_format($price, 2, '.', ''),
        $location,
        $time !== '' ? $time : null,
        $payment,
        $notes !== '' ? $notes : null,
        (int) $convId
        ]
    );
}

function insertChatTermsMessage($conn, $convId, $currentUserId, $summaryLines)
{
    return chatExecute(
        $conn,
        "INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, 'terms', ?)",
        'iis',
        [(int) $convId, $currentUserId, implode("\n", $summaryLines)]
    );
}

function lockDealConfirmation($conn, $convId, $currentUserId)
{
    return chatRows(
        $conn,
        "SELECT
        c.id, c.product_id, c.buyer_id, c.seller_id,
        c.agreed_price, c.meetup_location, c.meetup_time, c.payment_method, c.agreement_notes,
        c.buyer_confirmed, c.seller_confirmed, c.status,
        p.title AS product_title, p.status AS product_status, p.accepts_cash, p.instapay_account,
        TRIM(CONCAT(buyer.fname, ' ', buyer.lname)) AS buyer_name,
        TRIM(CONCAT(seller.fname, ' ', seller.lname)) AS seller_name
        FROM conversations c
        INNER JOIN products p ON p.id = c.product_id
        INNER JOIN users buyer ON buyer.id = c.buyer_id
        INNER JOIN users seller ON seller.id = c.seller_id
        WHERE c.id = ? AND (c.buyer_id = ? OR c.seller_id = ?)
        FOR UPDATE",
        'iii',
        [(int) $convId, $currentUserId, $currentUserId]
    );
}

function clearDealConfirmation($conn, $col, $convId)
{
    return chatExecute($conn, "UPDATE conversations SET {$col} = 0 WHERE id = ?", 'i', [(int) $convId]);
}

function insertChatSystemMessage($conn, $convId, $currentUserId, $currentUserName, $isSeller)
{
    return chatExecute(
        $conn,
        "INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, 'system', ?)",
        'iis',
        [(int) $convId, $currentUserId, $currentUserName . ' (' . ($isSeller ? 'Seller' : 'Buyer') . ') withdrew their confirmation.']
    );
}

function setDealConfirmation($conn, $col, $convId)
{
    return chatExecute($conn, "UPDATE conversations SET {$col} = 1 WHERE id = ?", 'i', [(int) $convId]);
}

function completeChatDeal($conn, $convId)
{
    return chatExecute(
        $conn,
        "UPDATE conversations SET status = 'completed', completed_at = CURRENT_TIMESTAMP WHERE id = ?",
        'i',
        [(int) $convId]
    );
}

function insertDealConfirmationMessage($conn, $convId, $currentUserId, $dealBody)
{
    return chatExecute(
        $conn,
        "INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, 'deal_confirmed', ?)",
        'iis',
        [(int) $convId, $currentUserId, $dealBody]
    );
}

function insertDealPendingMessage($conn, $convId, $currentUserId, $currentUserName, $roleLabel, $waitingFor)
{
    return chatExecute(
        $conn,
        "INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, 'system', ?)",
        'iis',
        [(int) $convId, $currentUserId, "{$currentUserName} ({$roleLabel}) confirmed the agreed terms. Waiting for {$waitingFor} confirmation."]
    );
}

function lockListingSale($conn, $convId, $currentUserId)
{
    return chatRows(
        $conn,
        "SELECT c.id, c.product_id, c.seller_id, c.status, p.title AS product_title, p.status AS product_status
        FROM conversations c
        INNER JOIN products p ON p.id = c.product_id
        WHERE c.id = ? AND c.seller_id = ?
        FOR UPDATE",
        'ii',
        [(int) $convId, $currentUserId]
    );
}

function markChatListingSold($conn, $row, $currentUserId)
{
    return chatExecute(
        $conn,
        "UPDATE products SET status = 'sold' WHERE id = ? AND seller_id = ?",
        'ii',
        [(int) $row['product_id'], $currentUserId]
    );
}

function insertListingSoldMessage($conn, $convId, $currentUserId, $currentUserName, $row)
{
    return chatExecute(
        $conn,
        "INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, 'system', ?)",
        'iis',
        [(int) $convId, $currentUserId, $currentUserName . ' (Seller) confirmed "' . $row['product_title'] . '" as SOLD.']
    );
}
