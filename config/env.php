<?php
declare(strict_types=1);

/**
 * Loader sederhana untuk file .env tanpa dependensi eksternal.
 */
function load_env(string $path): void
{
    if (!is_file($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }

        $pos = strpos($trimmed, '=');
        if ($pos === false) {
            continue;
        }

        $key = trim(substr($trimmed, 0, $pos));
        $val = trim(substr($trimmed, $pos + 1));
        $val = trim($val, '"' . "'");

        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . $val);
            $_ENV[$key] = $val;
        }
    }
}

load_env(dirname(__DIR__) . '/.env');

function env_val(string $key, string $default = ''): string
{
    $v = getenv($key);
    return ($v === false || $v === '') ? $default : (string) $v;
}

function env_bool(string $key, bool $default = false): bool
{
    $raw = strtolower(env_val($key, $default ? 'true' : 'false'));
    return in_array($raw, ['1', 'true', 'yes', 'on'], true);
}
