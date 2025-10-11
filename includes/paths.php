<?php
/**
 * URL and path helpers that keep frontend and backend links working
 * regardless of the installation directory.
 */
declare(strict_types=1);

if (!defined('KIDSTORE_APP_BASE_URI')) {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $base = '/';

    foreach (['/frontend/', '/backend/'] as $needle) {
        if ($scriptName !== '' && ($pos = strpos($scriptName, $needle)) !== false) {
            $base = substr($scriptName, 0, $pos + 1);
            break;
        }
    }

    if ($base === '' || $base[0] !== '/') {
        $base = '/' . ltrim($base, '/');
    }

    if (substr($base, -1) !== '/') {
        $base .= '/';
    }

    define('KIDSTORE_APP_BASE_URI', $base);
}

if (!function_exists('kidstore_trailing_slash')) {
    function kidstore_trailing_slash(string $path): string
    {
        return rtrim($path, '/') . '/';
    }
}

if (!function_exists('kidstore_app_base_uri')) {
    function kidstore_app_base_uri(): string
    {
        return KIDSTORE_APP_BASE_URI;
    }
}

if (!function_exists('kidstore_frontend_base_uri')) {
    function kidstore_frontend_base_uri(): string
    {
        $base = kidstore_app_base_uri();
        return kidstore_trailing_slash($base === '/' ? '/frontend' : $base . 'frontend');
    }
}

if (!function_exists('kidstore_backend_base_uri')) {
    function kidstore_backend_base_uri(): string
    {
        $base = kidstore_app_base_uri();
        return kidstore_trailing_slash($base === '/' ? '/backend' : $base . 'backend');
    }
}

if (!function_exists('kidstore_frontend_url')) {
    function kidstore_frontend_url(string $path = ''): string
    {
        $base = kidstore_frontend_base_uri();
        if ($path === '' || $path === '/') {
            return $base;
        }

        return $base . ltrim($path, '/');
    }
}

if (!function_exists('kidstore_backend_url')) {
    function kidstore_backend_url(string $path = ''): string
    {
        $base = kidstore_backend_base_uri();
        if ($path === '' || $path === '/') {
            return $base;
        }

        return $base . ltrim($path, '/');
    }
}

if (!function_exists('kidstore_detect_request_scheme')) {
    function kidstore_detect_request_scheme(): string
    {
        $forwarded = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
        if ($forwarded !== '') {
            $parts = explode(',', $forwarded);
            $candidate = strtolower(trim($parts[0]));
            if ($candidate === 'https' || $candidate === 'http') {
                return $candidate;
            }
        }

        $https = $_SERVER['HTTPS'] ?? '';
        if ($https !== '' && strtolower((string) $https) !== 'off' && $https !== '0') {
            return 'https';
        }

        return 'http';
    }
}

if (!function_exists('kidstore_detect_request_host')) {
    function kidstore_detect_request_host(): string
    {
        $candidates = [
            $_SERVER['HTTP_X_FORWARDED_HOST'] ?? '',
            $_SERVER['HTTP_HOST'] ?? '',
            $_SERVER['SERVER_NAME'] ?? '',
        ];

        foreach ($candidates as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '') {
                $parts = explode(',', $candidate);
                return trim($parts[0]);
            }
        }

        $host = 'localhost';
        $port = (string) ($_SERVER['SERVER_PORT'] ?? '');
        if ($port !== '' && !in_array($port, ['80', '443'], true)) {
            $host .= ':' . $port;
        }

        return $host;
    }
}

if (!function_exists('kidstore_app_origin')) {
    function kidstore_app_origin(): string
    {
        static $origin = null;
        if ($origin !== null) {
            return $origin;
        }

        $explicit = '';
        if (function_exists('kidstore_env')) {
            try {
                $explicit = trim((string) kidstore_env('KIDSTORE_APP_URL', ''));
            } catch (\Throwable $e) {
                $explicit = '';
            }
        }

        if ($explicit === '') {
            $explicit = trim((string) (getenv('KIDSTORE_APP_URL') ?: ''));
        }

        if ($explicit !== '') {
            $origin = rtrim($explicit, '/');
            return $origin;
        }

        $origin = kidstore_detect_request_scheme() . '://' . kidstore_detect_request_host();
        return $origin;
    }
}

if (!function_exists('kidstore_normalize_uri_path')) {
    function kidstore_normalize_uri_path(string $path): string
    {
        if ($path === '') {
            return '';
        }

        $fragment = '';
        $fragmentPos = strpos($path, '#');
        if ($fragmentPos !== false) {
            $fragment = substr($path, $fragmentPos);
            $path = substr($path, 0, $fragmentPos);
        }

        $query = '';
        $queryPos = strpos($path, '?');
        if ($queryPos !== false) {
            $query = substr($path, $queryPos);
            $path = substr($path, 0, $queryPos);
        }

        $segments = explode('/', $path);
        foreach ($segments as $index => $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            $segments[$index] = rawurlencode(rawurldecode($segment));
        }

        $normalizedPath = implode('/', $segments);
        if ($path !== '' && $path[0] === '/') {
            if ($normalizedPath === '' || $normalizedPath[0] !== '/') {
                $normalizedPath = '/' . ltrim($normalizedPath, '/');
            }
        }

        return $normalizedPath . $query . $fragment;
    }
}

if (!function_exists('kidstore_frontend_absolute_url')) {
    function kidstore_frontend_absolute_url(string $path = ''): string
    {
        if ($path !== '' && preg_match('#^https?://#i', $path) === 1) {
            return $path;
        }

        $relative = kidstore_frontend_url($path);
        return rtrim(kidstore_app_origin(), '/') . kidstore_normalize_uri_path($relative);
    }
}
