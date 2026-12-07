<?php
/**
 * FASTFOOD - Backend API Entry Point (PHP Native)
 */
date_default_timezone_set('Asia/Ho_Chi_Minh');

$envPath = dirname(__DIR__) . '/config/env.php';
if (is_file($envPath)) {
    require_once $envPath;
}

// Autoload FastFood namespace (hỗ trợ cả Linux case-sensitive với thư mục lowercase)
spl_autoload_register(function ($class) {
    $prefix = 'FastFood\\';
    $baseDir = __DIR__ . '/src/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $relPath = str_replace('\\', '/', $relativeClass) . '.php';
    $file = $baseDir . $relPath;

    if (!file_exists($file)) {
        $dirPart = dirname($relPath);
        $basePart = basename($relPath);
        $lowerDirFile = $baseDir . ($dirPart !== '.' ? strtolower($dirPart) . '/' : '') . $basePart;
        if (file_exists($lowerDirFile)) {
            $file = $lowerDirFile;
        }
    }

    if (file_exists($file)) {
        require_once $file;
    }
});

use FastFood\Middlewares\ErrorHandlerMiddleware;
use FastFood\Routes\ApiRouter;

ErrorHandlerMiddleware::register();
ApiRouter::dispatch();

