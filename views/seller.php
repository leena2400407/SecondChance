<?php
if (!defined('SECONDCHANCE_ROUTE')) {
    http_response_code(404);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Listings | Second Chance</title>
    <link rel="stylesheet" href="assets/seller.css?v=20261018-seller2">
    <link rel="stylesheet" href="assets/index.css">
</head>
<body>
    <?php require dirname(__DIR__) . '/includes/navbar.php'; ?>

    <main class="dashboard">
        <header class="page-heading">
            <div>
                <p class="eyebrow">Your seller space</p>
                <h1>My Listings</h1>
                <p class="subtitle">Hello, <?= escape($_SESSION['fname'] ?? 'Student') ?>. Give your gear another semester.</p>
            </div>
            <a class="button" href="product-form.php">+ List an Item</a>
        </header>

        <?php if ($flash !== ''): ?>
            <p class="message success" role="status"><?= escape($flash) ?></p>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="message error" role="alert">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= escape($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php else: ?>
            <section class="stats" aria-label="Your listing totals">
                <?php foreach ($labels as $key => $label): ?>
                    <a class="stat" href="?status=<?= $key ?>">
                        <span><?= $label ?></span>
                        <strong><?= $stats[$key] ?></strong>
                    </a>
                <?php endforeach; ?>
            </section>

            <form class="filters" method="get">
                <div class="search-field">
                    <label for="search">Find a listing</label>
                    <input id="search" type="search" name="q" value="<?= escape($query) ?>" maxlength="100" placeholder="Search your products…">
                </div>
                <div>
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="">All statuses</option>
                        <?php foreach ($labels as $key => $label): ?>
                            <option value="<?= $key ?>" <?= $status === $key ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit">Search</button>
                <a class="reset" href="seller.php">Reset</a>
            </form>

            <div class="section-heading">
                <h2>Your campus collection</h2>
                <span><?= $total ?> matching listing<?= $total === 1 ? '' : 's' ?></span>
            </div>

            <?php if (!$products): ?>
                <section class="empty">
                    <span class="empty-symbol" aria-hidden="true">↗</span>
                    <h2><?= array_sum($stats) === 0 ? 'Your first listing starts here.' : 'No matching listings.' ?></h2>
                    <p><?= array_sum($stats) === 0 ? 'Have a book, calculator, or lab kit you no longer use? Give it a second chance.' : 'Try another search or reset your filters.' ?></p>
                    <a class="button" href="<?= array_sum($stats) === 0 ? 'product-form.php' : 'seller.php' ?>"><?= array_sum($stats) === 0 ? 'List your first item' : 'Show all my listings' ?></a>
                </section>
            <?php else: ?>
                <section class="products" aria-label="Your products">
                    <?php foreach ($products as $product): ?>
                        <?php $image = sellerImage($product['image']); ?>
                        <article class="product-card">
                            <a class="product-photo" href="product-details.php?id=<?= (int) $product['id'] ?>" aria-label="View <?= escape($product['title']) ?>">
                                <?php if ($image): ?>
                                    <img src="<?= escape($image) ?>" alt="<?= escape($product['title']) ?>" loading="lazy">
                                <?php else: ?>
                                    <span class="photo-placeholder">No photo</span>
                                <?php endif; ?>
                                <span class="badge <?= escape($product['status']) ?>"><?= escape($labels[$product['status']] ?? $product['status']) ?></span>
                            </a>
                            <div class="product-content">
                                <p class="category"><?= escape($product['category'] ?? 'Uncategorized') ?></p>
                                <h3><a href="product-details.php?id=<?= (int) $product['id'] ?>"><?= escape($product['title']) ?></a></h3>
                                <strong class="price"><?= number_format((float) $product['price'], 2) ?> <small>EGP</small></strong>
                                <p class="meta">Listing #<?= (int) $product['id'] ?><?php if ($product['created_at']): ?> · <?= escape(substr($product['created_at'], 0, 10)) ?><?php endif; ?></p>

                                <div class="listing-actions">
                                    <a class="button secondary" href="product-details.php?id=<?= (int) $product['id'] ?>">View details</a>
                                    <?php if ($product['status'] !== 'reserved'): ?>
                                        <a class="button secondary" href="product-form.php?id=<?= (int) $product['id'] ?>">Edit listing</a>
                                        <form method="post" action="seller.php" class="product-action"
                                              data-confirm="Permanently delete this listing?">
                                            <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <button class="secondary" type="submit">Delete listing</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php
                                    $actions = [
                                        'available' => ['hide' => 'Hide listing', 'sold' => 'Mark as Sold'],
                                        'hidden' => ['restore' => 'Make available', 'sold' => 'Mark as Sold'],
                                        'sold' => ['relist' => 'List again'],
                                        'reserved' => []
                                    ][$product['status']] ?? [];
                                    ?>
                                    <?php foreach ($actions as $action => $label): ?>
                                        <form method="post" action="seller.php" class="product-action" data-confirm="<?= escape($action === 'sold' ? 'Mark this item as sold?' : ($action === 'relist' ? 'Make this sold item available to buyers again?' : '')) ?>">
                                            <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                            <input type="hidden" name="action" value="<?= escape($action) ?>">
                                            <button class="<?= $action === 'sold' ? 'sold-button' : 'secondary' ?>" type="submit"><?= escape($label) ?></button>
                                        </form>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ($product['status'] === 'reserved'): ?>
                                    <p class="status-note">This listing is reserved. Resolve its order before changing it.</p>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>

                <nav class="pagination" aria-label="Listing pages">
                    <?php if ($page > 1): ?>
                        <a href="?<?= escape(http_build_query(['q' => $query, 'status' => $status, 'page' => $page - 1])) ?>">← Previous</a>
                    <?php endif; ?>
                    <span>Page <?= $page ?> of <?= $pages ?></span>
                    <?php if ($page < $pages): ?>
                        <a href="?<?= escape(http_build_query(['q' => $query, 'status' => $status, 'page' => $page + 1])) ?>">Next →</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </main>
<script>
document.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', event => {
        if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) event.preventDefault();
    });
});

</script>
<script src="assets/script.js"></script>
<?php sessionTimerMarkup(); ?>
</body>
</html>