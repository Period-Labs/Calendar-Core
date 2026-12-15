<?php
declare(strict_types=1);

// Dependency-free PSR-4 loader so the implementation and tests run without Composer.
// Composer consumers use composer.json "autoload" instead.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Period\\CalendarCore\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
