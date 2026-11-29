<?php
// Minimal PSR-4 autoloader for the bundled libraries in this folder (no Composer needed).
spl_autoload_register(function (string $class): void {
    static $map = ['Fhp\\' => __DIR__ . '/php-fints/src/', 'Psr\\Log\\' => __DIR__ . '/psr-log/src/'];
    foreach ($map as $prefix => $dir) {
        if (strncmp($class, $prefix, strlen($prefix)) !== 0) continue;
        $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) require $file;
        return;
    }
});
