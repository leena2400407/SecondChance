<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/admin-user-validation.php';
requireAdmin();

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/UserRepository.php';
require_once dirname(__DIR__) . '/includes/CreateUserCommand.php';
require_once dirname(__DIR__) . '/includes/UpdateUserCommand.php';
require_once dirname(__DIR__) . '/includes/DeleteUserCommand.php';

require_once dirname(__DIR__) . '/includes/AdminDashboardRepository.php';

$userRepository = new UserRepository($conn);
$dashboardRepository = new AdminDashboardRepository($conn);

function adminInput(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

function adminResponse(int $status, string $message): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode([
        'ok' => $status < 400,
        'message' => $message,
    ]);

    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!validToken()) {
        adminResponse(403, 'Refresh the dashboard and try again.');
    }

    $action = adminInput('action');
    $id = filter_var(adminInput('id'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);

    if (!in_array($action, ['create', 'update', 'delete'], true)) {
        adminResponse(400, 'Invalid action.');
    }

    if ($action !== 'create' && $id === false) {
        adminResponse(400, 'Invalid user ID.');
    }

    if ($action !== 'delete') {
        $fname = trim(adminInput('fname'));
        $lname = trim(adminInput('lname'));
        $email = trim(adminInput('email'));
        $phone = trim(adminInput('phone'));
        $role = adminInput('role');
        $password = adminInput('password');

        if ($fname === '' || $lname === ''
            || mb_strlen($fname) > 50 || mb_strlen($lname) > 50) {
            adminResponse(422, 'Enter both names, up to 50 characters each.');
        }

        if (!isValidAdminUserEmail($email)) {
            adminResponse(422, 'Enter a valid email address.');
        }

        if ($phone !== '' && !preg_match('/^\+?[0-9]{7,15}$/D', $phone)) {
            adminResponse(422, 'Enter a valid phone number or leave it blank.');
        }

        if (!in_array($role, ['user', 'admin'], true)) {
            adminResponse(422, 'Choose a valid role.');
        }

        $hash = null;

        if ($action === 'create' || $password !== '') {
            if (strlen($password) < 8 || strlen($password) > 72
                || str_contains($password, "\0")) {
                adminResponse(422, 'Use a password between 8 and 72 bytes.');
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
        }

        $phone = $phone === '' ? null : $phone;
    }

    $inTransaction = false;

    try {
        $conn->begin_transaction();
        $inTransaction = true;

        if ($action === 'delete') {
            $command = new DeleteUserCommand($userRepository);

            if (!$command->execute($id)) {
                $conn->rollback();
                adminResponse(
                    409,
                    'This account is an administrator or no longer exists.'
                );
            }

            $dashboardRepository->recordActivity((int) $_SESSION['user_id'], 'delete_user', $id);
            $message = 'User deleted.';
            $responseStatus = 200;
        } elseif ($action === 'create') {
            $command = new CreateUserCommand($userRepository);
            $newId = $command->execute(
                $fname,
                $lname,
                $email,
                $phone,
                $role,
                $hash
            );

            $dashboardRepository->recordActivity((int) $_SESSION['user_id'], 'create_user', $newId);
            $message = 'User added.';
            $responseStatus = 201;
        } else {
            if (!$userRepository->lockExisting($id)) {
                $conn->rollback();
                adminResponse(404, 'This account no longer exists.');
            }

            $command = new UpdateUserCommand($userRepository);
            $updated = $command->execute(
                $id,
                $fname,
                $lname,
                $email,
                $phone,
                $role,
                $hash
            );

            if ($updated) {
                $dashboardRepository->recordActivity((int) $_SESSION['user_id'], 'update_user', $id);
                $message = 'User updated.';
            } else {
                $message = 'No changes to save.';
            }

            $responseStatus = 200;
        }

        $conn->commit();
        adminResponse($responseStatus, $message);
    } catch (mysqli_sql_exception $exception) {
        if ($inTransaction) {
            $conn->rollback();
        }

        if ((int) $exception->getCode() === 1062) {
            adminResponse(409, 'That email is already in use.');
        }

        if ((int) $exception->getCode() === 1451) {
            adminResponse(
                409,
                'This user is linked to other records and cannot be deleted.'
            );
        }

        error_log($exception->getMessage());
        adminResponse(500, 'The database could not save this change.');
    }
}

$users = $userRepository->findAll();

$listings = $dashboardRepository->findListings();

$adminData = json_encode(
    [
        'users' => $users,
        'listings' => $listings,
        'csrfToken' => $_SESSION['csrf_token'],
    ],
    JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
);

require dirname(__DIR__) . '/views/admin-dashboard.php';
