<?php

declare(strict_types=1);

// Loads the SDK without Composer. With Composer, require vendor/autoload.php instead.
// The class Olostep\Name is in src/Name.php and loads on its first use.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Olostep\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $name = substr($class, strlen($prefix));
    if ($name === '' || str_contains($name, '\\')) {
        return;
    }
    $file = __DIR__ . '/src/' . $name . '.php';
    if (is_file($file)) {
        require $file;
    }
});
