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
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = formText('email');
    $password = formPassword('password');

    if (!validToken()) {
        $errors[] = 'Please refresh the page and try again.';
    }

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($email) > 255
        || $password === ''
        || strlen($password) > 72
    ) {
        $errors[] = 'Please enter your email and password correctly.';
    }

    if (empty($errors)) {
        try {
            require_once dirname(__DIR__) . '/includes/db.php';
            $stmt = prepareLoginLookup($conn);

            mysqli_stmt_bind_param($stmt, 's', $email);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $user = mysqli_fetch_assoc($result);

            mysqli_stmt_close($stmt);

            if (
                $user
                && password_verify($password, $user['password'])
            ) {
                session_regenerate_id(true);
                $_SESSION['last_activity'] = time();

                $_SESSION['user_id'] = $user['id'];
                $_SESSION['fname'] = $user['fname'];
                $_SESSION['email'] = $email;
                $_SESSION['full_name'] =
                    $user['fname'] . ' ' . $user['lname'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['csrf_token'] =
                    bin2hex(random_bytes(32));

                header(
                    'Location: ' .
                    (isAdmin() ? 'adminlogin.php' : 'index.php')
                );
                exit;
            } else {
                $errors[] = 'Incorrect email or password.';
            }
        } catch (mysqli_sql_exception $e) {
            error_log($e->getMessage());
            $errors[] = 'Could not log in. Please try again.';
        }
    }
}

require dirname(__DIR__) . '/views/login.php';
