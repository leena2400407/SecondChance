<?php

if (!defined('SECONDCHANCE_ROUTE')) {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/models/chat.php';
require_once dirname(__DIR__) . '/models/request-validation.php';
require_once dirname(__DIR__) . '/models/listing-rules.php';

require_once dirname(__DIR__) . '/includes/auth.php';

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

if (!hasValidChatFieldTypes($_GET, ['api'], [
    'conversation_id' => 0, 'product_id' => 0, 'after_id' => 0,
]) || !hasValidChatFieldTypes($_POST, [
    'api', 'message_type', 'body', 'offer_price', 'note', 'meetup_location',
    'meetup_time', 'agreed_price', 'payment_method', 'agreement_notes', 'decision',
], ['conversation_id' => 1, 'product_id' => 1])) {
    if ($isApiRequest) {
        chatJson(['ok' => false, 'error' => 'Invalid chat request fields.'], 400);
    }
    http_response_code(400);
    exit('Invalid chat request fields.');
}

require_once dirname(__DIR__) . '/includes/db.php';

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

        if ($api === 'send_message') {
            $convId = filter_var($_POST['conversation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $messageType = (string) ($_POST['message_type'] ?? 'text');
            if (!$convId || !in_array($messageType, ['text', 'offer', 'meetup'], true)) {
                chatJson(['ok' => false, 'error' => 'Invalid message request.'], 400);
            }

            mysqli_begin_transaction($conn);
            $inTransaction = true;

            $convRows = lockChatParticipants($conn, $convId, $currentUserId);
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
                if (!isValidListingPrice($rawPrice)) {
                    throw new RuntimeException('Enter a valid offer price in EGP.');
                }
                $offerPrice = (float) $rawPrice;
                updateChatPrice($conn, $offerPrice, $convId);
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
                updateChatMeetup($conn, $location, $time, $convId);
                $termsChanged = true;
                $body = 'Meetup Proposal: ' . $location;
                if ($time !== '') {
                    $body .= "\nTime: " . $time;
                }
            }

            insertChatMessage($conn, $convId, $currentUserId, $messageType, $body);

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
            if (!isValidListingPrice($rawPrice)) {
                throw new RuntimeException('Enter a valid agreed price in EGP.');
            }
            if (mb_strlen($location) < 2 || mb_strlen($location) > 255) {
                throw new RuntimeException('Enter a meetup location (2 to 255 characters).');
            }
            if ($payment === '') {
                $payment = 'Cash on Meetup';
            } elseif (!in_array($payment, ['Cash on Meetup', 'InstaPay'], true)) {
                throw new RuntimeException('Choose a valid payment method.');
            }

            $price = (float) $rawPrice;

            mysqli_begin_transaction($conn);
            $inTransaction = true;

            $convRows = lockChatTerms($conn, $convId, $currentUserId);
            if (!$convRows) {
                throw new RuntimeException('Conversation not found.');
            }
            if ($convRows[0]['status'] === 'completed') {
                throw new RuntimeException('This deal is already confirmed and the chat has ended.');
            }

            updateChatTerms($conn, $price, $location, $time, $payment, $notes, $convId);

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

            insertChatTermsMessage($conn, $convId, $currentUserId, $summaryLines);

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

            $rows = lockDealConfirmation($conn, $convId, $currentUserId);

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
                clearDealConfirmation($conn, $col, $convId);
                insertChatSystemMessage($conn, $convId, $currentUserId, $currentUserName, $isSeller);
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
                setDealConfirmation($conn, $col, $convId);

                if ($buyerConfirmed && $sellerConfirmed) {
                    completeChatDeal($conn, $convId);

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
                    insertDealConfirmationMessage($conn, $convId, $currentUserId, $dealBody);
                } else {
                    $waitingFor = $isSeller ? 'Buyer' : 'Seller';
                    $roleLabel = $isSeller ? 'Seller' : 'Buyer';
                    insertDealPendingMessage($conn, $convId, $currentUserId, $currentUserName, $roleLabel, $waitingFor);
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

            $rows = lockListingSale($conn, $convId, $currentUserId);

            if (!$rows) {
                throw new RuntimeException('Only the seller of this product can confirm it as sold.');
            }

            $row = $rows[0];
            if ($row['status'] !== 'completed') {
                throw new RuntimeException('Both buyer and seller must confirm the deal terms first.');
            }

            if ($row['product_status'] !== 'sold') {
                markChatListingSold($conn, $row, $currentUserId);

                insertListingSoldMessage($conn, $convId, $currentUserId, $currentUserName, $row);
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

require dirname(__DIR__) . '/views/chat.php';
