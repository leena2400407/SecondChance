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

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Sign Up | Second Chance</title>

    <link rel="stylesheet" href="assets/auth.css">
    <a href="index.php" style="position: absolute; top: 20px; right: 20px; color: #4A4E69;">
        View Marketplace 
    </a>
</head>

<body>

<main class="auth-card">
    <a class="brand" href="index.php">Second Chance</a>

    <h1>Create your account</h1>

    <p class="subtitle">
        Buy, sell, and give university items a second chance.
    </p>

    <?php if (!empty($errors)): ?>
        <div class="message error" role="alert">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= escape($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form id="signupForm" method="post">
        <input
            type="hidden"
            name="csrf_token"
            value="<?= escape($_SESSION['csrf_token']) ?>"
        >

        <div class="row">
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
                name="email"
                value="<?= escape($email) ?>"
                maxlength="255"
                autocomplete="email"
                required
            >
        </div>

        <div class="field">
            <label for="phone">Phone number (optional)</label>

            <input
                type="tel"
                id="phone"
                name="phone"
                value="<?= escape($phone) ?>"
                maxlength="16"
                autocomplete="tel"
                aria-describedby="phoneHint"
            >

            <small id="phoneHint">
                Use 7 to 15 digits, with an optional leading +.
            </small>
        </div>

        <div class="field">
            <label for="password">Password</label>

            <input
                type="password"
                id="password"
                name="password"
                minlength="8"
                maxlength="72"
                autocomplete="new-password"
                aria-describedby="passwordHint"
                required
            >

            <small id="passwordHint">
                Use at least 8 characters,add numbers and characters.
            </small>
        </div>

        <div class="field">
            <label for="confirm_password">Confirm password</label>

            <input
                type="password"
                id="confirm_password"
                name="confirm_password"
                minlength="8"
                maxlength="72"
                autocomplete="new-password"
                required
            >
        </div>

        <button type="submit">Create Account</button>
    </form>

    <p class="bottom-text">
        Already have an account?
        <a href="login.php">Log in</a>
    </p>
</main>

<script>
(() => {
    const form = document.getElementById('signupForm');
    const fields = form.elements;

    const namePattern = /^\p{L}[\p{L}\p{M} '\u2019-]*$/u;
    const phonePattern = /^\+?[0-9]{7,15}$/;

    function validateSignup() {
        [
            'fname',
            'lname',
            'email',
            'phone',
            'password',
            'confirm_password'
        ].forEach(name => {
            fields[name].setCustomValidity('');
        });

        // Validate names after removing surrounding spaces.
        ['fname', 'lname'].forEach(name => {
            const value = fields[name].value.trim();
            const length = [...value].length;

            if (
                length < 2
                || length > 50
                || !namePattern.test(value)
            ) {
                fields[name].setCustomValidity(
                    'Use 2 to 50 characters: letters, spaces, '
                    + 'apostrophes or hyphens.'
                );
            }
        });

        // HTML type="email" checks the email format.
        // PHP checks it again on the server.
        const email = fields.email.value.trim();

        if (new TextEncoder().encode(email).length > 255) {
            fields.email.setCustomValidity(
                'Email must not exceed 255 bytes.'
            );
        }

        const phone = fields.phone.value.trim();

        if (phone !== '' && !phonePattern.test(phone)) {
            fields.phone.setCustomValidity(
                'Use 7 to 15 digits, with an optional leading +.'
            );
        }

        // Match PHP's UTF-8 byte limit.
        const password = fields.password.value;
        const passwordBytes =
            new TextEncoder().encode(password).length;

        if (
            passwordBytes < 8
            || passwordBytes > 72
            || !/[a-zA-Z]/.test(password)
            || !/[0-9]/.test(password)
        ) {
            fields.password.setCustomValidity(
                'Use 8 to 72 bytes, including an English '
                + 'letter and a number.'
            );
        }

        if (password !== fields.confirm_password.value) {
            fields.confirm_password.setCustomValidity(
                'Passwords do not match.'
            );
        }
    }

    form.addEventListener('input', validateSignup);

    form.addEventListener('submit', event => {
        validateSignup();

        if (!form.reportValidity()) {
            event.preventDefault();
        }
    });
})();
</script>

</body>
</html>
