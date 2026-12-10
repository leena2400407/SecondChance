<?php

if (!defined('SECONDCHANCE_ROUTE')) {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/models/admin-tools.php';

require_once dirname(__DIR__) . '/includes/auth.php';
requireAdmin();

if (($_GET['mode'] ?? '') === 'report') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/includes/db.php';

$userId = (int) $_SESSION['user_id'];

$error = '';
$notice = $_SESSION['admin_tools_notice'] ?? '';
unset($_SESSION['admin_tools_notice']);

function toolsText(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function toolsRedirect(string $path): void
{
    header('Location: ' . $path, true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $inTransaction = false;

    try {
        if (!validToken()) {
            throw new RuntimeException('Refresh the page and try again.');
        }

        $action = toolsText('action');
        $targetId = filter_var(toolsText('id'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $name = toolsText('name');

        if (!in_array($action, [
            'hide_listing',
            'restore_listing',
            'add_category',
            'rename_category',
            'delete_category',
        ], true)) {
            throw new RuntimeException('Invalid action.');
        }

        if ($action !== 'add_category' && !$targetId) {
            throw new RuntimeException('Invalid record ID.');
        }

        if (in_array($action, ['add_category', 'rename_category'], true)
            && ($name === '' || mb_strlen($name) > 100)) {
            throw new RuntimeException('Enter a category name of up to 100 characters.');
        }

        $conn->begin_transaction();
        $inTransaction = true;

        switch ($action) {
            case 'hide_listing':
            case 'restore_listing':
                $hidden = $action === 'hide_listing' ? 1 : 0;

                $statement = setAdminListingVisibility($conn, $hidden, $targetId);
                break;

            case 'add_category':
                $statement = addCategory($conn, $name);
                $targetId = (int) $conn->insert_id;
                break;

            case 'rename_category':
                $statement = renameCategory($conn, $name, $targetId);
                break;

            case 'delete_category':
                $statement = deleteCategory($conn, $targetId);
                break;

        }

        if ($statement->affected_rows !== 1) {
            throw new RuntimeException('No change was made. Refresh and check this record.');
        }

        insertAdminActivity($conn, $userId, $action, $targetId);

        $conn->commit();
        $inTransaction = false;

        if (in_array($action, ['hide_listing', 'restore_listing'], true)
            && toolsText('from_dashboard') === '1') {
            toolsRedirect('adminlogin.php');
        }

        $_SESSION['admin_tools_notice'] = 'Change saved.';
        toolsRedirect('admin-tools.php');
    } catch (mysqli_sql_exception $exception) {
        if ($inTransaction) {
            $conn->rollback();
        }

        $code = (int) $exception->getCode();

        $error = match ($code) {
            1062 => 'This category name already exists.',
            1451 => 'This category still has products assigned to it.',
            default => 'The database could not save this change.',
        };

        if (!in_array($code, [1062, 1451], true)) {
            error_log($exception->getMessage());
        }
    } catch (RuntimeException $exception) {
        if ($inTransaction) {
            $conn->rollback();
        }

        $error = $exception->getMessage();
    }
}

$categories = getModerationCategories($conn)->fetch_all(MYSQLI_ASSOC);
$activity = getAdminActivity($conn)->fetch_all(MYSQLI_ASSOC);
$backUrl = 'adminlogin.php';
$backLabel = 'Back to Dashboard';
$pageTitle = 'Admin Tools';

require dirname(__DIR__) . '/views/admin-tools.php';
