<?php
require_once __DIR__ . '/includes/auth.php';

$isApiRequest = isset($_GET['api']) || isset($_POST['api']);
if ($isApiRequest && !isLoggedIn()) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode([
        'ok' => false,
        'expired' => true,
        'error' => 'Your session has expired. Please log in again.'
    ]);
    exit;
}

requireLogin();
require_once __DIR__ . '/includes/db.php';

$currentUserId = (int) $_SESSION['user_id'];
$currentUserName = trim((string) ($_SESSION['full_name'] ?? $_SESSION['fname'] ?? 'Student'));
if ($currentUserName === '') {
    $currentUserName = 'Student';
}

function chatJson(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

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
    return is_file(__DIR__ . '/' . $path) ? $path : null;
}

function defaultPaymentForProduct(array $product): string
{
    $acceptsCash = (int) ($product['accepts_cash'] ?? 1) === 1;
    $hasInstapay = trim((string) ($product['instapay_account'] ?? '')) !== '';
    if ($acceptsCash && $hasInstapay) {
        return 'Cash or InstaPay';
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

function buildDealConfirmedMessage(array $conv): string
{
    $lines = [
        'DEAL CONFIRMED - CHAT ENDED',
        'Product: ' . $conv['product_title'],
        'Buyer: ' . $conv['buyer_name'],
        'Seller: ' . $conv['seller_name'],
        'Agreed Price: ' . formatEgp($conv['agreed_price']),
        'Meetup Location: ' . ($conv['meetup_location'] !== '' ? $conv['meetup_location'] : 'Not specified'),
        'Meetup Time: ' . ($conv['meetup_time'] !== '' ? $conv['meetup_time'] : 'Flexible / As discussed'),
        'Payment Method: ' . ($conv['payment_method'] !== '' ? $conv['payment_method'] : 'Cash on Meetup')
    ];

    if ($conv['agreement_notes'] !== '') {
        $lines[] = 'Agreed Notes: ' . $conv['agreement_notes'];
    }
    $lines[] = 'Confirmed At: ' . date('Y-m-d H:i');
    $lines[] = 'Seller can now confirm this product as Sold.';

    return implode("\n", $lines);
}

function pickDefaultConversationId(array $sidebar): int
{
    $bestId = 0;
    $bestTs = '';

    foreach ($sidebar['selling_products'] as $prod) {
        foreach ($prod['threads'] as $t) {
            if ($bestId === 0 || strcmp((string) $t['last_activity'], $bestTs) > 0) {
                $bestId = (int) $t['id'];
                $bestTs = (string) $t['last_activity'];
            }
        }
    }

    foreach ($sidebar['buying_threads'] as $t) {
        if ($bestId === 0 || strcmp((string) $t['last_activity'], $bestTs) > 0) {
            $bestId = (int) $t['id'];
            $bestTs = (string) $t['last_activity'];
        }
    }

    return $bestId;
}

function resolveCategoryId(mysqli $conn, string $hint): int
{
    $h = strtolower($hint);
    $preferredName = 'University Accessories';
    if (preg_match('/arduino|raspberry|calc|casio|ti-84|electronic|sensor|computer|cs|engineering/', $h)) {
        $preferredName = 'Electronics and Calculators';
    } elseif (preg_match('/lab|coat|dissection|chem|model|microscope|med|pharm/', $h)) {
        $preferredName = 'Lab Equipment';
    } elseif (preg_match('/art|arch|draft|t-square|sketch|drawing/', $h)) {
        $preferredName = 'Art and Architecture Supplies';
    } elseif (preg_match('/book|calculus|textbook|notes|atlas|manual|edition/', $h)) {
        $preferredName = 'Books and Notes';
    }

    $rows = chatRows($conn, 'SELECT id FROM categories WHERE name = ? LIMIT 1', 's', [$preferredName]);
    if ($rows) {
        return (int) $rows[0]['id'];
    }
    $fallback = chatRows($conn, 'SELECT id FROM categories ORDER BY id ASC LIMIT 1');
    return $fallback ? (int) $fallback[0]['id'] : 1;
}

function ensureSellerForShowcase(mysqli $conn, string $sellerName, int $excludeUserId): int
{
    $clean = trim(preg_replace('/\s+/', ' ', $sellerName));
    if ($clean === '') {
        $clean = 'Campus Seller';
    }

    $slug = trim(preg_replace('/[^a-z0-9]+/', '.', strtolower($clean)), '.');
    if ($slug === '') {
        $slug = 'campus.seller';
    }
    $email = 'seller.' . substr($slug, 0, 60) . '@secondchance.local';

    $existing = chatRows($conn, 'SELECT id FROM users WHERE email = ? LIMIT 1', 's', [$email]);
    if ($existing && (int) $existing[0]['id'] !== $excludeUserId) {
        return (int) $existing[0]['id'];
    }

    if ($existing && (int) $existing[0]['id'] === $excludeUserId) {
        $email = 'seller.' . substr($slug, 0, 50) . '.' . time() . '@secondchance.local';
    }

    $parts = explode(' ', $clean, 2);
    $fname = mb_substr($parts[0], 0, 50);
    $lname = isset($parts[1]) && trim($parts[1]) !== '' ? mb_substr(trim($parts[1]), 0, 50) : 'Seller';
    $passHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO users (fname, lname, email, password, role) VALUES (?, ?, ?, ?, 'user')"
    );
    mysqli_stmt_bind_param($stmt, 'ssss', $fname, $lname, $email, $passHash);
    mysqli_stmt_execute($stmt);
    $id = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);
    return $id;
}

ensureChatSchema($conn);

// Handle GET API endpoints
if (isset($_GET['api'])) {
    $api = (string) $_GET['api'];

    try {
        if ($api === 'bootstrap') {
            $convId = max(0, (int) ($_GET['conversation_id'] ?? 0));
            $productId = max(0, (int) ($_GET['product_id'] ?? 0));
            $notice = '';

            if ($productId > 0 && $convId === 0) {
                try {
                    $started = findOrCreateConversationForProduct($conn, $productId, $currentUserId);
                    $convId = $started['conversation_id'];
                } catch (RuntimeException $e) {
                    $notice = $e->getMessage();
                }
            }

            $sidebar = loadSidebarData($conn, $currentUserId);
            if ($convId === 0) {
                $convId = pickDefaultConversationId($sidebar);
            }

            $active = $convId > 0 ? loadConversationDetail($conn, $convId, $currentUserId) : null;
            $messages = $active ? loadConversationMessages($conn, $active['id'], $currentUserId) : [];

            chatJson([
                'ok' => true,
                'user' => [
                    'id' => $currentUserId,
                    'name' => $currentUserName
                ],
                'sidebar' => $sidebar,
                'active' => $active,
                'messages' => $messages,
                'notice' => $notice
            ]);
        }

        if ($api === 'conversation') {
            $convId = max(0, (int) ($_GET['conversation_id'] ?? 0));
            $active = $convId > 0 ? loadConversationDetail($conn, $convId, $currentUserId) : null;
            if (!$active) {
                chatJson(['ok' => false, 'error' => 'Conversation not found.'], 404);
            }
            $messages = loadConversationMessages($conn, $convId, $currentUserId);
            chatJson([
                'ok' => true,
                'active' => $active,
                'messages' => $messages
            ]);
        }

        if ($api === 'poll') {
            $convId = max(0, (int) ($_GET['conversation_id'] ?? 0));
            $afterId = max(0, (int) ($_GET['after_id'] ?? 0));
            $sidebar = loadSidebarData($conn, $currentUserId);
            $active = null;
            $messages = [];

            if ($convId > 0) {
                $active = loadConversationDetail($conn, $convId, $currentUserId);
                if ($active) {
                    $messages = loadConversationMessages($conn, $convId, $currentUserId, $afterId);
                }
            }

            chatJson([
                'ok' => true,
                'sidebar' => $sidebar,
                'active' => $active,
                'messages' => $messages
            ]);
        }

        chatJson(['ok' => false, 'error' => 'Unknown API endpoint.'], 400);
    } catch (Throwable $e) {
        error_log('Chat GET API error: ' . $e->getMessage());
        chatJson(['ok' => false, 'error' => 'Something went wrong loading your messages.'], 500);
    }
}

