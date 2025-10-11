<?php

/**
 * Lightweight Stripe API helper utilities.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

if (!function_exists('kidstore_stripe_publishable_key')) {
    function kidstore_stripe_publishable_key(): string
    {
        static $cache;
        if ($cache === null) {
            $cache = trim(kidstore_env('STRIPE_PUBLISHABLE_KEY', ''));
        }

        return $cache;
    }
}

if (!function_exists('kidstore_stripe_secret_key')) {
    function kidstore_stripe_secret_key(): string
    {
        static $cache;
        if ($cache === null) {
            $cache = trim(kidstore_env('STRIPE_SECRET_KEY', ''));
        }

        return $cache;
    }
}

if (!function_exists('kidstore_stripe_currency')) {
    function kidstore_stripe_currency(): string
    {
        static $cache;
        if ($cache === null) {
            $currency = strtolower(trim(kidstore_env('STRIPE_CURRENCY', 'usd')));
            $cache = preg_match('/^[a-z]{3}$/', $currency) ? $currency : 'usd';
        }

        return $cache;
    }
}

if (!function_exists('kidstore_stripe_webhook_secret')) {
    function kidstore_stripe_webhook_secret(): string
    {
        static $cache;
        if ($cache === null) {
            $cache = trim(kidstore_env('STRIPE_WEBHOOK_SECRET', ''));
        }

        return $cache;
    }
}

if (!function_exists('kidstore_stripe_ca_bundle')) {
    function kidstore_stripe_ca_bundle(): string
    {
        static $cache;
        if ($cache === null) {
            $path = trim(kidstore_env('STRIPE_CA_BUNDLE', ''));
            if ($path !== '' && !is_readable($path)) {
                error_log('Stripe CA bundle is not readable: ' . $path);
                $path = '';
            }
            $cache = $path;
        }

        return $cache;
    }
}

if (!function_exists('kidstore_stripe_is_configured')) {
    function kidstore_stripe_is_configured(): bool
    {
        return kidstore_stripe_secret_key() !== ''
            && kidstore_stripe_publishable_key() !== '';
    }
}

if (!function_exists('kidstore_stripe_flatten_params')) {
    /**
     * Convert nested parameters to Stripe's bracketed query notation.
     *
     * @param array<string|int, mixed> $params
     * @return array<int, string>
     */
    function kidstore_stripe_flatten_params(array $params, string $prefix = ''): array
    {
        $result = [];
        foreach ($params as $key => $value) {
            $encodedKey = $prefix === ''
                ? (string) $key
                : $prefix . '[' . $key . ']';

            if (is_array($value)) {
                $result = array_merge(
                    $result,
                    kidstore_stripe_flatten_params($value, $encodedKey)
                );
                continue;
            }

            if ($value === null) {
                continue;
            }

            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }

            $result[$encodedKey] = (string) $value;
        }

        return $result;
    }
}

if (!function_exists('kidstore_stripe_api_request')) {
    /**
     * Perform a request to the Stripe API.
     *
     * @param array<string, mixed> $params
     * @throws RuntimeException when the request fails or Stripe returns an error.
     */
    function kidstore_stripe_api_request(string $method, string $path, array $params = [], array $options = []): array
    {
        $secretKey = kidstore_stripe_secret_key();
        if ($secretKey === '') {
            throw new RuntimeException('Stripe secret key is not configured.');
        }

        $method = strtoupper($method);
        $baseUrl = 'https://api.stripe.com';
        $url = $baseUrl . $path;
        $query = '';

        if ($method === 'GET' && !empty($params)) {
            $query = http_build_query(kidstore_stripe_flatten_params($params), '', '&');
            $url .= '?' . $query;
        }

        $headers = [
            'Authorization: Bearer ' . $secretKey,
            'Stripe-Version: 2023-10-16',
        ];

        if (!empty($options['idempotency_key'])) {
            $headers[] = 'Idempotency-Key: ' . $options['idempotency_key'];
        }

        $curl = curl_init();
        if ($curl === false) {
            throw new RuntimeException('Unable to initialise network connection for Stripe.');
        }

        $timeout = isset($options['timeout']) ? (int) $options['timeout'] : 30;
        $connectTimeout = isset($options['connect_timeout']) ? (int) $options['connect_timeout'] : 10;

        $curlOptions = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'KidStoreStripeClient/1.0 (+https://github.com/)',
        ];

        $caBundle = kidstore_stripe_ca_bundle();
        if ($caBundle !== '') {
            $curlOptions[CURLOPT_CAINFO] = $caBundle;
        }

        if ($method === 'POST') {
            $body = kidstore_stripe_flatten_params($params);
            $curlOptions[CURLOPT_POST] = true;
            $curlOptions[CURLOPT_POSTFIELDS] = http_build_query($body, '', '&');
        } elseif (!in_array($method, ['GET', 'HEAD'], true)) {
            $curlOptions[CURLOPT_CUSTOMREQUEST] = $method;
            if (!empty($params)) {
                $body = kidstore_stripe_flatten_params($params);
                $curlOptions[CURLOPT_POSTFIELDS] = http_build_query($body, '', '&');
            }
        }

        curl_setopt_array($curl, $curlOptions);

        $response = curl_exec($curl);
        if ($response === false) {
            $error = curl_error($curl);
            curl_close($curl);
            throw new RuntimeException('Stripe request failed: ' . ($error ?: 'unknown error'));
        }

        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Stripe returned an unexpected response.');
        }

        if ($status >= 400) {
            $message = $decoded['error']['message'] ?? 'Stripe rejected the request.';
            throw new RuntimeException((string) $message, $status);
        }

        return $decoded;
    }
}

if (!function_exists('kidstore_stripe_create_checkout_session')) {
    /**
     * Create a Stripe Checkout session.
     *
     * @param array<string, mixed> $params
     */
    function kidstore_stripe_create_checkout_session(array $params): array
    {
        return kidstore_stripe_api_request('POST', '/v1/checkout/sessions', $params);
    }
}

if (!function_exists('kidstore_stripe_retrieve_checkout_session')) {
    /**
     * Retrieve a Stripe Checkout session.
     *
     * @param array<string, mixed> $query
     */
    function kidstore_stripe_retrieve_checkout_session(string $sessionId, array $query = []): array
    {
        $path = '/v1/checkout/sessions/' . urlencode($sessionId);
        return kidstore_stripe_api_request('GET', $path, $query);
    }
}
