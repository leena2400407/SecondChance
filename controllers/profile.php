<?php

if (!defined('SECONDCHANCE_ROUTE')) {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/models/accounts.php';

require_once dirname(__DIR__) . '/includes/auth.php';
requireLogin();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$errors = [];
$user = null;
$fname = '';
$lname = '';
$phone = '';
$wishlistProducts = [];
$success = $_SESSION['profile_success'] ?? '';

unset($_SESSION['profile_success']);

$userId = (int) $_SESSION['user_id'];

try {
    require_once dirname(__DIR__) . '/includes/db.php';
    require_once dirname(__DIR__) . '/includes/wishlist.php';

    $stmt = prepareProfileLookup($conn);

    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);

    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    mysqli_stmt_close($stmt);

    if (!$user) {
        clearLoginSession();
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }

    $fname = $user['fname'];
    $lname = $user['lname'];
    $phone = $user['phone'] ?? '';

    // Get all products saved by the logged-in user
    $wishlistStmt = prepareProfileWishlist($conn);

    mysqli_stmt_bind_param($wishlistStmt, 'i', $userId);
    mysqli_stmt_execute($wishlistStmt);

    $wishlistProducts = mysqli_fetch_all(
        mysqli_stmt_get_result($wishlistStmt),
        MYSQLI_ASSOC
    );

    mysqli_stmt_close($wishlistStmt);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = formText('action');

        if (!validToken()) {
            $errors[] = 'Please refresh the page and try again.';
        } elseif ($action === 'details') {
            $fname = trim(formText('fname'));
            $lname = trim(formText('lname'));
            $phone = trim(formText('phone'));

            // Same server-side validation used by signup.
            if (!validPersonName($fname)) {
                $errors[] =
                    'First name must contain 2 to 50 characters: letters, spaces, apostrophes or hyphens.';
            }

            if (!validPersonName($lname)) {
                $errors[] =
                    'Last name must contain 2 to 50 characters: letters, spaces, apostrophes or hyphens.';
            }

            if ($phone !== '' && !validPhoneNumber($phone)) {
                $errors[] =
                    'Phone number must contain 7 to 15 digits, with an optional leading +.';
            }

            if (!$errors) {
                $phoneValue = $phone === '' ? null : $phone;

                // Email is intentionally not included in this update.
                $stmt = prepareProfileUpdate($conn);

                mysqli_stmt_bind_param(
                    $stmt,
                    'sssi',
                    $fname,
                    $lname,
                    $phoneValue,
                    $userId
                );

                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

                $_SESSION['fname'] = $fname;
                $_SESSION['full_name'] = $fname . ' ' . $lname;

                $_SESSION['profile_success'] =
                    'Your profile has been updated successfully.';

                header('Location: ' . BASE_URL . '/profile.php');
                exit;
            }
        } elseif ($action === 'password') {
            $current = formPassword('current_password');
            $new = formPassword('new_password');
            $confirm = formPassword('confirm_password');

            if (
                $current === ''
                || strlen($current) > 72
                || strpos($current, "\0") !== false
                || !is_string($user['password'])
                || !password_verify($current, $user['password'])
            ) {
                $errors[] = 'Your current password is incorrect.';
            }

            if (
                strpos($new, "\0") !== false
                || !validNewPassword($new)
            ) {
                $errors[] =
                    'Password must contain 8 to 72 bytes, including an English letter and a number.';
            }

            if ($new !== $confirm) {
                $errors[] = 'New passwords do not match.';
            }

            if (
                !$errors
                && password_verify($new, $user['password'])
            ) {
                $errors[] =
                    'Choose a password different from your current password.';
            }

            if (!$errors) {
                $newHash = password_hash($new, PASSWORD_DEFAULT);
                $oldHash = $user['password'];

                // Do not overwrite a password changed by another request.
                $stmt = preparePasswordUpdate($conn);

                mysqli_stmt_bind_param(
                    $stmt,
                    'sis',
                    $newHash,
                    $userId,
                    $oldHash
                );

                mysqli_stmt_execute($stmt);
                $changed = mysqli_stmt_affected_rows($stmt);
                mysqli_stmt_close($stmt);

                if ($changed === 1) {
                    session_regenerate_id(true);
                    $_SESSION['last_activity'] = time();

                    $_SESSION['profile_success'] =
                        'Your password has been changed successfully.';

                    header('Location: ' . BASE_URL . '/profile.php');
                    exit;
                }

                $errors[] =
                    'Your account changed during this request. Please refresh and try again.';
            }
        } else {
            $errors[] = 'Invalid profile action.';
        }
    }
} catch (mysqli_sql_exception $e) {
    error_log($e->getMessage());

    $errors[] =
        'Could not load or update your profile. Please try again.';
}

$displayName = $user
    ? $user['fname'] . ' ' . $user['lname']
    : 'My Profile';

$initial = $user
    ? mb_strtoupper(
        mb_substr($user['fname'], 0, 1, 'UTF-8'),
        'UTF-8'
    )
    : '?';

require dirname(__DIR__) . '/views/profile.php';
