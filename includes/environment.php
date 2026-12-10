<?php

/** Local XAMPP defaults; a private configuration opts into online hosting. */
function secondChanceConfig(): array
{
    static $config = null;
    if ($config === null) {
        $privateFile = __DIR__ . '/hosting-config.php';
        if (is_file($privateFile)) {
            // Existing deployment config files do not need a base_url entry.
            $config = require $privateFile;
            $config['base_url'] = $config['base_url'] ?? '';
        } else {
            $config = [
                'host' => 'localhost',
                'username' => 'root',
                'password' => '',
                'database' => 'sch',
                'base_url' => '/SecondChance',
            ];
        }
    }
    return $config;
}
