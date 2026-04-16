<?php

declare(strict_types=1);

namespace SenLtd\CsvSort;

/**
 * Minimal PSR-4 autoloader used when vendor/autoload.php is absent.
 * Keeps the CLI runnable on a bare PHP install with zero `composer install`.
 */
final class Bootstrap
{
    public static function registerAutoloader(string $srcDir): void
    {
        $prefix = 'SenLtd\\CsvSort\\';
        $prefixLen = strlen($prefix);
        spl_autoload_register(static function (string $class) use ($srcDir, $prefix, $prefixLen): void {
            if (!str_starts_with($class, $prefix)) {
                return;
            }
            $relative = substr($class, $prefixLen);
            $relativePath = str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
            $file = $srcDir . DIRECTORY_SEPARATOR . $relativePath;
            if (is_file($file)) {
                require_once $file;
            }
        });
    }
}
