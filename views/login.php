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
    <title>Login | Second Chance</title>
    <link rel="stylesheet" href="assets/auth.css">

    <a href="index.php" style="position: absolute; top: 20px; right: 20px; color: #4A4E69;">
        View Marketplace 
    </a>
</head>
<body>

<main class="auth-card">
    <a class="brand" href="index.php">Second Chance</a>

    <h1>Welcome back</h1>
    <p class="subtitle">Log in to explore, buy, and list your items.</p>

    <?php if (isset($_GET['registered'])): ?>
        <div class="message success" role="status">
            Account created successfully. You can now log in.
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="message error" role="alert">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= escape($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (($_GET['message'] ?? '') === 'logged_out'): ?>
        <div class="message success" role="status">
         You have logged out successfully.
        </div>
    <?php endif; ?>

    <?php if (
    ($_GET['message'] ?? '') === 'session_expired'
    ): ?>
    <div class="message error" role="alert">
        Your session expired after 15 minutes of inactivity.
        Please log in again.
    </div>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf_token"
               value="<?= escape($_SESSION['csrf_token']) ?>">

        <div class="field">
            <label for="email">Email address</label>
            <input type="email" id="email" name="email"
                   value="<?= escape($email) ?>"
                   maxlength="255" autocomplete="username" required>
        </div>

        <div class="field">
            <label for="password">Password</label>
            <input type="password" id="password" name="password"
                   autocomplete="current-password" required>
        </div>

        <button type="submit">Log In</button>
    </form>

    <p class="bottom-text">
        New here? <a href="signup.php">Create an account</a>
    </p>
</main>

</body>
</html>
