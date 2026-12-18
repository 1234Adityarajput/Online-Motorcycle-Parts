<?php
/**
 * Lightweight environment loader for Cloudflare D1 and Render deployment.
 * Reads real environment variables first, falling back to local .env files.
 */
if (!function_exists('load_local_env')) {
    function load_local_env() {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;

        $candidates = array(
            dirname(__DIR__) . '/.env',
            dirname(__DIR__, 2) . '/.env',
            dirname(__DIR__, 3) . '/.env',
        );

        foreach ($candidates as $envPath) {
            if (!is_file($envPath)) {
                continue;
            }
            $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines === false) {
                continue;
            }
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || strpos($line, '#') === 0) {
                    continue;
                }
                if (strpos($line, 'export ') === 0) {
                    $line = trim(substr($line, 7));
                }
                $eqPos = strpos($line, '=');
                if ($eqPos === false) {
                    continue;
                }
                $key = trim(substr($line, 0, $eqPos));
                $val = trim(substr($line, $eqPos + 1));
                if ($key === '') {
                    continue;
                }
                if (
                    (strlen($val) >= 2 && $val[0] === '"' && substr($val, -1) === '"') ||
                    (strlen($val) >= 2 && $val[0] === "'" && substr($val, -1) === "'")
                ) {
                    $val = substr($val, 1, -1);
                }
                if (getenv($key) === false && !isset($_ENV[$key]) && !isset($_SERVER[$key])) {
                    putenv($key . '=' . $val);
                    $_ENV[$key] = $val;
                    $_SERVER[$key] = $val;
                }
            }
            break;
        }
    }
}

if (!function_exists('d1_env')) {
    function d1_env($keys, $default = '') {
        load_local_env();
        if (!is_array($keys)) {
            $keys = array($keys);
        }
        foreach ($keys as $key) {
            $val = getenv($key);
            if ($val !== false && $val !== '') {
                return $val;
            }
            if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
                return $_ENV[$key];
            }
            if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
                return $_SERVER[$key];
            }
        }
        return $default;
    }
}
