<?php
if (!function_exists('isAdmin') || !isAdmin()) {
    http_response_code(403);
    exit;
}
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
<?php require dirname(__DIR__) . '/includes/navbar.php'; ?>

<main class="admin-app">
    <header class="admin-heading">
        <div>
            <p class="admin-eyebrow">SECOND CHANCE ADMINISTRATION</p>
            <h1>Manage your marketplace.</h1>
            <p class="admin-subtitle">View listings and manage user accounts.</p>
        </div>

        <div class="admin-panel-actions">
            <a href="index.php" class="admin-button secondary">View Marketplace</a>
            <a href="admin-tools.php" class="admin-button secondary">Admin Tools</a>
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
                    <button id="exportButton" class="admin-button secondary" type="button">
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