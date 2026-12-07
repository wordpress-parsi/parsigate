<?php
/**
 * IranDargah payment API driver.
 *
 * @package ParsiGate
 */

namespace ParsiGate\gateways;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * IranDargah IPG v2 payment driver.
 * Contract: https://docs.irandargah.com/ (v2.5.4).
 */
class IranDargah extends Base
{

    public const LIVE_BASE = 'https://ipg.irandargah.com';
    public const TEST_BASE = 'https://sandbox.irandargah.com';

    /**
     * Validate a rial amount without numeric coercion.
     *
     * @param mixed $value Amount supplied by the caller.
     * @param string $environment Payment environment.
     * @return int|null
     */
    public static function rial($value, string $environment): ?int
    {
        if (PHP_INT_SIZE < 8 || !in_array($environment, ['production', 'sandbox'], true)) {
            return null;
        }
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $value = (string) $value;
        if (!preg_match('/^[1-9][0-9]{0,9}$/D', $value)) {
            return null;
        }
        $amount = (int) $value;
        $max    = 'sandbox' === $environment ? 10000000 : 4000000000;
        return $amount >= 100000 && $amount <= $max ? $amount : null;
    }

    /**
     * Select the fixed API host.
     *
     * @param string $environment Payment environment.
     * @return string
     */
    public static function base_url(string $environment): string
    {
        return 'sandbox' === $environment ? self::TEST_BASE : ('production' === $environment ? self::LIVE_BASE : '');
    }

    /**
     * Validate the token shape and environment.
     *
     * @param mixed $token API token.
     * @param string $environment Payment environment.
     * @return bool
     */
    public static function valid_token($token, string $environment): bool
    {
        if (!is_string($token) || '' === self::base_url($environment)) {
            return false;
        }
        $prefix = 'sandbox' === $environment ? 'idg_test_' : 'idg_live_';
        return strlen($token) <= 256 && strpos($token, $prefix) === 0 && preg_match('/^[A-Za-z0-9_-]+$/D', $token) === 1 && strlen($token) > strlen($prefix);
    }

    /** Validate the selected terminal configuration before any request. */
    public static function valid_credentials(array $args): bool
    {
        $environment = $args['environment'] ?? null;
        $secret = $args['secret_key'] ?? '';
        $version = $args['signature_version'] ?? '2';
        return is_string($environment) && self::valid_token($args['token'] ?? null, $environment)
            && is_string($secret) && strlen($secret) <= 512 && in_array($version, ['1', '2'], true);
    }

    /** Accept only an HTTPS callback URL without credentials or a fragment. */
    public static function valid_callback($url): bool
    {
        if (!is_string($url) || strlen($url) > 500 || strpos($url, 'https://') !== 0 || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $parts = wp_parse_url($url);
        return is_array($parts) && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['fragment']);
    }

    /**
     * Validate the documented key format.
     *
     * @param mixed $key Idempotency key.
     * @return bool
     */
    public static function valid_idempotency_key($key): bool
    {
        return is_string($key) && 1 === preg_match('/^[A-Za-z0-9_-]{16,64}$/D', $key);
    }

