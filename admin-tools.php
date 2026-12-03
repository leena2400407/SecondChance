<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$reportMode = ($_GET['mode'] ?? '') === 'report';

if (!$reportMode) {
    requireAdmin();
}

require_once __DIR__ . '/includes/db.php';

$userId = (int) $_SESSION['user_id'];
$productId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

$error = '';
$notice = $_SESSION['admin_tools_notice'] ?? '';
unset($_SESSION['admin_tools_notice']);

function toolsQuery(
    mysqli $conn,
    string $sql,
    string $types,
    array $values
): mysqli_stmt {
    $statement = $conn->prepare($sql);
    $statement->bind_param($types, ...$values);
    $statement->execute();

    return $statement;
}

function toolsText(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function toolsFields(string $action, int $id = 0): void
{
    ?>
    <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>">
    <input type="hidden" name="action" value="<?= escape($action) ?>">
    <input type="hidden" name="id" value="<?= $id ?>">
    <?php
}

function toolsRedirect(string $path): void
{
    header('Location: ' . $path, true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $inTransaction = false;

    try {
        if (!validToken()) {
            throw new RuntimeException('Refresh the page and try again.');
        }

        if ($reportMode) {
            $reason = toolsText('reason');

            if (!$productId || $reason === '' || mb_strlen($reason) > 500) {
                throw new RuntimeException('Enter a reason of up to 500 characters.');
            }

            $statement = toolsQuery(
                $conn,
                "INSERT INTO listing_reports (product_id, reporter_id, reason)
                 SELECT id, ?, ? FROM products
                 WHERE id = ? AND seller_id <> ?
                   AND admin_hidden = 0 AND status = 'available'",
                'isii',
                [$userId, $reason, $productId, $userId]
            );

            if ($statement->affected_rows !== 1) {
                throw new RuntimeException('This listing is unavailable for reporting.');
            }

            $_SESSION['admin_tools_notice'] = 'Report submitted.';
            toolsRedirect('admin-tools.php?mode=report&id=' . $productId);
        }

        $action = toolsText('action');
        $targetId = filter_var(toolsText('id'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $name = toolsText('name');

        if (!in_array($action, [
            'hide_listing',
            'restore_listing',
            'add_category',
            'rename_category',
            'delete_category',
            'resolve_report',
        ], true)) {
            throw new RuntimeException('Invalid action.');
        }

        if ($action !== 'add_category' && !$targetId) {
            throw new RuntimeException('Invalid record ID.');
        }

        if (in_array($action, ['add_category', 'rename_category'], true)
            && ($name === '' || mb_strlen($name) > 100)) {
            throw new RuntimeException('Enter a category name of up to 100 characters.');
        }

        $conn->begin_transaction();
        $inTransaction = true;

        switch ($action) {
            case 'hide_listing':
            case 'restore_listing':
                $hidden = $action === 'hide_listing' ? 1 : 0;

                $statement = toolsQuery(
                    $conn,
                    'UPDATE products SET admin_hidden = ?
                     WHERE id = ? AND admin_hidden = ?',
                    'iii',
                    [$hidden, $targetId, 1 - $hidden]
                );
                break;

            case 'add_category':
                $statement = toolsQuery(
                    $conn,
                    'INSERT INTO categories (name) VALUES (?)',
                    's',
                    [$name]
                );
                $targetId = (int) $conn->insert_id;
                break;

            case 'rename_category':
                $statement = toolsQuery(
                    $conn,
                    'UPDATE categories SET name = ? WHERE id = ?',
                    'si',
                    [$name, $targetId]
                );
                break;

            case 'delete_category':
                $statement = toolsQuery(
                    $conn,
                    'DELETE FROM categories WHERE id = ?',
                    'i',
                    [$targetId]
                );
                break;

            case 'resolve_report':
                $statement = toolsQuery(
                    $conn,
                    "UPDATE listing_reports
                     SET status = 'resolved', resolved_at = CURRENT_TIMESTAMP
                     WHERE id = ? AND status = 'open'",
                    'i',
                    [$targetId]
                );
                break;
        }

        if ($statement->affected_rows !== 1) {
            throw new RuntimeException('No change was made. Refresh and check this record.');
        }

        toolsQuery(
            $conn,
            'INSERT INTO admin_activity (admin_id, action, target_id) VALUES (?, ?, ?)',
            'isi',
            [$userId, $action, $targetId]
        );

        $conn->commit();
        $inTransaction = false;

        if (in_array($action, ['hide_listing', 'restore_listing'], true)
            && toolsText('from_dashboard') === '1') {
            toolsRedirect('adminlogin.php');
        }

        $_SESSION['admin_tools_notice'] = 'Change saved.';
        toolsRedirect('admin-tools.php');
    } catch (mysqli_sql_exception $exception) {
        if ($inTransaction) {
            $conn->rollback();
        }

        $code = (int) $exception->getCode();

        $error = match ($code) {
            1062 => $reportMode
                ? 'You already reported this listing.'
                : 'This category name already exists.',
            1451 => 'This category still has products assigned to it.',
            default => 'The database could not save this change.',
        };

        if (!in_array($code, [1062, 1451], true)) {
            error_log($exception->getMessage());
        }
    } catch (RuntimeException $exception) {
        if ($inTransaction) {
            $conn->rollback();
        }

        $error = $exception->getMessage();
    }
}

if ($reportMode) {
    $product = $productId ? toolsQuery(
        $conn,
        "SELECT title FROM products
         WHERE id = ? AND seller_id <> ?
           AND admin_hidden = 0 AND status = 'available'",
        'ii',
        [$productId, $userId]
    )->get_result()->fetch_assoc() : null;

    $backUrl = $productId
        ? 'product-details.php?id=' . $productId
        : 'index.php';
    $backLabel = $productId ? 'Back to Listing' : 'Back to Marketplace';
} else {
    $categories = $conn->query(
        'SELECT id, name FROM categories ORDER BY name'
    )->fetch_all(MYSQLI_ASSOC);

    $reports = $conn->query(
        "SELECT r.id, r.product_id, r.reason, r.status, r.created_at,
                p.title, p.admin_hidden
         FROM listing_reports AS r
         JOIN products AS p ON p.id = r.product_id
         ORDER BY FIELD(r.status, 'open', 'resolved'), r.id DESC"
    )->fetch_all(MYSQLI_ASSOC);

    $activity = $conn->query(
        "SELECT a.admin_id, a.action, a.target_id, a.created_at,
                CONCAT(u.fname, ' ', u.lname) AS admin_name
         FROM admin_activity AS a
         LEFT JOIN users AS u ON u.id = a.admin_id
         ORDER BY a.id DESC
         LIMIT 100"
    )->fetch_all(MYSQLI_ASSOC);

    $backUrl = 'adminlogin.php';
    $backLabel = 'Back to Dashboard';
}

$pageTitle = $reportMode ? 'Report Listing' : 'Admin Tools';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= escape($pageTitle) ?> | Second Chance</title>
    <link rel="stylesheet" href="assets/index.css">
    <link rel="stylesheet" href="assets/admin.css">

    <style>
        .admin-app.admin-tools {
            max-width: 1100px;
            margin-inline: auto;
        }

        .admin-tools .admin-heading {
            flex-wrap: wrap;
            gap: 1rem;
        }

        .admin-tools .admin-panel {
            padding: clamp(1rem, 3vw, 2rem);
            margin-bottom: 1.25rem;
        }

        .admin-tools .admin-panel > h2 {
            margin: 0 0 1rem;
        }

        .admin-tools .admin-row-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: .65rem;
        }

        .admin-tools .category-add {
            max-width: 650px;
            margin-bottom: .75rem;
        }

        .admin-tools .category-row {
            max-width: 750px;
            padding-block: .85rem;
            border-top: 1px solid #e6e5eb;
        }

        .admin-tools .category-edit {
            flex: 1 1 320px;
        }

        .admin-tools form label {
            display: grid;
            flex: 1 1 220px;
            min-width: 0;
            gap: .35rem;
            font-size: .9rem;
            font-weight: 600;
        }

        .admin-tools input:not([type="hidden"]),
        .admin-tools textarea {
            box-sizing: border-box;
            width: 100%;
            padding: .65rem .8rem;
            border: 1px solid #cfced8;
            border-radius: .6rem;
            background: #fff;
            color: inherit;
            font: inherit;
        }

        .admin-tools textarea {
            display: block;
            margin-block: .5rem .85rem;
            resize: vertical;
        }

        .admin-tools :is(input, textarea, button, a):focus-visible {
            outline: 2px solid #555776;
            outline-offset: 2px;
        }

        .admin-tools .tools-message {
            padding: .85rem 1rem;
            margin-bottom: 1rem;
            border-radius: .6rem;
            background: #e9f3eb;
            color: #25452e;
        }

        .admin-tools .tools-error {
            background: #f9e9eb;
            color: #84293a;
        }

        .admin-tools .report-card {
            padding: 1rem;
            margin-top: .75rem;
            border: 1px solid #e6e5eb;
            border-radius: .75rem;
        }

        .admin-tools .report-card h3 {
            margin: 0 0 .5rem;
        }

        .admin-tools .report-reason {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .admin-tools .tools-meta {
            margin-block: .5rem .75rem;
            color: #595c70;
            font-size: .9rem;
        }

        .admin-tools .tools-empty {
            margin: 0;
            padding: .9rem 1rem;
            border-radius: .6rem;
            background: #f6f5f8;
            color: #595c70;
        }

        .admin-tools .admin-table-wrap {
            overflow-x: auto;
        }
    </style>
</head>

<body>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<main class="admin-app admin-tools">
    <header class="admin-heading">
        <h1><?= escape($pageTitle) ?></h1>
        <a class="admin-button secondary" href="<?= escape($backUrl) ?>">
            <?= escape($backLabel) ?>
        </a>
    </header>

    <?php if ($error !== ''): ?>
        <p class="tools-message tools-error" role="alert"><?= escape($error) ?></p>
    <?php endif; ?>

    <?php if ($notice !== ''): ?>
        <p class="tools-message" role="status"><?= escape($notice) ?></p>
    <?php endif; ?>

    <?php if ($reportMode): ?>
        <section class="admin-panel">
            <?php if ($product): ?>
                <h2><?= escape($product['title']) ?></h2>

                <form method="post">
                    <?php toolsFields('report'); ?>
                    <label for="reportReason">Why are you reporting this listing?</label>
                    <textarea id="reportReason" name="reason" rows="4"
                              maxlength="500" required><?= escape(toolsText('reason')) ?></textarea>
                    <button type="submit" class="admin-button">Submit Report</button>
                </form>
            <?php else: ?>
                <p class="tools-empty">This listing is unavailable for reporting.</p>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <section class="admin-panel" aria-labelledby="categoriesHeading">
            <h2 id="categoriesHeading">Categories</h2>

            <form method="post" class="admin-row-actions category-add">
                <?php toolsFields('add_category'); ?>

                <label>
                    New category
                    <input name="name" maxlength="100" required>
                </label>

                <button type="submit" class="admin-button">Add Category</button>
            </form>

            <?php if (!$categories): ?>
                <p class="tools-empty">No categories yet.</p>
            <?php endif; ?>

            <?php foreach ($categories as $category): ?>
                <div class="admin-row-actions category-row">
                    <form method="post" class="admin-row-actions category-edit">
                        <?php toolsFields('rename_category', (int) $category['id']); ?>

                        <label>
                            Category name
                            <input
                                name="name"
                                maxlength="100"
                                required
                                value="<?= escape($category['name']) ?>"
                            >
                        </label>

                        <button type="submit" class="admin-button secondary">Rename</button>
                    </form>

                    <form method="post" onsubmit="return confirm('Delete this category?');">
                        <?php toolsFields('delete_category', (int) $category['id']); ?>
                        <button type="submit" class="admin-button danger">Delete</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="admin-panel" aria-labelledby="reportsHeading">
            <h2 id="reportsHeading">Reports Queue</h2>

            <?php if (!$reports): ?>
                <p class="tools-empty">No reports yet.</p>
            <?php endif; ?>

            <?php foreach ($reports as $report): ?>
                <article class="report-card">
                    <h3>
                        <?= escape($report['title']) ?> · #<?= (int) $report['product_id'] ?>
                    </h3>

                    <p class="report-reason"><?= escape($report['reason']) ?></p>

                    <p class="tools-meta">
                        <?= escape(ucfirst($report['status'])) ?>
                        · <?= escape($report['created_at']) ?>
                        <?php if ((int) $report['admin_hidden'] === 1): ?>
                            · Listing hidden by admin
                        <?php endif; ?>
                    </p>

                    <?php if ($report['status'] === 'open'): ?>
                        <div class="admin-row-actions">
                            <?php if ((int) $report['admin_hidden'] === 0): ?>
                                <form method="post">
                                    <?php toolsFields('hide_listing', (int) $report['product_id']); ?>
                                    <button type="submit" class="admin-button danger">
                                        Hide Listing
                                    </button>
                                </form>
                            <?php endif; ?>

                            <form method="post">
                                <?php toolsFields('resolve_report', (int) $report['id']); ?>
                                <button type="submit" class="admin-button">Mark Resolved</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>

        <section class="admin-panel" aria-labelledby="activityHeading">
            <h2 id="activityHeading">Activity History</h2>

            <?php if (!$activity): ?>
                <p class="tools-empty">No admin actions recorded yet.</p>
            <?php else: ?>
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th scope="col">When</th>
                                <th scope="col">Admin</th>
                                <th scope="col">Action</th>
                                <th scope="col">Record ID</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($activity as $entry): ?>
                                <tr>
                                    <td><?= escape($entry['created_at']) ?></td>
                                    <td><?= escape($entry['admin_name'] ?? ('#' . $entry['admin_id'])) ?></td>
                                    <td><?= escape(ucfirst(str_replace('_', ' ', $entry['action']))) ?></td>
                                    <td><?= (int) $entry['target_id'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>

<?php sessionTimerMarkup(); ?>
</body>
</html>