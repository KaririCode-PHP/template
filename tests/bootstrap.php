<?php

declare(strict_types=1);

/*
 * Test bootstrap: prefer Composer's autoloader; fall back to a minimal
 * PSR-4 loader so the suite also runs from an unpacked archive.
 */
$composer = dirname(__DIR__) . '/vendor/autoload.php';

if (is_file($composer)) {
    require $composer;

    return;
}

spl_autoload_register(static function (string $class): void {
    $map = [
        'KaririCode\\Template\\Tests\\' => __DIR__ . '/',
        'KaririCode\\Template\\'        => dirname(__DIR__) . '/src/',
    ];

    foreach ($map as $prefix => $directory) {
        if (str_starts_with($class, $prefix)) {
            $file = $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});
