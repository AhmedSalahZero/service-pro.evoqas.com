<?php

// Reads database settings from the project's .env file (no Laravel needed).
// A real environment variable always wins over the .env file.

function zavero_env(): array
{
    $file = dirname(__DIR__).'/.env';
    $vars = [];

    if (is_file($file)) {
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || ! str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $vars[trim($k)] = trim(trim($v), "\"'");
        }
    }

    $get = fn (string $k, string $default = '') => getenv($k) !== false ? getenv($k) : ($vars[$k] ?? $default);

    return [
        'DB_HOST'     => $get('DB_HOST', '127.0.0.1'),
        'DB_PORT'     => $get('DB_PORT', '3306'),
        'DB_DATABASE' => $get('DB_DATABASE', ''),
        'DB_USERNAME' => $get('DB_USERNAME', 'root'),
        'DB_PASSWORD' => $get('DB_PASSWORD', ''),
    ];
}
