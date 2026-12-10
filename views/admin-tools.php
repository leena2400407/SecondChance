<?php
if (!defined('SECONDCHANCE_ROUTE')) {
    http_response_code(404);
    exit;
}
?>
<?php
function toolsFields(string $action, int $id = 0): void
{
    ?>
    <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>">
    <input type="hidden" name="action" value="<?= escape($action) ?>">
    <input type="hidden" name="id" value="<?= $id ?>">
    <?php
}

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

        .admin-tools input:not([type="hidden"]) {
            box-sizing: border-box;
            width: 100%;
            padding: .65rem .8rem;
            border: 1px solid #cfced8;
            border-radius: .6rem;
            background: #fff;
            color: inherit;
            font: inherit;
        }

        .admin-tools :is(input, button, a):focus-visible {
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
<?php require dirname(__DIR__) . '/includes/navbar.php'; ?>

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
</main>

<?php sessionTimerMarkup(); ?>
</body>
</html>