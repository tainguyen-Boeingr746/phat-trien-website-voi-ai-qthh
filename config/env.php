<?php
/**
 * FASTFOOD - Lightweight .env Loader
 * Nạp biến môi trường từ file .env ở thư mục gốc dự án vào getenv(), $_ENV, $_SERVER.
 */

if (!function_exists('loadEnv')) {
    function loadEnv(string $filePath): void
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return;
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || strpos($trimmed, '=') === false) {
                continue;
            }

            [$key, $value] = explode('=', $trimmed, 2);
            $key   = trim($key);
            $value = trim($value);

            if (str_starts_with($key, 'export ')) {
                $key = trim(substr($key, 7));
            }
            if ($key === '') {
                continue;
            }

            $len = strlen($value);
            if ($len >= 2) {
                $first = $value[0];
                $last  = $value[$len - 1];
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $value = substr($value, 1, -1);
                } else {
                    $hashPos = strpos($value, ' #');
                    if ($hashPos !== false) {
                        $value = rtrim(substr($value, 0, $hashPos));
                    }
                }
            }

            if (getenv($key) === false) {
                putenv("$key=$value");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }
    }
}

loadEnv(dirname(__DIR__) . '/.env');
