<?php

declare(strict_types=1);

namespace SenLtd\PhpinfoJson;

/**
 * PSR-4 autoloader fallback used when Composer's vendor/autoload.php is absent.
 */
final class Bootstrap
{
    public static function registerAutoloader(string $srcDir): void
    {
        $prefix = 'SenLtd\\PhpinfoJson\\';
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
