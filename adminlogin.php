<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();
require_once __DIR__ . '/includes/db.php';

function adminInput(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

function adminResponse(int $status, string $message): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode([
        'ok' => $status < 400,
        'message' => $message,
    ]);

    exit;
}

function adminWriteAudit(mysqli $conn, string $action, int $targetId): void
{
    $actorId = (int) $_SESSION['user_id'];

    $statement = $conn->prepare(
        'INSERT INTO admin_activity (admin_id, action, target_id)
         VALUES (?, ?, ?)'
    );

    $statement->bind_param('isi', $actorId, $action, $targetId);
    $statement->execute();
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!validToken()) {
        adminResponse(403, 'Refresh the dashboard and try again.');
    }

    $action = adminInput('action');
    $id = filter_var(adminInput('id'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);

    if (!in_array($action, ['create', 'update', 'delete'], true)) {
        adminResponse(400, 'Invalid action.');
    }

    if ($action !== 'create' && $id === false) {
        adminResponse(400, 'Invalid user ID.');
    }

    if ($action !== 'delete') {
        $fname = trim(adminInput('fname'));
        $lname = trim(adminInput('lname'));
        $email = trim(adminInput('email'));
        $phone = trim(adminInput('phone'));
        $role = adminInput('role');
        $password = adminInput('password');

        if ($fname === '' || $lname === ''
            || mb_strlen($fname) > 50 || mb_strlen($lname) > 50) {
            adminResponse(422, 'Enter both names, up to 50 characters each.');
        }

        if (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            adminResponse(422, 'Enter a valid email address.');
        }

        if ($phone !== '' && !preg_match('/^\+?[0-9]{7,15}$/D', $phone)) {
            adminResponse(422, 'Enter a valid phone number or leave it blank.');
        }

        if (!in_array($role, ['user', 'admin'], true)) {
            adminResponse(422, 'Choose a valid role.');
        }

        $hash = null;

        if ($action === 'create' || $password !== '') {
            if (strlen($password) < 8 || strlen($password) > 72
                || str_contains($password, "\0")) {
                adminResponse(422, 'Use a password between 8 and 72 bytes.');
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
        }

        $phone = $phone === '' ? null : $phone;
    }

    $inTransaction = false;

    try {
        $conn->begin_transaction();
        $inTransaction = true;

        if ($action === 'delete') {
            $statement = $conn->prepare(
                "DELETE FROM users WHERE id = ? AND role = 'user'"
            );
            $statement->bind_param('i', $id);
            $statement->execute();

            if ($statement->affected_rows !== 1) {
                $conn->rollback();
                adminResponse(409, 'This account is an administrator or no longer exists.');
            }

            adminWriteAudit($conn, 'delete_user', $id);
            $message = 'User deleted.';
            $responseStatus = 200;
        } elseif ($action === 'create') {
            $statement = $conn->prepare(
                'INSERT INTO users (fname, lname, email, phone, role, password)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $statement->bind_param(
                'ssssss', $fname, $lname, $email, $phone, $role, $hash
            );
            $statement->execute();

            $newId = (int) $conn->insert_id;
            adminWriteAudit($conn, 'create_user', $newId);
            $message = 'User added.';
            $responseStatus = 201;
        } else {
            $check = $conn->prepare(
                'SELECT id FROM users WHERE id = ? FOR UPDATE'
            );
            $check->bind_param('i', $id);
            $check->execute();
            $existing = $check->get_result()->fetch_assoc();
            $check->close();

            if (!$existing) {
                $conn->rollback();
                adminResponse(404, 'This account no longer exists.');
            }

            $statement = $conn->prepare(
                "UPDATE users
                 SET fname = ?, lname = ?, email = ?, phone = ?,
                     role = IF(role = 'admin', 'admin', ?),
                     password = COALESCE(?, password)
                 WHERE id = ?"
            );
            $statement->bind_param(
                'ssssssi', $fname, $lname, $email, $phone, $role, $hash, $id
            );
            $statement->execute();

            if ($statement->affected_rows > 0) {
                adminWriteAudit($conn, 'update_user', $id);
                $message = 'User updated.';
            } else {
                $message = 'No changes to save.';
            }

            $responseStatus = 200;
        }

        $conn->commit();
        adminResponse($responseStatus, $message);
    } catch (mysqli_sql_exception $exception) {
        if ($inTransaction) {
            $conn->rollback();
        }

        if ((int) $exception->getCode() === 1062) {
            adminResponse(409, 'That email is already in use.');
        }

        if ((int) $exception->getCode() === 1451) {
            adminResponse(409, 'This user is linked to other records and cannot be deleted.');
        }

        error_log($exception->getMessage());
        adminResponse(500, 'The database could not save this change.');
    }
}

$users = $conn->query(
    'SELECT id, fname, lname, email, phone, role, created_at
     FROM users
     ORDER BY id DESC'
)->fetch_all(MYSQLI_ASSOC);

$listings = $conn->query(
    "SELECT p.id, p.title, p.description, p.price, p.item_condition,
            p.status, p.admin_hidden, p.accepts_cash, p.created_at,
            COALESCE(c.name, 'Uncategorized') AS category,
            CONCAT(u.fname, ' ', u.lname) AS seller
     FROM products AS p
     INNER JOIN users AS u ON u.id = p.seller_id
     LEFT JOIN categories AS c ON c.id = p.category_id
     ORDER BY p.id DESC"
)->fetch_all(MYSQLI_ASSOC);

$adminData = json_encode(
    [
        'users' => $users,
        'listings' => $listings,
        'csrfToken' => $_SESSION['csrf_token'],
    ],
    JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Dashboard | Second Chance</title>

    <link rel="stylesheet" href="assets/index.css">
    <link rel="stylesheet" href="assets/admin.css">

    <script id="adminData" type="application/json"><?= $adminData ?></script>
    <script src="assets/admin.js" defer></script>

    <style>
        .admin-user-form {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1rem;
        }

        .admin-user-form label {
            display: grid;
            gap: .35rem;
        }

        .admin-user-form input,
        .admin-user-form select {
            width: 100%;
            padding: .65rem;
            border: 1px solid #c8cad4;
            border-radius: .5rem;
            font: inherit;
        }

        .admin-user-form .full-width {
            grid-column: 1 / -1;
            margin: 0;
        }

        .admin-form-error {
            color: #a02136;
        }

        @media (max-width: 600px) {
            .admin-user-form {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<main class="admin-app">
    <header class="admin-heading">
        <div>
            <p class="admin-eyebrow">SECOND CHANCE ADMINISTRATION</p>
            <h1>Manage your marketplace.</h1>
            <p class="admin-subtitle">View listings and manage user accounts.</p>
        </div>

        <div class="admin-panel-actions">
            <a href="index.php" class="admin-button secondary">
                View Marketplace
            </a>
            <a href="admin-tools.php" class="admin-button secondary">
                Admin Tools
            </a>
        </div>
    </header>

    <section
        id="adminStats"
        class="admin-stats"
        aria-label="Marketplace statistics"
    ></section>

    <div class="admin-layout">
        <nav class="admin-sidebar" aria-label="Administration">
            <p class="admin-eyebrow">WORKSPACE</p>
            <button type="button" data-section="listings">All Listings</button>
            <button type="button" data-section="users">All Users</button>
        </nav>

        <section class="admin-panel" aria-labelledby="sectionHeading">
            <div class="admin-panel-heading">
                <div>
                    <h2 id="sectionHeading">All Listings</h2>
                    <p id="sectionDescription"></p>
                </div>

                <div class="admin-panel-actions">
                    <button
                        id="exportButton"
                        class="admin-button secondary"
                        type="button"
                    >
                        Export CSV
                    </button>
                    <button id="addUserButton" class="admin-button" type="button" hidden>
                        + Add User
                    </button>
                </div>
            </div>

            <div class="admin-toolbar">
                <label for="searchInput">
                    Search
                    <input id="searchInput" type="search">
                </label>
                <label id="statusControl" for="statusFilter">
                    Status
                    <select id="statusFilter">
                        <option value="">All statuses</option>
                    </select>
                </label>
            </div>

            <p id="resultCount" aria-live="polite" hidden></p>

            <div class="admin-table-wrap">
                <table class="admin-table" aria-labelledby="sectionHeading">
                    <thead id="tableHead"></thead>
                    <tbody id="tableBody"></tbody>
                </table>
            </div>

            <p id="emptyMessage" class="admin-empty" hidden>
                No matching records found.
            </p>
        </section>
    </div>

    <p id="adminNotice" class="admin-notice" role="status" hidden></p>
</main>

<dialog id="adminDialog" class="admin-dialog" aria-labelledby="dialogHeading">
    <div class="admin-dialog-heading">
        <h2 id="dialogHeading">Record Details</h2>
        <button id="closeDialog" class="admin-button secondary" type="button">
            Close
        </button>
    </div>
    <div id="dialogBody"></div>
</dialog>

<script src="assets/script.js"></script>
<?php sessionTimerMarkup(); ?>
</body>
</html>