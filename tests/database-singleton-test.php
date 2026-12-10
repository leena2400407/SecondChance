<?php
// Run normally against XAMPP MySQL, or with php -n and --stub for a unit-only test.
$stub = in_array('--stub', $argv ?? [], true);
if ($stub) {
    if (extension_loaded('mysqli')) {
        fwrite(STDERR, "Run stub mode using php -n (without mysqli).\n");
        exit(1);
    }
    define('MYSQLI_REPORT_ERROR', 1);
    define('MYSQLI_REPORT_STRICT', 2);
    class mysqli {
        public string $charset = '';
    }
    $connectCount = 0;
    function mysqli_report($flags) { return true; }
    function mysqli_connect($host, $user, $password, $database) {
        ++$GLOBALS['connectCount'];
        return new mysqli();
    }
    function mysqli_set_charset($connection, $charset) {
        $connection->charset = $charset;
        return true;
    }
} elseif (!extension_loaded('mysqli')) {
    fwrite(STDERR, "mysqli is required for the real database test. Start MySQL and use XAMPP PHP.\n");
    exit(1);
}

require dirname(__DIR__) . '/includes/db.php';

$passed = 0;
$total = 0;
function checkSingleton(bool $condition, string $label): void {
    global $passed, $total;
    ++$total;
    if ($condition) ++$passed;
    echo ($condition ? 'PASS' : 'FAIL') . ' - ' . $label . PHP_EOL;
}

$first = Database::getInstance($servername, $USERNAME, $PASSWORD, $DB);
$second = Database::getInstance($servername, $USERNAME, $PASSWORD, $DB);
checkSingleton($first === $second, 'repeated calls return the same Database instance');
checkSingleton($first->getConnection() === $second->getConnection(), 'repeated calls return the same connection');
checkSingleton($conn === $first->getConnection(), 'existing db.php connection uses the singleton');
$class = new ReflectionClass(Database::class);
checkSingleton($class->getConstructor()->isPrivate(), 'constructor is private');
$property = $class->getProperty('instance');
checkSingleton($property->isPrivate() && $property->isStatic(), 'instance is private and static');
$cloneBlocked = false;
try { $copy = clone $first; } catch (Error $e) { $cloneBlocked = true; }
checkSingleton($cloneBlocked, 'cloning is blocked');
$unserializeBlocked = false;
try { unserialize('O:8:"Database":0:{}'); } catch (LogicException $e) { $unserializeBlocked = true; }
checkSingleton($unserializeBlocked, 'unserialization is blocked');
if ($stub) {
    checkSingleton($connectCount === 1, 'connection created exactly once (stub)');
    checkSingleton($conn->charset === 'utf8mb4', 'UTF-8 charset configured (stub)');
} else {
    checkSingleton($conn->character_set_name() === 'utf8mb4', 'UTF-8 charset configured');
    checkSingleton((int) $conn->query('SELECT 1')->fetch_row()[0] === 1, 'real database responds to SELECT 1');
}
echo "$passed/$total passed (" . ($stub ? 'stubbed unit test; no live database' : 'live database test') . ")" . PHP_EOL;
exit($passed === $total ? 0 : 1);