// Handle POST API endpoints
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    if (!validToken()) {
        chatJson(['ok' => false, 'error' => 'Security token expired. Refresh the page and try again.'], 403);
    }

    $api = (string) $_POST['api'];
    $inTransaction = false;

    try {
        if ($api === 'start_conversation') {
            $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$productId) {
                chatJson(['ok' => false, 'error' => 'Choose a valid product.'], 400);
            }

            $started = findOrCreateConversationForProduct($conn, (int) $productId, $currentUserId);
            $convId = $started['conversation_id'];

            $active = loadConversationDetail($conn, $convId, $currentUserId);
            $messages = loadConversationMessages($conn, $convId, $currentUserId);
            $sidebar = loadSidebarData($conn, $currentUserId);

            chatJson([
                'ok' => true,
                'created' => $started['created'],
                'active' => $active,
                'messages' => $messages,
                'sidebar' => $sidebar
            ]);
        }

        if ($api === 'start_from_context') {
            $rawId = filter_var($_POST['product_id'] ?? 0, FILTER_VALIDATE_INT);
            $productId = ($rawId && $rawId > 0) ? (int) $rawId : 0;
            $title = mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 150);
            $rawPrice = trim((string) ($_POST['price'] ?? '0'));
            $price = is_numeric($rawPrice) ? (float) $rawPrice : 0.0;
            $sellerName = mb_substr(trim((string) ($_POST['seller_name'] ?? '')), 0, 100);
            $categoryName = mb_substr(trim((string) ($_POST['category_name'] ?? '')), 0, 100);
            $conditionRaw = strtolower(trim((string) ($_POST['condition'] ?? 'good')));
            $description = mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 3000);
            $location = mb_substr(trim((string) ($_POST['location'] ?? '')), 0, 255);
            $instapay = (($_POST['instapay'] ?? '') === '1');

            mysqli_begin_transaction($conn);
            $inTransaction = true;

            $resolvedProductId = 0;

            if ($productId > 0) {
                $byId = chatRows($conn, 'SELECT id, title FROM products WHERE id = ? LIMIT 1', 'i', [$productId]);
                if ($byId && ($title === '' || strcasecmp($byId[0]['title'], $title) === 0)) {
                    $resolvedProductId = (int) $byId[0]['id'];
                }
            }

            if ($resolvedProductId === 0 && $title !== '') {
                $byTitle = chatRows($conn, 'SELECT id FROM products WHERE LOWER(title) = LOWER(?) LIMIT 1', 's', [$title]);
                if ($byTitle) {
                    $resolvedProductId = (int) $byTitle[0]['id'];
                }
            }

            if ($resolvedProductId === 0) {
                if ($title === '' || $price <= 0) {
                    throw new RuntimeException('Could not identify the product to start a chat.');
                }

                $sellerId = ensureSellerForShowcase($conn, $sellerName, $currentUserId);
                $categoryId = resolveCategoryId($conn, $categoryName . ' ' . $title);
                $itemCondition = 'good';
                if (strpos($conditionRaw, 'like') !== false) {
                    $itemCondition = 'like_new';
                } elseif (strpos($conditionRaw, 'fair') !== false) {
                    $itemCondition = 'fair';
                }
                if ($description === '') {
                    $description = $title . ' listed on Second Chance campus marketplace.';
                }
                $instapayAcct = $instapay ? 'Campus InstaPay' : null;
                $acceptsCash = 1;
                $emptyImg = '';

                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO products (seller_id, category_id, title, description, price, item_condition, image, instapay_account, accepts_cash, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'available')"
                );
                mysqli_stmt_bind_param(
                    $stmt,
                    'iissdsssi',
                    $sellerId,
                    $categoryId,
                    $title,
                    $description,
                    $price,
                    $itemCondition,
                    $emptyImg,
                    $instapayAcct,
                    $acceptsCash
                );
                mysqli_stmt_execute($stmt);
                $resolvedProductId = (int) mysqli_insert_id($conn);
                mysqli_stmt_close($stmt);
            }

            $started = findOrCreateConversationForProduct($conn, $resolvedProductId, $currentUserId);
            $convId = $started['conversation_id'];

            if ($started['created']) {
                $convMeta = chatRows(
                    $conn,
                    'SELECT c.seller_id, p.title, p.price FROM conversations c INNER JOIN products p ON p.id = c.product_id WHERE c.id = ? LIMIT 1',
                    'i',
                    [$convId]
                );
                if ($convMeta) {
                    if ($location !== '') {
                        chatExecute($conn, 'UPDATE conversations SET meetup_location = ? WHERE id = ? AND meetup_location IS NULL', 'si', [$location, $convId]);
                    }
                    $msgCount = chatRows($conn, 'SELECT COUNT(*) AS cnt FROM messages WHERE conversation_id = ?', 'i', [$convId]);
                    if ((int) ($msgCount[0]['cnt'] ?? 0) === 0) {
                        $welcome = 'Hi! Are you interested in "' . $convMeta[0]['title'] . '" (' . number_format((float) $convMeta[0]['price'], 2) . ' EGP)? Feel free to discuss the price, campus meetup location, or any details here.';
                        chatExecute(
                            $conn,
                            "INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, 'text', ?)",
                            'iis',
                            [$convId, (int) $convMeta[0]['seller_id'], $welcome]
                        );
                    }
                }
            }

            mysqli_commit($conn);
            $inTransaction = false;

            $active = loadConversationDetail($conn, $convId, $currentUserId);
            $messages = loadConversationMessages($conn, $convId, $currentUserId);
            $sidebar = loadSidebarData($conn, $currentUserId);

            chatJson([
                'ok' => true,
                'created' => $started['created'],
                'active' => $active,
                'messages' => $messages,
                'sidebar' => $sidebar
            ]);
        }

        if ($api === 'send_message') {
            $convId = filter_var($_POST['conversation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $messageType = (string) ($_POST['message_type'] ?? 'text');
            if (!$convId || !in_array($messageType, ['text', 'offer', 'meetup'], true)) {
                chatJson(['ok' => false, 'error' => 'Invalid message request.'], 400);
            }

            mysqli_begin_transaction($conn);
            $inTransaction = true;

            $convRows = chatRows(
                $conn,
                'SELECT id, buyer_id, seller_id, status FROM conversations WHERE id = ? AND (buyer_id = ? OR seller_id = ?) FOR UPDATE',
                'iii',
                [(int) $convId, $currentUserId, $currentUserId]
            );
            if (!$convRows) {
                throw new RuntimeException('Conversation not found.');
            }
            if ($convRows[0]['status'] === 'completed') {
                throw new RuntimeException('This chat has already ended because both parties confirmed the deal.');
            }

            $body = '';
            $termsChanged = false;

            if ($messageType === 'text') {
                $body = trim((string) ($_POST['body'] ?? ''));
                if ($body === '' || mb_strlen($body) > 2000) {
                    throw new RuntimeException('Message must be between 1 and 2000 characters.');
                }
            } elseif ($messageType === 'offer') {
                $rawPrice = trim((string) ($_POST['offer_price'] ?? ''));
                $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300);
                if (!preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', $rawPrice) || (float) $rawPrice < 0.01 || (float) $rawPrice > 99999999.99) {
                    throw new RuntimeException('Enter a valid offer price in EGP.');
                }
                $offerPrice = (float) $rawPrice;
                chatExecute(
                    $conn,
                    'UPDATE conversations SET agreed_price = ?, buyer_confirmed = 0, seller_confirmed = 0 WHERE id = ?',
                    'di',
                    [$offerPrice, (int) $convId]
                );
                $termsChanged = true;
                $body = 'Price Offer: ' . number_format($offerPrice, 2) . ' EGP';
                if ($note !== '') {
                    $body .= "\n" . $note;
                }
            } elseif ($messageType === 'meetup') {
                $location = trim((string) ($_POST['meetup_location'] ?? ''));
                $time = mb_substr(trim((string) ($_POST['meetup_time'] ?? '')), 0, 120);
                if (mb_strlen($location) < 2 || mb_strlen($location) > 255) {
                    throw new RuntimeException('Enter a campus meetup location (2 to 255 characters).');
                }
                chatExecute(
                    $conn,
                    'UPDATE conversations SET meetup_location = ?, meetup_time = ?, buyer_confirmed = 0, seller_confirmed = 0 WHERE id = ?',
                    'ssi',
                    [$location, $time !== '' ? $time : null, (int) $convId]
                );
                $termsChanged = true;
                $body = 'Meetup Proposal: ' . $location;
                if ($time !== '') {
                    $body .= "\nTime: " . $time;
                }
            }

            chatExecute(
                $conn,
                'INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, ?, ?)',
                'iiss',
                [(int) $convId, $currentUserId, $messageType, $body]
            );

            mysqli_commit($conn);
            $inTransaction = false;

            $active = loadConversationDetail($conn, (int) $convId, $currentUserId);
            $messages = loadConversationMessages($conn, (int) $convId, $currentUserId);
            $sidebar = loadSidebarData($conn, $currentUserId);

            chatJson([
                'ok' => true,
                'terms_changed' => $termsChanged,
                'active' => $active,
                'messages' => $messages,
                'sidebar' => $sidebar
            ]);
        }

        if ($api === 'update_terms') {
            $convId = filter_var($_POST['conversation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $rawPrice = trim((string) ($_POST['agreed_price'] ?? ''));
            $location = trim((string) ($_POST['meetup_location'] ?? ''));
            $time = mb_substr(trim((string) ($_POST['meetup_time'] ?? '')), 0, 120);
            $payment = mb_substr(trim((string) ($_POST['payment_method'] ?? '')), 0, 60);
            $notes = mb_substr(trim((string) ($_POST['agreement_notes'] ?? '')), 0, 1000);

            if (!$convId) {
                throw new RuntimeException('Invalid conversation.');
            }
            if (!preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', $rawPrice) || (float) $rawPrice < 0.01 || (float) $rawPrice > 99999999.99) {
                throw new RuntimeException('Enter a valid agreed price in EGP.');
            }
            if (mb_strlen($location) < 2 || mb_strlen($location) > 255) {
                throw new RuntimeException('Enter a meetup location (2 to 255 characters).');
            }
            if ($payment === '') {
                $payment = 'Cash on Meetup';
            }

            $price = (float) $rawPrice;

            mysqli_begin_transaction($conn);
            $inTransaction = true;

            $convRows = chatRows(
                $conn,
                'SELECT id, status FROM conversations WHERE id = ? AND (buyer_id = ? OR seller_id = ?) FOR UPDATE',
                'iii',
                [(int) $convId, $currentUserId, $currentUserId]
            );
            if (!$convRows) {
                throw new RuntimeException('Conversation not found.');
            }
            if ($convRows[0]['status'] === 'completed') {
                throw new RuntimeException('This deal is already confirmed and the chat has ended.');
            }

            chatExecute(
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

            $summaryLines = [
                'Updated Proposed Terms',
                'Price: ' . number_format($price, 2) . ' EGP',
                'Location: ' . $location,
                'Time: ' . ($time !== '' ? $time : 'Flexible / As discussed'),
                'Payment: ' . $payment
            ];
            if ($notes !== '') {
                $summaryLines[] = 'Notes: ' . $notes;
            }

            chatExecute(
                $conn,
                "INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, 'terms', ?)",
                'iis',
                [(int) $convId, $currentUserId, implode("\n", $summaryLines)]
            );

            mysqli_commit($conn);
            $inTransaction = false;

            $active = loadConversationDetail($conn, (int) $convId, $currentUserId);
            $messages = loadConversationMessages($conn, (int) $convId, $currentUserId);
            $sidebar = loadSidebarData($conn, $currentUserId);

            chatJson([
                'ok' => true,
                'active' => $active,
                'messages' => $messages,
                'sidebar' => $sidebar
            ]);
        }

        if ($api === 'confirm_deal') {
            $convId = filter_var($_POST['conversation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $decision = (string) ($_POST['decision'] ?? 'confirm');
            if (!$convId || !in_array($decision, ['confirm', 'unconfirm'], true)) {
                throw new RuntimeException('Invalid confirmation request.');
            }

            mysqli_begin_transaction($conn);
            $inTransaction = true;

            $rows = chatRows(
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

            if (!$rows) {
                throw new RuntimeException('Conversation not found.');
            }

            $c = $rows[0];
            if ($c['status'] === 'completed') {
                throw new RuntimeException('This deal has already been confirmed by both parties.');
            }

            $isSeller = ((int) $c['seller_id'] === $currentUserId);

            if ($decision === 'unconfirm') {
                $col = $isSeller ? 'seller_confirmed' : 'buyer_confirmed';
                chatExecute($conn, "UPDATE conversations SET {$col} = 0 WHERE id = ?", 'i', [(int) $convId]);
                chatExecute(
                    $conn,
                    "INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, 'system', ?)",
                    'iis',
                    [(int) $convId, $currentUserId, $currentUserName . ' (' . ($isSeller ? 'Seller' : 'Buyer') . ') withdrew their confirmation.']
                );
            } else {
                if ($c['product_status'] === 'sold') {
                    throw new RuntimeException('This product has already been marked as sold.');
                }
                if ($c['agreed_price'] === null || (float) $c['agreed_price'] <= 0 || trim((string) $c['meetup_location']) === '') {
                    throw new RuntimeException('Set the agreed price and meetup location first (click "Set Terms") before confirming.');
                }

                $buyerConfirmed = $isSeller ? ((int) $c['buyer_confirmed'] === 1) : true;
                $sellerConfirmed = $isSeller ? true : ((int) $c['seller_confirmed'] === 1);

                $col = $isSeller ? 'seller_confirmed' : 'buyer_confirmed';
                chatExecute($conn, "UPDATE conversations SET {$col} = 1 WHERE id = ?", 'i', [(int) $convId]);

                if ($buyerConfirmed && $sellerConfirmed) {
                    chatExecute(
                        $conn,
                        "UPDATE conversations SET status = 'completed', completed_at = CURRENT_TIMESTAMP WHERE id = ?",
                        'i',
                        [(int) $convId]
                    );

                    $summaryData = [
                        'product_title' => $c['product_title'],
                        'buyer_name' => $c['buyer_name'],
                        'seller_name' => $c['seller_name'],
                        'agreed_price' => (float) $c['agreed_price'],
                        'meetup_location' => trim((string) $c['meetup_location']),
                        'meetup_time' => trim((string) ($c['meetup_time'] ?? '')),
                        'payment_method' => trim((string) ($c['payment_method'] ?? '')) ?: defaultPaymentForProduct($c),
                        'agreement_notes' => trim((string) ($c['agreement_notes'] ?? ''))
                    ];

                    $dealBody = buildDealConfirmedMessage($summaryData);
                    chatExecute(
                        $conn,
                        "INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, 'deal_confirmed', ?)",
                        'iis',
                        [(int) $convId, $currentUserId, $dealBody]
                    );
                } else {
                    $waitingFor = $isSeller ? 'Buyer' : 'Seller';
                    $roleLabel = $isSeller ? 'Seller' : 'Buyer';
                    chatExecute(
                        $conn,
                        "INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, 'system', ?)",
                        'iis',
                        [(int) $convId, $currentUserId, "{$currentUserName} ({$roleLabel}) confirmed the agreed terms. Waiting for {$waitingFor} confirmation."]
                    );
                }
            }

            mysqli_commit($conn);
            $inTransaction = false;

            $active = loadConversationDetail($conn, (int) $convId, $currentUserId);
            $messages = loadConversationMessages($conn, (int) $convId, $currentUserId);
            $sidebar = loadSidebarData($conn, $currentUserId);

            chatJson([
                'ok' => true,
                'active' => $active,
                'messages' => $messages,
                'sidebar' => $sidebar
            ]);
        }

        if ($api === 'mark_sold') {
            $convId = filter_var($_POST['conversation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$convId) {
                throw new RuntimeException('Invalid conversation.');
            }

            mysqli_begin_transaction($conn);
            $inTransaction = true;

            $rows = chatRows(
                $conn,
                "SELECT c.id, c.product_id, c.seller_id, c.status, p.title AS product_title, p.status AS product_status
                 FROM conversations c
                 INNER JOIN products p ON p.id = c.product_id
                 WHERE c.id = ? AND c.seller_id = ?
                 FOR UPDATE",
                'ii',
                [(int) $convId, $currentUserId]
            );

            if (!$rows) {
                throw new RuntimeException('Only the seller of this product can confirm it as sold.');
            }

            $row = $rows[0];
            if ($row['status'] !== 'completed') {
                throw new RuntimeException('Both buyer and seller must confirm the deal terms first.');
            }

            if ($row['product_status'] !== 'sold') {
                chatExecute(
                    $conn,
                    "UPDATE products SET status = 'sold' WHERE id = ? AND seller_id = ?",
                    'ii',
                    [(int) $row['product_id'], $currentUserId]
                );

                chatExecute(
                    $conn,
                    "INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, 'system', ?)",
                    'iis',
                    [(int) $convId, $currentUserId, $currentUserName . ' (Seller) confirmed "' . $row['product_title'] . '" as SOLD.']
                );
            }

            mysqli_commit($conn);
            $inTransaction = false;

            $active = loadConversationDetail($conn, (int) $convId, $currentUserId);
            $messages = loadConversationMessages($conn, (int) $convId, $currentUserId);
            $sidebar = loadSidebarData($conn, $currentUserId);

            chatJson([
                'ok' => true,
                'active' => $active,
                'messages' => $messages,
                'sidebar' => $sidebar
            ]);
        }

        chatJson(['ok' => false, 'error' => 'Unknown action.'], 400);
    } catch (Throwable $e) {
        if ($inTransaction) {
            mysqli_rollback($conn);
        }
        $status = ($e instanceof RuntimeException) ? 400 : 500;
        if ($status === 500) {
            error_log('Chat POST API error: ' . $e->getMessage());
        }
        chatJson([
            'ok' => false,
            'error' => $status === 400 ? $e->getMessage() : 'Could not process your request. Please try again.'
        ], $status);
    }
}

$initialProductId = max(0, (int) ($_GET['product_id'] ?? 0));
$initialConversationId = max(0, (int) ($_GET['conversation_id'] ?? 0));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages | Second Chance</title>

    <link rel="stylesheet" href="assets/index.css">
    <link rel="stylesheet" href="assets/chat.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        .chat-wrapper {
            max-width: 1180px;
            margin: 22px auto 54px;
            padding: 0 16px;
        }
        .chat-app {
            grid-template-columns: 335px 1fr;
            height: 700px;
            min-height: 580px;
        }
        .chat-sidebar,
        .chat-area {
            min-height: 0;
            min-width: 0;
        }

        /* Sidebar enhancements for product sections */
        .sidebar-header {
            display: flex;
            flex-direction: column;
            gap: 10px;
            padding: 14px 14px 12px;
        }
        .sidebar-top-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .sidebar-title {
            font-size: 16px;
            font-weight: 800;
            color: var(--sc-ink);
        }
        .chat-search-wrap {
            position: relative;
            display: flex;
            align-items: center;
        }
        .chat-search-input {
            width: 100%;
            padding: 8px 30px 8px 12px;
            border-radius: 10px;
            border: 1px solid var(--sc-border);
            background: var(--sc-cream-soft);
            font-family: inherit;
            font-size: 12.5px;
            color: var(--sc-ink);
            outline: none;
            box-sizing: border-box;
        }
        .chat-search-input:focus {
            border-color: var(--sc-slate);
            background: #fff;
        }
        .chat-search-clear {
            position: absolute;
            right: 8px;
            background: none;
            border: none;
            font-size: 15px;
            line-height: 1;
            color: var(--sc-mauve);
            cursor: pointer;
            display: none;
            padding: 2px 4px;
        }
        .chat-search-clear.visible {
            display: block;
        }
        .status-filter-row {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
        }
        .status-filter-pill {
            background: var(--sc-cream-soft);
            border: 1px solid var(--sc-border);
            padding: 4px 9px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            color: var(--sc-slate);
            cursor: pointer;
            font-family: inherit;
        }
        .status-filter-pill.active {
            background: var(--sc-ink);
            color: #fff;
            border-color: var(--sc-ink);
        }
        .sidebar-tabs {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 4px;
            background: var(--sc-cream-soft);
            padding: 4px;
            border-radius: 10px;
            border: 1px solid var(--sc-border);
        }
        .sidebar-tab {
            background: transparent;
            border: none;
            padding: 6px 8px;
            border-radius: 7px;
            font-size: 11.5px;
            font-weight: 700;
            color: var(--sc-slate);
            cursor: pointer;
            font-family: inherit;
        }
        .sidebar-tab.active {
            background: #fff;
            color: var(--sc-ink);
            box-shadow: 0 1px 3px rgba(34, 34, 59, 0.08);
        }

        .sidebar-section-label {
            font-size: 10.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--sc-mauve);
            padding: 8px 8px 4px;
        }
        .product-section {
            border: 1px solid var(--sc-border);
            border-radius: 12px;
            margin-bottom: 10px;
            background: #fff;
            overflow: hidden;
        }
        .product-section-header {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 10px 12px;
            background: var(--sc-cream-soft);
            border: none;
            border-bottom: 1px solid var(--sc-border);
            cursor: pointer;
            text-align: left;
            font-family: inherit;
        }
        .product-section.collapsed .product-section-header {
            border-bottom: none;
        }
        .product-section.collapsed .product-section-threads {
            display: none;
        }
        .product-section-info {
            min-width: 0;
            flex: 1;
        }
        .product-section-title {
            font-size: 13px;
            font-weight: 800;
            color: var(--sc-ink);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .product-section-meta {
            font-size: 11px;
            color: var(--sc-slate);
            display: flex;
            align-items: center;
            gap: 6px;
            margin-top: 2px;
        }
        .product-section-count {
            background: var(--sc-ink);
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 999px;
            flex-shrink: 0;
        }
        .product-section-threads {
            padding: 6px;
        }
        .product-section-empty {
            padding: 10px 8px;
            font-size: 11.5px;
            color: var(--sc-mauve);
            text-align: center;
        }

        .thread-item {
            margin-bottom: 4px;
            border: 1px solid transparent;
        }
        .thread-item:last-child { margin-bottom: 0; }
        .thread-item.active {
            background: rgba(201, 173, 167, 0.25);
            border-color: rgba(34, 34, 59, 0.14);
        }
        .thread-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
        }
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 10px;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .status-pill.open { background: #eef2ff; color: #3730a3; }
        .status-pill.waiting { background: #fff7ed; color: #c2410c; }
        .status-pill.completed { background: #ecfdf5; color: #047857; }
        .status-pill.sold { background: #fef2f2; color: #b91c1c; }
        .status-pill.available { background: #ecfdf5; color: #047857; }
        .status-pill.hidden, .status-pill.reserved { background: #f3f4f6; color: #4b5563; }

        /* Chat header + mobile sidebar toggle */
        .chat-header {
            gap: 10px;
        }
        .chat-header-left {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }
        .btn-mobile-threads {
            display: none;
            background: var(--sc-cream-soft);
            border: 1px solid var(--sc-border);
            color: var(--sc-ink);
            padding: 6px 10px;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
        }
        .chat-header-badges {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }
        .role-tag {
            font-size: 11px;
            font-weight: 700;
            padding: 3px 10px;
            border-radius: 999px;
            background: var(--sc-cream);
            color: var(--sc-ink);
        }

        /* Item context & arrangement terms bar */
        .item-context {
            flex-wrap: wrap;
            gap: 8px;
        }
        .deal-bar {
            padding: 10px 18px;
            background: #fdfbfa;
            border-bottom: 1px solid var(--sc-border);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .deal-terms-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 16px;
            font-size: 12px;
            color: var(--sc-slate);
        }
        .deal-term {
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .deal-term strong {
            color: var(--sc-ink);
            font-weight: 700;
        }
        .deal-actions-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
        }
        .confirm-statuses {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }
        .confirm-pill {
            font-size: 11px;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 999px;
            background: #f3f4f6;
            color: #4b5563;
        }
        .confirm-pill.done {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid rgba(4, 120, 87, 0.2);
        }
        .deal-buttons {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .btn-confirm-deal {
            background: #047857;
            color: #fff;
            border: none;
            padding: 6px 14px;
            border-radius: 16px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
        }
        .btn-confirm-deal:hover { opacity: 0.92; }
        .btn-undo-confirm {
            background: #fff;
            color: var(--sc-slate);
            border: 1px solid var(--sc-border);
            padding: 5px 11px;
            border-radius: 14px;
            font-size: 11.5px;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
        }
        .btn-mark-sold {
            background: #b91c1c;
            color: #fff;
            border: none;
            padding: 6px 14px;
            border-radius: 16px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
        }
        .btn-mark-sold:hover { opacity: 0.92; }

        /* Message types */
        .msg-sender {
            font-size: 10.5px;
            font-weight: 700;
            opacity: 0.78;
            margin-bottom: 3px;
        }
        .msg-body {
            white-space: pre-wrap;
        }
        .msg-system {
            align-self: center;
            background: var(--sc-cream-soft);
            border: 1px solid var(--sc-border);
            color: var(--sc-slate);
            font-size: 11.5px;
            font-weight: 600;
            padding: 6px 14px;
            border-radius: 999px;
            text-align: center;
            max-width: 88%;
        }
        .card-msg {
            max-width: 320px;
        }
        .card-msg .card-body {
            font-size: 12.5px;
            color: var(--sc-slate);
            white-space: pre-wrap;
            line-height: 1.45;
        }
        .deal-confirmed-card {
            align-self: center;
            width: 100%;
            max-width: 520px;
            background: linear-gradient(135deg, #ecfdf5 0%, #ffffff 100%);
            border: 1.5px solid #10b981;
            border-radius: 14px;
            padding: 16px 18px;
            box-shadow: 0 4px 16px rgba(16, 185, 129, 0.12);
        }
        .deal-confirmed-badge {
            display: inline-block;
            background: #047857;
            color: #fff;
            font-size: 10.5px;
            font-weight: 800;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            padding: 3px 10px;
            border-radius: 999px;
            margin-bottom: 8px;
        }
        .deal-confirmed-title {
            font-size: 15px;
            font-weight: 800;
            color: var(--sc-ink);
            margin-bottom: 8px;
        }
        .deal-confirmed-details {
            font-size: 12.5px;
            color: var(--sc-ink);
            line-height: 1.65;
            white-space: pre-wrap;
            background: rgba(255, 255, 255, 0.85);
            border: 1px solid rgba(16, 185, 129, 0.25);
            border-radius: 10px;
            padding: 10px 12px;
        }
        .deal-confirmed-footer {
            margin-top: 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            font-size: 11.5px;
            color: #047857;
            font-weight: 700;
        }

        .chat-ended-banner {
            padding: 13px 18px;
            background: #ecfdf5;
            border-top: 1px solid rgba(16, 185, 129, 0.3);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            font-size: 12.5px;
            font-weight: 700;
            color: #065f46;
        }

        .chat-empty-state {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 32px 24px;
            color: var(--sc-slate);
        }
        .chat-empty-state h3 {
            margin: 8px 0 6px;
            color: var(--sc-ink);
            font-size: 18px;
        }
        .chat-empty-state p {
            max-width: 380px;
            font-size: 13px;
            line-height: 1.5;
            margin-bottom: 16px;
        }

        .chat-alert {
            margin: 8px 18px 0;
            padding: 8px 12px;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 600;
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid rgba(185, 28, 28, 0.2);
            display: none;
        }

        /* Lightweight Modals */
        .sc-modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(34, 34, 59, 0.48);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
            z-index: 1200;
        }
        .sc-modal-backdrop.open { display: flex; }
        .sc-modal-card {
            background: #fff;
            border-radius: 18px;
            width: 100%;
            max-width: 480px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 50px rgba(34, 34, 59, 0.22);
            border: 1px solid var(--sc-border);
            padding: 20px;
        }
        .sc-modal-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
        }
        .sc-modal-head h3 {
            margin: 0;
            font-size: 17px;
            font-weight: 800;
            color: var(--sc-ink);
        }
        .sc-modal-close {
            background: var(--sc-cream-soft);
            border: 1px solid var(--sc-border);
            width: 30px;
            height: 30px;
            border-radius: 50%;
            font-size: 18px;
            line-height: 1;
            cursor: pointer;
            color: var(--sc-ink);
        }
        .sc-field {
            margin-bottom: 12px;
        }
        .sc-field label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: var(--sc-ink);
            margin-bottom: 5px;
        }
        .sc-field input,
        .sc-field select,
        .sc-field textarea {
            width: 100%;
            padding: 9px 12px;
            border-radius: 10px;
            border: 1px solid var(--sc-border);
            font-family: inherit;
            font-size: 13px;
            color: var(--sc-ink);
            box-sizing: border-box;
        }
        .sc-field input:focus,
        .sc-field select:focus,
        .sc-field textarea:focus {
            outline: none;
            border-color: var(--sc-slate);
        }
        .preset-spots {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 6px;
        }
        .preset-spot {
            background: var(--sc-cream-soft);
            border: 1px solid var(--sc-border);
            border-radius: 12px;
            padding: 3px 9px;
            font-size: 11px;
            cursor: pointer;
            color: var(--sc-slate);
            font-family: inherit;
        }
        .preset-spot:hover {
            background: var(--sc-ink);
            color: #fff;
        }
        .sc-modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 14px;
        }
        .btn-secondary {
            background: var(--sc-cream-soft);
            color: var(--sc-ink);
            border: 1px solid var(--sc-border);
            padding: 8px 14px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
        }
        .btn-primary-solid {
            background: var(--sc-ink);
            color: #fff;
            border: none;
            padding: 8px 16px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
        }
        @media (max-width: 768px) {
            .chat-app {
                grid-template-columns: 1fr;
                height: 640px;
                position: relative;
            }
            .btn-mobile-threads {
                display: inline-flex;
                align-items: center;
            }
            .chat-app.mobile-show-sidebar .chat-sidebar {
                display: flex;
                position: absolute;
                inset: 0;
                z-index: 20;
            }
        }
    </style>
</head>
<body class="chat-page">

<?php
if (file_exists(__DIR__ . '/includes/navbar.php')) {
    include __DIR__ . '/includes/navbar.php';
}
?>

<div class="chat-wrapper">
    <div class="chat-app" id="chatApp">

        <!-- Conversations Sidebar -->
        <aside class="chat-sidebar" id="chatSidebar">
            <div class="sidebar-header">
                <div class="sidebar-top-row">
                    <span class="sidebar-title">Conversations</span>
                </div>
                <div class="chat-search-wrap">
                    <input
                        type="search"
                        id="chatSearchInput"
                        class="chat-search-input"
                        placeholder="Search by name, product, sold, listed, unavailable, buying..."
                        autocomplete="off"
                    >
                    <button type="button" id="chatSearchClear" class="chat-search-clear" aria-label="Clear search">&times;</button>
                </div>
                <div class="status-filter-row" id="chatStatusFilter" role="group" aria-label="Filter chats by status or role">
                    <button type="button" class="status-filter-pill active" data-status-filter="all">All</button>
                    <button type="button" class="status-filter-pill" data-status-filter="listed">Listed</button>
                    <button type="button" class="status-filter-pill" data-status-filter="sold">Sold</button>
                    <button type="button" class="status-filter-pill" data-status-filter="unavailable">Unavailable</button>
                    <button type="button" class="status-filter-pill" data-status-filter="buying">Buying</button>
                </div>
                <div class="sidebar-tabs" role="tablist" aria-label="Filter conversations">
                    <button type="button" class="sidebar-tab active" data-tab="all">All</button>
                    <button type="button" class="sidebar-tab" data-tab="selling">My Products</button>
                    <button type="button" class="sidebar-tab" data-tab="buying">Buying</button>
                </div>
            </div>
            <div class="threads-list" id="threadsList">
                <div class="product-section-empty">Loading conversations...</div>
            </div>
        </aside>

        <!-- Active Chat Window -->
        <main class="chat-area">

            <!-- Empty State when no conversation is selected -->
            <div class="chat-empty-state" id="chatEmptyState">
                <div style="font-size:32px;">💬</div>
                <h3>Your Second Chance Messages</h3>
                <p>Select a conversation from the left, or use the search bar above the chats to find conversations by name, product, or filter (listed, sold, unavailable, buying).</p>
                <button type="button" class="btn-mobile-threads" id="btnEmptyMobileThreads">☰ Browse Chats</button>
            </div>

            <!-- Active Conversation View -->
            <div id="activeChatContainer" style="display:none; flex-direction:column; flex:1; min-height:0;">

                <!-- Chat Header -->
                <div class="chat-header">
                    <div class="chat-header-left">
                        <button type="button" class="btn-mobile-threads" id="btnMobileThreads">☰ Chats</button>
                        <div>
                            <div class="partner-title" id="partnerTitle">—</div>
                            <div class="partner-status" id="partnerSubtitle">● On-Campus Verified</div>
                        </div>
                    </div>
                    <div class="chat-header-badges">
                        <span class="role-tag" id="roleBadge">Buyer</span>
                        <span class="status-pill available" id="productStatusBadge">Available</span>
                        <span class="status-pill open" id="dealStatusBadge">Negotiating</span>
                    </div>
                </div>

                <!-- Pinned Item Bar -->
                <div class="item-context">
                    <div>
                        Product: <strong id="itemTitle">—</strong> (Asking <span id="itemPrice">—</span>)
                    </div>
                    <div class="quick-actions" id="quickActionsBar">
                        <button type="button" class="btn-action" id="btnQuickOffer">🏷️ Make Offer</button>
                        <button type="button" class="btn-action" id="btnQuickMeetup">📍 Meetup</button>
                        <button type="button" class="btn-action" id="btnEditTerms">📝 Set Terms</button>
                    </div>
                </div>

                <!-- Agreed Terms & Dual Confirmation Bar -->
                <div class="deal-bar" id="dealBar">
                    <div class="deal-terms-grid">
                        <div class="deal-term"><span>💰 Price:</span> <strong id="termPrice">Not set</strong></div>
                        <div class="deal-term"><span>📍 Location:</span> <strong id="termLocation">Not set</strong></div>
                        <div class="deal-term"><span>🕒 Time:</span> <strong id="termTime">Flexible</strong></div>
                        <div class="deal-term"><span>💳 Payment:</span> <strong id="termPayment">Cash on Meetup</strong></div>
                        <div class="deal-term" id="termNotesWrap" style="display:none;"><span>📝 Notes:</span> <strong id="termNotes"></strong></div>
                    </div>
                    <div class="deal-actions-row">
                        <div class="confirm-statuses">
                            <span class="confirm-pill" id="buyerConfirmPill">⏳ Buyer pending</span>
                            <span class="confirm-pill" id="sellerConfirmPill">⏳ Seller pending</span>
                        </div>
                        <div class="deal-buttons" id="dealButtons"></div>
                    </div>
                </div>

                <div class="chat-alert" id="chatAlert" role="alert"></div>

                <!-- Messages Stream -->
                <div class="messages-stream" id="messagesStream"></div>

                <!-- Quick Reply Chips -->
                <div class="quick-chips" id="quickChipsBar">
                    <button type="button" class="chip" data-msg="Is this still available?">Still available?</button>
                    <button type="button" class="chip" data-msg="Can we meet at Central Library ground floor?">📚 Meet at Library?</button>
                    <button type="button" class="chip" data-msg="What is your best price for a campus meetup today?">💰 Best price?</button>
                    <button type="button" class="chip" data-msg="Do you accept InstaPay on meetup?">📱 InstaPay ok?</button>
                </div>

                <!-- Message Input Form -->
                <form id="chatForm" class="chat-input-row">
                    <input type="text" id="chatInput" class="chat-input" maxlength="2000" placeholder="Discuss price, meetup spot, or anything else..." autocomplete="off">
                    <button type="submit" id="btnSend" class="btn-send">Send</button>
                </form>

                <!-- Locked Footer After Both Confirm -->
                <div class="chat-ended-banner" id="chatEndedBanner" style="display:none;">
                    <span>🔒 Both parties confirmed the agreed terms. This chat has ended.</span>
                    <div id="endedSellerActions"></div>
                </div>

            </div>
        </main>
    </div>
</div>

<!-- Modal: Set / Edit Arrangement Terms -->
<div class="sc-modal-backdrop" id="scTermsModal" role="dialog" aria-modal="true" aria-labelledby="scTermsTitle">
    <div class="sc-modal-card">
        <div class="sc-modal-head">
            <h3 id="scTermsTitle">Set Arrangement Terms</h3>
            <button type="button" class="sc-modal-close" data-close-modal="scTermsModal" aria-label="Close">&times;</button>
        </div>
        <form id="scTermsForm">
            <div class="sc-field">
                <label for="inputTermsPrice">Agreed Price (EGP) *</label>
                <input type="number" id="inputTermsPrice" step="0.01" min="0.01" max="99999999.99" required placeholder="e.g. 400">
            </div>
            <div class="sc-field">
                <label for="inputTermsLocation">Campus Meetup Location *</label>
                <input type="text" id="inputTermsLocation" maxlength="255" required placeholder="e.g. Central Library - Ground Floor">
                <div class="preset-spots">
                    <button type="button" class="preset-spot" data-spot="Central Library - Ground Floor">Central Library</button>
                    <button type="button" class="preset-spot" data-spot="Main Hall Cafeteria">Main Cafeteria</button>
                    <button type="button" class="preset-spot" data-spot="Student Lounge">Student Lounge</button>
                    <button type="button" class="preset-spot" data-spot="Engineering Building Gate">Engineering Gate</button>
                </div>
            </div>
            <div class="sc-field">
                <label for="inputTermsTime">Meetup Date &amp; Time</label>
                <input type="text" id="inputTermsTime" maxlength="120" placeholder="e.g. Tomorrow at 2:00 PM (between lectures)">
            </div>
            <div class="sc-field">
                <label for="inputTermsPayment">Payment Method</label>
                <select id="inputTermsPayment">
                    <option value="Cash on Meetup">Cash on Meetup</option>
                    <option value="InstaPay">InstaPay</option>
                    <option value="Cash or InstaPay">Cash or InstaPay</option>
                    <option value="Exchange">Item Exchange</option>
                </select>
            </div>
            <div class="sc-field">
                <label for="inputTermsNotes">Additional Notes / Anything Else</label>
                <textarea id="inputTermsNotes" rows="3" maxlength="1000" placeholder="e.g. Include protective cover, test calculator on spot..."></textarea>
            </div>
            <p style="font-size:11.5px; color:var(--sc-slate); margin:0;">
                Updating terms posts a summary in chat and resets confirmations so both buyer and seller confirm the final terms.
            </p>
            <div class="sc-modal-actions">
                <button type="button" class="btn-secondary" data-close-modal="scTermsModal">Cancel</button>
                <button type="submit" class="btn-primary-solid">Save &amp; Propose Terms</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Quick Price Offer -->
<div class="sc-modal-backdrop" id="scOfferModal" role="dialog" aria-modal="true" aria-labelledby="scOfferTitle">
    <div class="sc-modal-card">
        <div class="sc-modal-head">
            <h3 id="scOfferTitle">Make a Price Offer</h3>
            <button type="button" class="sc-modal-close" data-close-modal="scOfferModal" aria-label="Close">&times;</button>
        </div>
        <form id="scOfferForm">
            <div class="sc-field">
                <label for="inputOfferPrice">Offer Amount (EGP) *</label>
                <input type="number" id="inputOfferPrice" step="0.01" min="0.01" max="99999999.99" required>
            </div>
            <div class="sc-field">
                <label for="inputOfferNote">Optional Note</label>
                <input type="text" id="inputOfferNote" maxlength="300" placeholder="e.g. Can pick up today on campus">
            </div>
            <div class="sc-modal-actions">
                <button type="button" class="btn-secondary" data-close-modal="scOfferModal">Cancel</button>
                <button type="submit" class="btn-primary-solid">Send Offer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Quick Meetup Proposal -->
<div class="sc-modal-backdrop" id="scMeetupModal" role="dialog" aria-modal="true" aria-labelledby="scMeetupTitle">
    <div class="sc-modal-card">
        <div class="sc-modal-head">
            <h3 id="scMeetupTitle">Propose Campus Meetup</h3>
            <button type="button" class="sc-modal-close" data-close-modal="scMeetupModal" aria-label="Close">&times;</button>
        </div>
        <form id="scMeetupForm">
            <div class="sc-field">
                <label for="inputMeetupSpot">Meetup Location *</label>
                <input type="text" id="inputMeetupSpot" maxlength="255" required placeholder="Central Library - Ground Floor">
            </div>
            <div class="sc-field">
                <label for="inputMeetupTime">Meetup Time</label>
                <input type="text" id="inputMeetupTime" maxlength="120" placeholder="Tomorrow at 2:00 PM">
            </div>
            <div class="sc-modal-actions">
                <button type="button" class="btn-secondary" data-close-modal="scMeetupModal">Cancel</button>
                <button type="submit" class="btn-primary-solid">Send Meetup Proposal</button>
            </div>
        </form>
    </div>
</div>

<?php
if (file_exists(__DIR__ . '/includes/footer.php')) {
    include __DIR__ . '/includes/footer.php';
}
?>

<script>
(() => {
    'use strict';

    const CSRF_TOKEN = <?= json_encode($_SESSION['csrf_token']) ?>;
    const INITIAL_PRODUCT_ID = <?= json_encode($initialProductId) ?>;
    const INITIAL_CONVERSATION_ID = <?= json_encode($initialConversationId) ?>;

    const state = {
        user: null,
        sidebar: { selling_products: [], buying_threads: [] },
        active: null,
        messages: [],
        lastMessageId: 0,
        activeTab: 'all',
        searchQuery: '',
        statusFilter: 'all',
        collapsedProducts: new Set(),
        pollingTimer: null,
        busy: false
    };

    const chatApp = document.getElementById('chatApp');
    const threadsList = document.getElementById('threadsList');
    const chatSearchInput = document.getElementById('chatSearchInput');
    const chatSearchClear = document.getElementById('chatSearchClear');
    const chatEmptyState = document.getElementById('chatEmptyState');
    const activeChatContainer = document.getElementById('activeChatContainer');
    const partnerTitle = document.getElementById('partnerTitle');
    const partnerSubtitle = document.getElementById('partnerSubtitle');
    const roleBadge = document.getElementById('roleBadge');
    const productStatusBadge = document.getElementById('productStatusBadge');
    const dealStatusBadge = document.getElementById('dealStatusBadge');
    const itemTitle = document.getElementById('itemTitle');
    const itemPrice = document.getElementById('itemPrice');
    const quickActionsBar = document.getElementById('quickActionsBar');
    const termPrice = document.getElementById('termPrice');
    const termLocation = document.getElementById('termLocation');
    const termTime = document.getElementById('termTime');
    const termPayment = document.getElementById('termPayment');
    const termNotesWrap = document.getElementById('termNotesWrap');
    const termNotes = document.getElementById('termNotes');
    const buyerConfirmPill = document.getElementById('buyerConfirmPill');
    const sellerConfirmPill = document.getElementById('sellerConfirmPill');
    const dealButtons = document.getElementById('dealButtons');
    const chatAlert = document.getElementById('chatAlert');
    const messagesStream = document.getElementById('messagesStream');
    const quickChipsBar = document.getElementById('quickChipsBar');
    const chatForm = document.getElementById('chatForm');
    const chatInput = document.getElementById('chatInput');
    const chatEndedBanner = document.getElementById('chatEndedBanner');
    const endedSellerActions = document.getElementById('endedSellerActions');

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatMoney(amount) {
        if (amount === null || amount === undefined || amount === '') return 'Not set';
        const num = Number(amount);
        if (!Number.isFinite(num)) return 'Not set';
        return new Intl.NumberFormat('en-EG', {
            minimumFractionDigits: num % 1 === 0 ? 0 : 2,
            maximumFractionDigits: 2
        }).format(num) + ' EGP';
    }

    function formatTime(ts) {
        if (!ts) return '';
        const d = new Date(ts.replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return ts;
        return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    }

    function showAlert(msg) {
        if (!msg) {
            chatAlert.style.display = 'none';
            chatAlert.textContent = '';
            return;
        }
        chatAlert.textContent = msg;
        chatAlert.style.display = 'block';
    }

    async function apiGet(params) {
        const qs = new URLSearchParams(params);
        const res = await fetch('chat.php?' + qs.toString(), {
            credentials: 'same-origin'
        });
        const data = await res.json();
        if (res.status === 401 && data.expired) {
            window.location.replace('login.php?message=session_expired');
            return null;
        }
        if (!res.ok || !data.ok) {
            throw new Error(data.error || 'Request failed.');
        }
        return data;
    }

    async function apiPost(action, fields = {}) {
        const body = new URLSearchParams({
            api: action,
            csrf_token: CSRF_TOKEN,
            ...fields
        });
        const res = await fetch('chat.php', {
            method: 'POST',
            credentials: 'same-origin',
            body
        });
        const data = await res.json();
        if (res.status === 401 && data.expired) {
            window.location.replace('login.php?message=session_expired');
            return null;
        }
        if (!res.ok || !data.ok) {
            throw new Error(data.error || 'Request failed.');
        }
        return data;
    }

    function openModal(id) {
        document.getElementById(id).classList.add('open');
    }

    function closeModal(id) {
        document.getElementById(id).classList.remove('open');
    }

    function getProductStatusGroup(rawStatus) {
        const s = String(rawStatus || 'available').toLowerCase();
        if (s === 'sold') return 'sold';
        if (s === 'hidden' || s === 'reserved' || s === 'unavailable') return 'unavailable';
        return 'listed';
    }

    function getProductStatusLabel(rawStatus) {
        const group = getProductStatusGroup(rawStatus);
        if (group === 'sold') return 'Sold';
        if (group === 'unavailable') return 'Unavailable';
        return 'Listed';
    }

    function matchesSearchTerms(query, fields) {
        if (!query) return true;
        const haystack = fields.filter(Boolean).join(' ').toLowerCase();
        const tokens = query.toLowerCase().split(/\s+/).filter(Boolean);
        return tokens.every(tok => haystack.includes(tok));
    }

    function threadStatusPill(t) {
        if (t.status === 'completed') {
            return '<span class="status-pill completed">Confirmed</span>';
        }
        if (t.buyer_confirmed || t.seller_confirmed) {
            return '<span class="status-pill waiting">1/2 Confirmed</span>';
        }
        return '<span class="status-pill open">Open</span>';
    }

    function renderThreadCard(t, isSelling) {
        const activeId = state.active ? state.active.id : 0;
        const isActive = Number(t.id) === Number(activeId);
        const pStatusClass = escapeHtml(t.product_status || 'available');
        const pStatusLabel = escapeHtml(getProductStatusLabel(t.product_status));
        const subtitle = isSelling
            ? escapeHtml((t.agreed_price !== null ? 'Offer: ' + formatMoney(t.agreed_price) : 'Negotiating') + (t.meetup_location ? ' • ' + t.meetup_location : ''))
            : `${escapeHtml(t.product_title)} • ${escapeHtml(formatMoney(t.asking_price))} <span class="status-pill ${pStatusClass}" style="margin-left:4px;">${pStatusLabel}</span>`;

        return `
            <div class="thread-item ${isActive ? 'active' : ''}" data-conv-id="${t.id}">
                <div class="thread-top">
                    <div class="thread-name">${escapeHtml(t.partner_name)} (${escapeHtml(t.partner_role)})</div>
                    ${threadStatusPill(t)}
                </div>
                <div class="thread-item-name">${subtitle}</div>
                <div class="thread-snippet">${escapeHtml(t.last_message || '')}</div>
            </div>
        `;
    }

    function renderSidebar() {
        const selling = state.sidebar.selling_products || [];
        const buying = state.sidebar.buying_threads || [];
        const q = state.searchQuery.trim();
        const statusFilter = state.statusFilter;
        const isFiltering = q !== '' || statusFilter !== 'all';
        let html = '';

        const showSelling = (state.activeTab === 'all' || state.activeTab === 'selling') && statusFilter !== 'buying';
        const showBuying = state.activeTab === 'all' || state.activeTab === 'buying' || statusFilter === 'buying';

        if (showSelling) {
            html += `<div class="sidebar-section-label">My Products (Seller)</div>`;
            if (selling.length === 0) {
                html += `<div class="product-section-empty">You haven't listed any products yet.</div>`;
            } else {
                let matchedSections = 0;
                for (const prod of selling) {
                    const pGroup = getProductStatusGroup(prod.status);
                    if (statusFilter !== 'all' && pGroup !== statusFilter) {
                        continue;
                    }

                    const statusKeywords = [pGroup, prod.status || 'available', getProductStatusLabel(prod.status), 'selling', 'seller'].join(' ');
                    const productMatches = matchesSearchTerms(q, [prod.title, prod.category_name, statusKeywords]);
                    const visibleThreads = (prod.threads || []).filter(t => {
                        if (!q || productMatches) return true;
                        return matchesSearchTerms(q, [
                            prod.title,
                            prod.category_name,
                            statusKeywords,
                            t.partner_name,
                            t.meetup_location,
                            t.last_message
                        ]);
                    });

                    if (q !== '' && !productMatches && visibleThreads.length === 0) {
                        continue;
                    }

                    matchedSections++;
                    const collapsed = isFiltering ? false : state.collapsedProducts.has(prod.product_id);
                    const statusClass = escapeHtml(prod.status || 'available');
                    const statusLabel = getProductStatusLabel(prod.status);
                    html += `
                        <div class="product-section ${collapsed ? 'collapsed' : ''}" data-product-section="${prod.product_id}">
                            <button type="button" class="product-section-header" data-toggle-product="${prod.product_id}">
                                <div class="product-section-info">
                                    <div class="product-section-title">${escapeHtml(prod.title)}</div>
                                    <div class="product-section-meta">
                                        <span>${escapeHtml(formatMoney(prod.price))}</span>
                                        <span class="status-pill ${statusClass}">${escapeHtml(statusLabel)}</span>
                                    </div>
                                </div>
                                <span class="product-section-count" title="Buyer conversations">${visibleThreads.length}</span>
                            </button>
                            <div class="product-section-threads">
                                ${visibleThreads.length === 0
                                    ? `<div class="product-section-empty">No buyer messages yet for this product.</div>`
                                    : visibleThreads.map(t => renderThreadCard(t, true)).join('')
                                }
                            </div>
                        </div>
                    `;
                }
                if (matchedSections === 0) {
                    html += `<div class="product-section-empty">No matching seller product chats found.</div>`;
                }
            }
        }

        if (showBuying) {
            html += `<div class="sidebar-section-label">Buying</div>`;
            if (buying.length === 0) {
                html += `<div class="product-section-empty">No buyer chats yet.</div>`;
            } else {
                const visibleBuying = buying.filter(t => {
                    const pGroup = getProductStatusGroup(t.product_status);
                    if (statusFilter !== 'all' && statusFilter !== 'buying' && pGroup !== statusFilter) {
                        return false;
                    }
                    if (!q) return true;
                    const statusKeywords = [pGroup, t.product_status || 'available', getProductStatusLabel(t.product_status), 'buying', 'buyer'].join(' ');
                    return matchesSearchTerms(q, [
                        t.partner_name,
                        t.product_title,
                        t.category_name,
                        statusKeywords,
                        t.meetup_location,
                        t.last_message
                    ]);
                });

                if (visibleBuying.length === 0) {
                    html += `<div class="product-section-empty">No matching buyer chats found.</div>`;
                } else {
                    html += visibleBuying.map(t => renderThreadCard(t, false)).join('');
                }
            }
        }

        threadsList.innerHTML = html;

        threadsList.querySelectorAll('[data-toggle-product]').forEach(btn => {
            btn.addEventListener('click', () => {
                const pid = Number(btn.dataset.toggleProduct);
                if (state.collapsedProducts.has(pid)) {
                    state.collapsedProducts.delete(pid);
                } else {
                    state.collapsedProducts.add(pid);
                }
                renderSidebar();
            });
        });

        threadsList.querySelectorAll('.thread-item[data-conv-id]').forEach(el => {
            el.addEventListener('click', () => {
                const convId = Number(el.dataset.convId);
                chatApp.classList.remove('mobile-show-sidebar');
                selectConversation(convId);
            });
        });
    }

    function renderMessageNode(m) {
        const type = m.message_type || 'text';
        const timeStr = formatTime(m.created_at);

        if (type === 'system') {
            const div = document.createElement('div');
            div.className = 'msg-system';
            div.textContent = m.body + (timeStr ? ' • ' + timeStr : '');
            return div;
        }

        if (type === 'deal_confirmed') {
            const div = document.createElement('div');
            div.className = 'deal-confirmed-card';
            const lines = String(m.body || '').split('\n');
            const heading = lines.shift() || 'DEAL CONFIRMED';
            const detailsText = lines.join('\n');
            div.innerHTML = `
                <div class="deal-confirmed-badge">✓ Agreed &amp; Confirmed</div>
                <div class="deal-confirmed-title">${escapeHtml(heading)}</div>
                <div class="deal-confirmed-details">${escapeHtml(detailsText)}</div>
                <div class="deal-confirmed-footer">
                    <span>Chat closed — both parties confirmed</span>
                    <span>${escapeHtml(timeStr)}</span>
                </div>
            `;
            return div;
        }

        if (type === 'offer' || type === 'meetup' || type === 'terms') {
            const badgeMap = {
                offer: '🏷️ Price Offer',
                meetup: '📍 Campus Meetup Proposal',
                terms: '📝 Arrangement Terms Updated'
            };
            const lines = String(m.body || '').split('\n');
            const titleLine = lines.shift() || '';
            const rest = lines.join('\n');

            const div = document.createElement('div');
            div.className = 'card-msg ' + (m.is_mine ? 'sent' : 'received');
            div.innerHTML = `
                <div class="card-badge">${badgeMap[type]} • ${escapeHtml(m.sender_name)}</div>
                <div class="card-title">${escapeHtml(titleLine)}</div>
                ${rest ? `<div class="card-body">${escapeHtml(rest)}</div>` : ''}
                <div class="msg-time">${escapeHtml(timeStr)}</div>
            `;
            return div;
        }

        const div = document.createElement('div');
        div.className = 'msg ' + (m.is_mine ? 'sent' : 'received');
        div.innerHTML = `
            <div class="msg-sender">${escapeHtml(m.is_mine ? 'You' : m.sender_name)}</div>
            <div class="msg-body">${escapeHtml(m.body)}</div>
            <div class="msg-time">${escapeHtml(timeStr)}</div>
        `;
        return div;
    }

    function renderMessages(reset = true) {
        if (reset) {
            messagesStream.innerHTML = '';
        }

        if (state.messages.length === 0) {
            messagesStream.innerHTML = `
                <div class="msg-system">
                    Start negotiating price, campus meetup location, and timing. When you both agree, click "Confirm Agreed Terms".
                </div>
            `;
            state.lastMessageId = 0;
            return;
        }

        const existingSystemEmpty = messagesStream.querySelector('.msg-system');
        if (!reset && existingSystemEmpty && state.lastMessageId === 0) {
            messagesStream.innerHTML = '';
        }

        for (const m of state.messages) {
            if (!reset && m.id <= state.lastMessageId) continue;
            messagesStream.appendChild(renderMessageNode(m));
            if (m.id > state.lastMessageId) {
                state.lastMessageId = m.id;
            }
        }
        messagesStream.scrollTop = messagesStream.scrollHeight;
    }

    function renderActiveHeaderAndDealBar() {
        const c = state.active;
        if (!c) {
            chatEmptyState.style.display = 'flex';
            activeChatContainer.style.display = 'none';
            return;
        }

        chatEmptyState.style.display = 'none';
        activeChatContainer.style.display = 'flex';

        partnerTitle.textContent = `${c.partner_name} (${c.partner_role})`;
        partnerSubtitle.textContent = `● ${c.category_name} • On-Campus Verified`;
        roleBadge.textContent = c.role === 'seller' ? 'You are Seller' : 'You are Buyer';

        const pStatus = c.product_status || 'available';
        productStatusBadge.className = 'status-pill ' + pStatus;
        productStatusBadge.textContent = getProductStatusLabel(pStatus);

        const isCompleted = c.status === 'completed';
        dealStatusBadge.className = 'status-pill ' + (isCompleted ? 'completed' : 'open');
        dealStatusBadge.textContent = isCompleted ? 'Deal Confirmed' : 'Negotiating';

        itemTitle.textContent = c.product_title;
        itemPrice.textContent = formatMoney(c.asking_price);

        termPrice.textContent = c.agreed_price !== null ? formatMoney(c.agreed_price) : 'Not set';
        termLocation.textContent = c.meetup_location ? c.meetup_location : 'Not set';
        termTime.textContent = c.meetup_time ? c.meetup_time : 'Flexible';
        termPayment.textContent = c.payment_method || 'Cash on Meetup';
        if (c.agreement_notes) {
            termNotesWrap.style.display = 'flex';
            termNotes.textContent = c.agreement_notes;
        } else {
            termNotesWrap.style.display = 'none';
            termNotes.textContent = '';
        }

        buyerConfirmPill.className = 'confirm-pill ' + (c.buyer_confirmed ? 'done' : '');
        buyerConfirmPill.textContent = c.buyer_confirmed ? '✓ Buyer confirmed' : '⏳ Buyer pending';

        sellerConfirmPill.className = 'confirm-pill ' + (c.seller_confirmed ? 'done' : '');
        sellerConfirmPill.textContent = c.seller_confirmed ? '✓ Seller confirmed' : '⏳ Seller pending';

        const iConfirmed = c.role === 'seller' ? c.seller_confirmed : c.buyer_confirmed;
        let btnHtml = '';

        if (!isCompleted) {
            quickActionsBar.style.display = 'flex';
            quickChipsBar.style.display = 'flex';
            chatForm.style.display = 'flex';
            chatEndedBanner.style.display = 'none';

            if (pStatus === 'sold') {
                btnHtml = `<span class="status-pill sold">Product already marked Sold</span>`;
            } else if (!iConfirmed) {
                btnHtml = `<button type="button" class="btn-confirm-deal" id="btnConfirmDeal">✓ Confirm Agreed Terms</button>`;
            } else {
                btnHtml = `
                    <span class="status-pill waiting">Waiting for ${escapeHtml(c.partner_role)}</span>
                    <button type="button" class="btn-undo-confirm" id="btnUndoConfirm">Undo</button>
                `;
            }
        } else {
            quickActionsBar.style.display = 'none';
            quickChipsBar.style.display = 'none';
            chatForm.style.display = 'none';
            chatEndedBanner.style.display = 'flex';

            if (c.role === 'seller') {
                if (pStatus !== 'sold') {
                    const soldBtn = `<button type="button" class="btn-mark-sold" id="btnMarkSold">✓ Confirm Product as Sold</button>`;
                    btnHtml = soldBtn;
                    endedSellerActions.innerHTML = soldBtn;
                } else {
                    const soldPill = `<span class="status-pill completed">✓ Product Marked as Sold</span> <a href="seller.php" style="font-size:12px; color:var(--sc-ink); font-weight:700; margin-left:6px;">My Listings →</a>`;
                    btnHtml = soldPill;
                    endedSellerActions.innerHTML = soldPill;
                }
            } else {
                btnHtml = pStatus === 'sold'
                    ? `<span class="status-pill completed">✓ Seller marked product Sold</span>`
                    : `<span class="status-pill completed">✓ Deal Confirmed</span>`;
                endedSellerActions.innerHTML = '';
            }
        }

        dealButtons.innerHTML = btnHtml;

        const btnConfirm = document.getElementById('btnConfirmDeal');
        if (btnConfirm) {
            btnConfirm.addEventListener('click', () => handleConfirm('confirm'));
        }
        const btnUndo = document.getElementById('btnUndoConfirm');
        if (btnUndo) {
            btnUndo.addEventListener('click', () => handleConfirm('unconfirm'));
        }
        document.querySelectorAll('#btnMarkSold').forEach(btn => {
            btn.addEventListener('click', handleMarkSold);
        });
    }

    function applyFullState(data, resetMessages = true) {
        if (data.user) state.user = data.user;
        if (data.sidebar) state.sidebar = data.sidebar;
        if ('active' in data) state.active = data.active;
        if (Array.isArray(data.messages)) {
            if (resetMessages) {
                state.messages = data.messages;
                state.lastMessageId = 0;
            } else if (data.messages.length > 0) {
                state.messages = state.messages.concat(data.messages);
            }
        }
        renderSidebar();
        renderActiveHeaderAndDealBar();
        renderMessages(resetMessages);
    }

    async function tryAutoStartFromProductDetails() {
        if (INITIAL_PRODUCT_ID > 0 || INITIAL_CONVERSATION_ID > 0) {
            return false;
        }
        const navEntry = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
        if (navEntry && navEntry.type === 'reload') {
            return false;
        }

        const referrer = document.referrer || '';
        const cameFromDetails = /product-details\.php/i.test(referrer);
        if (!cameFromDetails) {
            return false;
        }

        let refProductId = 0;
        try {
            const refUrl = new URL(referrer);
            refProductId = Number(refUrl.searchParams.get('id') || 0);
        } catch (e) {
            refProductId = 0;
        }

        let selected = null;
        try {
            selected = JSON.parse(localStorage.getItem('selectedProduct') || 'null');
        } catch (e) {
            selected = null;
        }

        if (selected && (!refProductId || Number(selected.id) === refProductId)) {
            const res = await apiPost('start_from_context', {
                product_id: selected.id || 0,
                title: selected.title || '',
                price: selected.price || 0,
                seller_name: selected.sellerName || '',
                category_name: selected.majorName || selected.major || '',
                condition: selected.condition || '',
                description: selected.description || '',
                location: selected.location || '',
                instapay: selected.instapay ? '1' : '0'
            });
            if (res) {
                applyFullState(res, true);
                return true;
            }
        } else if (refProductId > 0) {
            const res = await apiPost('start_conversation', {
                product_id: refProductId
            });
            if (res) {
                applyFullState(res, true);
                return true;
            }
        }
        return false;
    }

    async function bootstrap() {
        try {
            let started = false;
            try {
                started = await tryAutoStartFromProductDetails();
            } catch (contextErr) {
                showAlert(contextErr.message);
            }

            if (!started) {
                const data = await apiGet({
                    api: 'bootstrap',
                    conversation_id: INITIAL_CONVERSATION_ID,
                    product_id: INITIAL_PRODUCT_ID
                });
                if (!data) return;
                applyFullState(data, true);
                if (data.notice) showAlert(data.notice);
            }
            startPolling();
        } catch (err) {
            showAlert(err.message);
        }
    }

    async function selectConversation(convId) {
        if (!convId || (state.active && state.active.id === convId)) return;
        showAlert('');
        try {
            const data = await apiGet({
                api: 'conversation',
                conversation_id: convId
            });
            if (!data) return;
            applyFullState(data, true);
        } catch (err) {
            showAlert(err.message);
        }
    }

    async function handleSendText(text) {
        if (!state.active || state.busy) return;
        const body = text.trim();
        if (!body) return;
        showAlert('');
        state.busy = true;
        try {
            const data = await apiPost('send_message', {
                conversation_id: state.active.id,
                message_type: 'text',
                body
            });
            if (!data) return;
            chatInput.value = '';
            applyFullState(data, true);
        } catch (err) {
            showAlert(err.message);
        } finally {
            state.busy = false;
        }
    }

    async function handleConfirm(decision) {
        if (!state.active || state.busy) return;
        showAlert('');
        if (decision === 'confirm') {
            if (state.active.agreed_price === null || !state.active.meetup_location) {
                openTermsModal();
                showAlert('Please set the agreed price and meetup location first, then click Confirm.');
                return;
            }
        }
        state.busy = true;
        try {
            const data = await apiPost('confirm_deal', {
                conversation_id: state.active.id,
                decision
            });
            if (!data) return;
            applyFullState(data, true);
        } catch (err) {
            showAlert(err.message);
        } finally {
            state.busy = false;
        }
    }

    async function handleMarkSold() {
        if (!state.active || state.busy) return;
        if (!window.confirm('Confirm this product as SOLD? Buyers will see it is no longer available.')) {
            return;
        }
        showAlert('');
        state.busy = true;
        try {
            const data = await apiPost('mark_sold', {
                conversation_id: state.active.id
            });
            if (!data) return;
            applyFullState(data, true);
        } catch (err) {
            showAlert(err.message);
        } finally {
            state.busy = false;
        }
    }

    function openTermsModal() {
        if (!state.active) return;
        document.getElementById('inputTermsPrice').value =
            state.active.agreed_price !== null ? state.active.agreed_price : state.active.asking_price;
        document.getElementById('inputTermsLocation').value = state.active.meetup_location || '';
        document.getElementById('inputTermsTime').value = state.active.meetup_time || '';
        const paySelect = document.getElementById('inputTermsPayment');
        const payVal = state.active.payment_method || 'Cash on Meetup';
        if ([...paySelect.options].some(o => o.value === payVal)) {
            paySelect.value = payVal;
        }
        document.getElementById('inputTermsNotes').value = state.active.agreement_notes || '';
        openModal('scTermsModal');
    }

    function startPolling() {
        if (state.pollingTimer) clearInterval(state.pollingTimer);
        state.pollingTimer = setInterval(async () => {
            if (document.hidden || state.busy) return;
            try {
                const convId = state.active ? state.active.id : 0;
                const data = await apiGet({
                    api: 'poll',
                    conversation_id: convId,
                    after_id: state.lastMessageId
                });
                if (!data) return;

                const prevKey = state.active
                    ? [
                        state.active.id,
                        state.active.status,
                        state.active.buyer_confirmed,
                        state.active.seller_confirmed,
                        state.active.agreed_price,
                        state.active.meetup_location,
                        state.active.meetup_time,
                        state.active.payment_method,
                        state.active.agreement_notes,
                        state.active.product_status
                      ].join('|')
                    : '';

                state.sidebar = data.sidebar;
                renderSidebar();

                if (data.active) {
                    state.active = data.active;
                    const newKey = [
                        state.active.id,
                        state.active.status,
                        state.active.buyer_confirmed,
                        state.active.seller_confirmed,
                        state.active.agreed_price,
                        state.active.meetup_location,
                        state.active.meetup_time,
                        state.active.payment_method,
                        state.active.agreement_notes,
                        state.active.product_status
                    ].join('|');

                    if (newKey !== prevKey) {
                        renderActiveHeaderAndDealBar();
                    }
                }

                if (Array.isArray(data.messages) && data.messages.length > 0) {
                    state.messages = state.messages.concat(data.messages);
                    renderMessages(false);
                }
            } catch (err) {
                // Silent background poll failure; next poll retries automatically.
            }
        }, 2500);
    }

    // Event bindings
    chatSearchInput.addEventListener('input', () => {
        state.searchQuery = chatSearchInput.value;
        chatSearchClear.classList.toggle('visible', state.searchQuery.trim() !== '');
        renderSidebar();
    });

    chatSearchClear.addEventListener('click', () => {
        chatSearchInput.value = '';
        state.searchQuery = '';
        chatSearchClear.classList.remove('visible');
        renderSidebar();
        chatSearchInput.focus();
    });

    document.querySelectorAll('#chatStatusFilter [data-status-filter]').forEach(pill => {
        pill.addEventListener('click', () => {
            document.querySelectorAll('#chatStatusFilter [data-status-filter]').forEach(p => p.classList.remove('active'));
            pill.classList.add('active');
            state.statusFilter = pill.dataset.statusFilter || 'all';
            renderSidebar();
        });
    });

    document.querySelectorAll('.sidebar-tab').forEach(tab => {
        tab.addEventListener('click', () => {
            document.querySelectorAll('.sidebar-tab').forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            state.activeTab = tab.dataset.tab;
            renderSidebar();
        });
    });

    document.getElementById('btnMobileThreads').addEventListener('click', () => {
        chatApp.classList.toggle('mobile-show-sidebar');
    });
    document.getElementById('btnEmptyMobileThreads').addEventListener('click', () => {
        chatApp.classList.add('mobile-show-sidebar');
    });

    chatForm.addEventListener('submit', e => {
        e.preventDefault();
        handleSendText(chatInput.value);
    });

    document.querySelectorAll('.chip').forEach(chip => {
        chip.addEventListener('click', () => {
            handleSendText(chip.dataset.msg || '');
        });
    });

    document.getElementById('btnQuickOffer').addEventListener('click', () => {
        if (!state.active) return;
        document.getElementById('inputOfferPrice').value =
            state.active.agreed_price !== null ? state.active.agreed_price : state.active.asking_price;
        document.getElementById('inputOfferNote').value = '';
        openModal('scOfferModal');
    });

    document.getElementById('btnQuickMeetup').addEventListener('click', () => {
        if (!state.active) return;
        document.getElementById('inputMeetupSpot').value =
            state.active.meetup_location || 'Central Library - Ground Floor';
        document.getElementById('inputMeetupTime').value = state.active.meetup_time || '';
        openModal('scMeetupModal');
    });

    document.getElementById('btnEditTerms').addEventListener('click', openTermsModal);

    document.querySelectorAll('.preset-spot').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById('inputTermsLocation').value = btn.dataset.spot || '';
        });
    });

    document.getElementById('scTermsForm').addEventListener('submit', async e => {
        e.preventDefault();
        if (!state.active || state.busy) return;
        showAlert('');
        state.busy = true;
        try {
            const data = await apiPost('update_terms', {
                conversation_id: state.active.id,
                agreed_price: document.getElementById('inputTermsPrice').value,
                meetup_location: document.getElementById('inputTermsLocation').value,
                meetup_time: document.getElementById('inputTermsTime').value,
                payment_method: document.getElementById('inputTermsPayment').value,
                agreement_notes: document.getElementById('inputTermsNotes').value
            });
            if (!data) return;
            closeModal('scTermsModal');
            applyFullState(data, true);
        } catch (err) {
            showAlert(err.message);
        } finally {
            state.busy = false;
        }
    });

    document.getElementById('scOfferForm').addEventListener('submit', async e => {
        e.preventDefault();
        if (!state.active || state.busy) return;
        showAlert('');
        state.busy = true;
        try {
            const data = await apiPost('send_message', {
                conversation_id: state.active.id,
                message_type: 'offer',
                offer_price: document.getElementById('inputOfferPrice').value,
                note: document.getElementById('inputOfferNote').value
            });
            if (!data) return;
            closeModal('scOfferModal');
            applyFullState(data, true);
        } catch (err) {
            showAlert(err.message);
        } finally {
            state.busy = false;
        }
    });

    document.getElementById('scMeetupForm').addEventListener('submit', async e => {
        e.preventDefault();
        if (!state.active || state.busy) return;
        showAlert('');
        state.busy = true;
        try {
            const data = await apiPost('send_message', {
                conversation_id: state.active.id,
                message_type: 'meetup',
                meetup_location: document.getElementById('inputMeetupSpot').value,
                meetup_time: document.getElementById('inputMeetupTime').value
            });
            if (!data) return;
            closeModal('scMeetupModal');
            applyFullState(data, true);
        } catch (err) {
            showAlert(err.message);
        } finally {
            state.busy = false;
        }
    });

    document.querySelectorAll('[data-close-modal]').forEach(btn => {
        btn.addEventListener('click', () => closeModal(btn.dataset.closeModal));
    });
    document.querySelectorAll('.sc-modal-backdrop').forEach(backdrop => {
        backdrop.addEventListener('click', e => {
            if (e.target === backdrop) backdrop.classList.remove('open');
        });
    });

    bootstrap();
})();
</script>
<script src="assets/script.js"></script>
<?php sessionTimerMarkup(); ?>

</body>
</html>
