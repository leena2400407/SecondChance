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

    <title>My Profile | Second Chance</title>

    <link rel="stylesheet" href="assets/index.css">
    <link rel="stylesheet" href="assets/profile.css">
</head>
<body>

<?php require dirname(__DIR__) . '/includes/navbar.php'; ?>

<main class="sc-profile">
    <header class="sc-profile-header">
        <span class="sc-profile-eyebrow">SECOND CHANCE ACCOUNT</span>
        <h1>My Profile</h1>
        <p class="intro">
            Manage your personal information, password, and saved products.
        </p>
    </header>

    <?php if ($success !== ''): ?>
        <div class="sc-profile-notice" role="status">
            <?= escape($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="sc-profile-notice error" role="alert">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= escape($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($user): ?>

    <div class="sc-profile-grid">

        <aside class="sc-profile-card sc-profile-summary">
            <div class="sc-profile-avatar">
                <?= escape($initial) ?>
            </div>

            <h2><?= escape($displayName) ?></h2>

            <p class="sc-profile-email">
                <?= escape($user['email']) ?>
            </p>

            <span class="sc-profile-member">
                Campus Member
            </span>

            <a class="sc-profile-button" href="seller.php">
                My Listings
            </a>

            <a class="sc-profile-button secondary-button"
               href="#wishlist">
                My Wishlist
            </a>
        </aside>

        <div class="sc-profile-main">

            <section class="sc-profile-card"
                     aria-labelledby="detailsHeading">

                <div class="sc-profile-section-heading">
                    <span class="sc-profile-section-icon">01</span>
                    <div>
                        <h2 id="detailsHeading">Personal Information</h2>
                        <p>Keep your account details up to date.</p>
                    </div>
                </div>

                <form method="post" action="profile.php">
                    <input type="hidden"
                           name="csrf_token"
                           value="<?= escape($_SESSION['csrf_token']) ?>">

                    <input type="hidden" name="action" value="details">

                    <div class="sc-profile-row">
                        <div class="field">
                            <label for="fname">First name</label>
                            <input
                                type="text"
                                id="fname"
                                name="fname"
                                value="<?= escape($fname) ?>"
                                minlength="2"
                                maxlength="50"
                                autocomplete="given-name"
                                required
                            >
                        </div>

                        <div class="field">
                            <label for="lname">Last name</label>
                            <input
                                type="text"
                                id="lname"
                                name="lname"
                                value="<?= escape($lname) ?>"
                                minlength="2"
                                maxlength="50"
                                autocomplete="family-name"
                                required
                            >
                        </div>
                    </div>

                    <div class="field">
                        <label for="email">Email address</label>

                        <input
                            type="email"
                            id="email"
                            value="<?= escape($user['email']) ?>"
                            readonly
                            aria-describedby="emailHint"
                        >

                        <small id="emailHint">
                            Your email cannot be changed from your profile.
                        </small>
                    </div>

                    <div class="field">
                        <label for="phone">Phone number (optional)</label>

                        <input
                            type="tel"
                            id="phone"
                            name="phone"
                            value="<?= escape($phone) ?>"
                            maxlength="16"
                            pattern="\+?[0-9]{7,15}"
                            autocomplete="tel"
                            aria-describedby="phoneHint"
                        >

                        <small id="phoneHint">
                            Use 7 to 15 digits, with an optional leading +.
                        </small>
                    </div>

                    <button class="sc-profile-button" type="submit">
                        Save Changes
                    </button>
                </form>
            </section>

            <section class="sc-profile-card"
                     aria-labelledby="passwordHeading">

                <div class="sc-profile-section-heading">
                    <span class="sc-profile-section-icon">02</span>
                    <div>
                        <h2 id="passwordHeading">Change Password</h2>
                        <p>Choose a secure password for your account.</p>
                    </div>
                </div>

                <form method="post" action="profile.php">
                    <input type="hidden"
                           name="csrf_token"
                           value="<?= escape($_SESSION['csrf_token']) ?>">

                    <input type="hidden" name="action" value="password">

                    <div class="field">
                        <label for="current_password">Current password</label>
                        <input
                            type="password"
                            id="current_password"
                            name="current_password"
                            maxlength="72"
                            autocomplete="current-password"
                            required
                        >
                    </div>

                    <div class="field">
                        <label for="new_password">New password</label>
                        <input
                            type="password"
                            id="new_password"
                            name="new_password"
                            maxlength="72"
                            autocomplete="new-password"
                            aria-describedby="passwordHint"
                            required
                        >

                        <small id="passwordHint">
                            Use 8 to 72 bytes, including an English letter
                            and a number.
                        </small>
                    </div>

                    <div class="field">
                        <label for="confirm_password">
                            Confirm new password
                        </label>

                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            maxlength="72"
                            autocomplete="new-password"
                            required
                        >
                    </div>

                    <button class="sc-profile-button" type="submit">
                        Change Password
                    </button>
                </form>
            </section>

        </div>
    </div>

    <section class="sc-profile-card sc-wishlist-section"
             id="wishlist"
             aria-labelledby="wishlistHeading">

        <div class="sc-profile-section-heading">
            <span class="sc-profile-section-icon">03</span>
            <div>
                <h2 id="wishlistHeading">My Wishlist</h2>
                <p>Products you have saved for later.</p>
            </div>
        </div>

<div id="wishlistGrid" class="sc-wishlist-grid"
     aria-live="polite">

    <?php if (empty($wishlistProducts)): ?>

        <div class="sc-wishlist-empty">
            <div class="sc-wishlist-empty-icon">♡</div>

            <h3>Your wishlist is empty</h3>

            <p>
                Explore the marketplace and tap the heart
                on products you want to save.
            </p>

            <a class="sc-profile-button"
               href="index.php#showcaseSection">
                Explore Products
            </a>
        </div>

    <?php else: ?>

        <?php foreach ($wishlistProducts as $product): ?>

            <article class="sc-wishlist-item">

                <?php
                wishlistButton(
                    (int) $product['id'],
                    'profile',
                    true,
                    'sc-wishlist-remove'
                );
                ?>

                <a class="sc-wishlist-product"
                   href="product-details.php?id=<?= (int) $product['id'] ?>">

                    <img
                        src="<?= escape($product['image']) ?>"
                        alt="<?= escape($product['title']) ?>"
                        loading="lazy"
                    >

                    <div class="sc-wishlist-info">

                        <span class="sc-wishlist-category">
                            <?= escape($product['category_name']) ?>
                        </span>

                        <h3>
                            <?= escape($product['title']) ?>
                        </h3>

                        <p class="sc-wishlist-price">
                            <?= number_format((float) $product['price'], 2) ?>
                            EGP
                        </p>

                        <span class="sc-wishlist-view">
                            View product →
                        </span>

                    </div>
                </a>

            </article>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

    </section>

    <?php endif; ?>
</main>

<?php sessionTimerMarkup(); ?>

<script src="assets/script.js"></script>



</body>
</html>