    /**
     * Validate an authority before comparing it.
     *
     * @param mixed $authority Provider authority.
     * @return bool
     */
    public static function valid_authority($authority): bool
    {
        return is_string($authority) && preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $authority) === 1;
    }

    /**
     * Accept only the expected payment URL.
     *
     * @param mixed $url Provider payment URL.
     * @param mixed $authority Provider authority.
     * @param string $environment Payment environment.
     * @return bool
     */
    public static function valid_redirect($url, $authority, string $environment): bool
    {
        return is_string($url) && self::valid_authority($authority) && '' !== self::base_url($environment)
            && hash_equals(self::base_url($environment) . '/startpay/' . $authority, $url);
    }

    /**
     * Canonicalize query pairs for request signing.
     *
     * @param string $query Raw URL query.
     * @return string
     */
    public static function canonical_query(string $query): string
    {
        $pairs = [];
        if ('' !== $query) {
            foreach (explode('&', $query) as $pair) {
                if ('' === $pair) {
                    continue;
                }
                $parts   = explode('=', $pair, 2);
                $pairs[] = [rawurlencode(urldecode($parts[0])), rawurlencode(urldecode($parts[1] ?? ''))];
            }
        }
        usort(
            $pairs,
            static function ($a, $b) {
                return strcmp($a[0], $b[0]) ?: strcmp($a[1], $b[1]);
            }
        );
        return implode(
            '&',
            array_map(
                static function ($pair) {
                    return $pair[0] . '=' . $pair[1];
                },
                $pairs
            )
        );
    }

    /**
     * Calculate the version 2 request signature.
     *
     * @param string $secret Signing key.
     * @param string $method HTTP method.
     * @param string $path Request path.
     * @param string $query Raw query.
     * @param string $timestamp Unix timestamp.
     * @param string $nonce Unique nonce.
     * @param string $body Exact request body.
     * @return string
     */
    public static function sign_v2(string $secret, string $method, string $path, string $query, string $timestamp, string $nonce, string $body): string
    {
        return hash_hmac('sha256', implode("\n", ['IRDG-HMAC-SHA256-V2', strtoupper($method), $path, self::canonical_query($query), $timestamp, $nonce, hash('sha256', $body)]), $secret);
    }

    /**
     * Calculate the legacy request signature.
     *
     * @param string $secret Signing key.
     * @param string $endpoint Endpoint name.
     * @param string $body Exact request body.
     * @param string $timestamp Unix timestamp.
     * @return string
     */
    public static function sign_v1(string $secret, string $endpoint, string $body, string $timestamp): string
    {
        return hash_hmac('sha256', 'POST:' . $endpoint . ':' . $body . ':' . $timestamp, $secret);
    }

    /**
     * Check response signature and freshness.
     *
     * @param string $body Exact response body.
     * @param mixed $signature Response signature.
     * @param mixed $timestamp Response timestamp.
     * @param string $secret Signing key.
     * @param int $now Current Unix timestamp.
     * @return bool
     */
    public static function valid_response_signature(string $body, $signature, $timestamp, string $secret, int $now): bool
    {
        if (!is_string($signature) || !preg_match('/^[a-f0-9]{64}$/D', $signature) || !is_string($timestamp) || !preg_match('/^[0-9]{1,12}$/D', $timestamp)) {
            return false;
        }
        return abs($now - (int) $timestamp) <= 300 && hash_equals(hash_hmac('sha256', $body . ':' . $timestamp, $secret), $signature);
    }

    /**
     * Create a payment.
     *
     * @param array $args Payment arguments.
     * @return array
     */
    public function pay(array $args = []): array
    {
        $environment = $args['environment'] ?? '';
        if (!is_string($environment)) {
            return $this->invalid();
        }
        $amount   = self::rial($args['amount'] ?? null, $environment);
        $order_id = $args['order_id'] ?? null;
        $callback = $args['callback_url'] ?? null;
        $key      = $args['idempotency_key'] ?? null;
        if (null === $amount || !is_string($order_id) || !preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $order_id) || !self::valid_callback($callback) || !self::valid_idempotency_key($key)) {
            return $this->invalid();
        }

        // Minimize PII: no mobile, card, customer name, affiliate, or external tracking.
        $body = [
            'amount'        => $amount,
            'order_id'      => $order_id,
            'callback_url'  => $callback,
            'action'        => 'POST',
            'direct_verify' => false
        ];
        return $this->request('payments', $args, $body, $key);
    }

    /**
     * Verify a payment.
     *
     * @param array $args Verification arguments.
     * @return array
     */
    public function verify(array $args = []): array
    {
        $environment = $args['environment'] ?? '';
        $authority   = $args['authority'] ?? null;
        if (!is_string($environment) || !self::valid_authority($authority)) {
            return $this->invalid();
        }
        $amount = self::rial($args['amount'] ?? null, $environment);
        if (null === $amount) {
            return $this->invalid();
        }
        return $this->request(
            'verifications',
            $args,
            [
                'authority' => $authority,
                'amount'    => $amount
            ],
            ''
        );
    }

    /**
     * Return a generic validation error.
     *
     * @return array
     */
    private function invalid(): array
    {
        return $this->error(__('Invalid IranDargah payment parameters.', 'parsigate'));
    }

    /**
     * Send an API request and validate its response.
     *
     * @param string $endpoint API operation.
     * @param array $args Terminal credentials and environment.
     * @param array $body Request payload.
     * @param string $key Idempotency key, when required.
     * @return array
     */
    private function request(string $endpoint, array $args, array $body, string $key): array
    {
        $environment = $args['environment'];
        $token       = $args['token'] ?? null;
        $secret      = $args['secret_key'] ?? '';
        $version     = $args['signature_version'] ?? '2';
        if (!self::valid_credentials($args)) {
            return $this->invalid();
        }
        $url = self::base_url($environment) . '/v2/' . $endpoint;

        // The exact same JSON bytes are signed and sent.
        $raw = wp_json_encode($body);
        if (!is_string($raw) || '' === $raw) {
            return $this->invalid();
        }

        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'Accept'        => 'application/json',
            'Content-Type'  => 'application/json'
        ];
        if ('' !== $key) {
            $headers['Idempotency-Key'] = $key;
        }
        if ('' !== $secret) {
            $ts                     = (string) time();
            $headers['X-Timestamp'] = $ts;
            if ('2' === $version) {
                $nonce                          = bin2hex(random_bytes(16));
                $headers['X-Signature-Version'] = '2';
                $headers['X-Nonce']             = $nonce;
                $headers['X-Signature']         = self::sign_v2($secret, 'POST', '/v2/' . $endpoint, '', $ts, $nonce, $raw);
            } else {
                $headers['X-Signature'] = self::sign_v1($secret, $endpoint, $raw, $ts);
            }
        }

        $response = wp_remote_post(
            $url,
            [
                'body'                => $raw,
                'headers'             => $headers,
                'timeout'             => 20,
                'redirection'         => 0,
                'sslverify'           => true,
                'blocking'            => true,
                'limit_response_size' => 1048577
            ]
        );

        // Build a log-safe trace instead of returning provider-controlled content, secrets, authority or callback URLs.
        $trace = [
            'url'    => $url,
            'header' => [
                'Authorization' => '[REDACTED]',
                'Content-Type'  => 'application/json'
            ],
            'body' => [
                'amount'    => $body['amount'],
                'operation' => $endpoint
            ],
            'response' => []
        ];
        if (is_wp_error($response)) {
            return $this->error(__('IranDargah could not be reached. Payment status is unknown.', 'parsigate'), $trace, 0);
        }

        $http = (int) wp_remote_retrieve_response_code($response);
        $text = wp_remote_retrieve_body($response);
        if (!is_string($text) || strlen($text) > 1048576) {
            return $this->error(__('Invalid response from IranDargah.', 'parsigate'), $trace, $http);
        }
        $json = json_decode($text, true);
        if (!is_array($json)) {
            return $this->error(__('Invalid response from IranDargah.', 'parsigate'), $trace, $http);
        }
        $status            = $json['status_code'] ?? null;
        $trace['response'] = ['status_code' => is_int($status) ? $status : null];
        if (200 !== $http || true !== ($json['success'] ?? null)) {
            return $this->error(__('IranDargah payment request was not confirmed.', 'parsigate'), $trace, $http);
        }

        // For configured signing, require a valid signature for a positive result (stricter than provider plugin).
        if ('' !== $secret && !self::valid_response_signature($text, wp_remote_retrieve_header($response, 'x-response-signature'), wp_remote_retrieve_header($response, 'x-response-timestamp'), $secret, time())) {
            return $this->error(__('IranDargah response signature could not be verified.', 'parsigate'), $trace, $http);
        }

        $data = $json['data'] ?? null;
        if (!is_array($data)) {
            return $this->error(__('Invalid response from IranDargah.', 'parsigate'), $trace, $http);
        }
        if ('payments' === $endpoint) {
            $tx       = $data['transaction'] ?? null;
            $expected = 'sandbox' === $environment ? 100 : 200;
            if ($expected === $status && is_array($tx) && self::valid_redirect($tx['gateway_url'] ?? null, $tx['authority'] ?? null, $environment)) {
                return $this->success(
                    [
                        'authority' => $tx['authority'],
                        'redirect'  => $tx['gateway_url']
                    ],
                    $trace,
                    $http
                );
            }
        } else {
            $tx = $data['verification'] ?? null;
            if (200 === $status && is_array($tx) && self::valid_authority($tx['authority'] ?? null) && hash_equals($body['authority'], $tx['authority']) && self::rial($tx['amount'] ?? null, $environment) === $body['amount']) {
                $ref = $tx['ref_id'] ?? null;
                if ((is_string($ref) || is_int($ref)) && preg_match('/^[A-Za-z0-9_-]{1,128}$/D', (string) $ref) && '0' !== (string) $ref) {
                    return $this->success(
                        [
                            'transaction_id' => (string) $ref,
                            'paid_amount'    => $body['amount']
                        ],
                        $trace,
                        $http
                    );
                }
            }
        }
        return $this->error(__('IranDargah payment data could not be verified.', 'parsigate'), $trace, $http);
    }
}
