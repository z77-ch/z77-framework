<?php

declare(strict_types=1);

/**
 * Minimal PSR-4 autoloader for running z77/imaging without Composer (the host test script
 * tests/engines.php, a standalone use). With Composer, vendor/autoload.php does the same.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'Z77\\Imaging\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
