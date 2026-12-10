<?php

if (!defined('SECONDCHANCE_ROUTE')) {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/models/accounts.php';

require_once dirname(__DIR__) . '/includes/auth.php';

if (isLoggedIn()) {
    header(
        'Location: ' .
        (isAdmin() ? 'adminlogin.php' : 'index.php')
    );
    exit;
}

$errors = [];
$fname = '';
$lname = '';
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fname = formText('fname');
    $lname = formText('lname');
    $email = formText('email');
    $phone = formText('phone');
    $password = formPassword('password');
    $confirmPassword = formPassword('confirm_password');

    // Check the form's CSRF token.
    if (!validToken()) {
        $errors[] = 'Please refresh the page and try again.';
    }

    // Validate names.
    if (!validPersonName($fname)) {
        $errors[] =
            'First name must contain 2 to 50 characters: '
            . 'letters, spaces, apostrophes or hyphens.';
    }

    if (!validPersonName($lname)) {
        $errors[] =
            'Last name must contain 2 to 50 characters: '
            . 'letters, spaces, apostrophes or hyphens.';
    }

    // Validate email.
    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($email) > 255
    ) {
        $errors[] = 'Please enter a valid email address.';
    }

    // Phone is optional, but must be valid when entered.
    if ($phone !== '' && !validPhoneNumber($phone)) {
        $errors[] =
            'Phone number must contain 7 to 15 digits, '
            . 'with an optional leading +.';
    }

    // Validate password.
    if (!validNewPassword($password)) {
        $errors[] =
            'Password must contain 8 to 72 bytes, '
            . 'including an English letter and a number.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        require_once dirname(__DIR__) . '/includes/db.php';

        try {
            // Check whether the email is already registered.
            $stmt = prepareSignupEmailLookup($conn);

            mysqli_stmt_bind_param($stmt, 's', $email);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_store_result($stmt);

            $emailExists = mysqli_stmt_num_rows($stmt) > 0;

            mysqli_stmt_close($stmt);

            if ($emailExists) {
                $errors[] = 'This email is already registered.';
            } else {
                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $phoneValue = $phone === '' ? null : $phone;

                // Users cannot select their own role.
                $role = 'user';

                $stmt = prepareAccountInsert($conn);

                mysqli_stmt_bind_param(
                    $stmt,
                    'ssssss',
                    $fname,
                    $lname,
                    $email,
                    $hashedPassword,
                    $phoneValue,
                    $role
                );

                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

                // Replace the registration token after success.
                $_SESSION['csrf_token'] =
                    bin2hex(random_bytes(32));

                header('Location: login.php?registered=1');
                exit;
            }
        } catch (mysqli_sql_exception $e) {
            if ((int) $e->getCode() === 1062) {
                $errors[] = 'This email is already registered.';
            } else {
                error_log($e->getMessage());

                $errors[] =
                    'Could not create your account. Please try again.';
            }
        }
    }
}

require dirname(__DIR__) . '/views/signup.php';
