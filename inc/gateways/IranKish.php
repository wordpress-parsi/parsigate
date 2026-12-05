<?php

namespace ParsiGate\gateways;

if (!defined('ABSPATH')) exit;

class IranKish extends Base
{

    public function pay(array $args = []): array
    {
        // The v3 API expects authenticationEnvelope alongside request, not inside it.
        try {
            $amount = (string) ($args['amount'] ?? '');
            $terminal = trim((string) ($args['terminalId'] ?? ''));
            $password = trim((string) ($args['password'] ?? ''));
            $acceptor = trim((string) ($args['acceptorId'] ?? ''));
            if ($acceptor === '') {
                throw new \RuntimeException(__('IranKish acceptor ID is missing.', 'parsigate'));
            }
            $envelope = $this->key($args['pub_key'] ?? '', $terminal, $password, $amount);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage());
        } catch (\Throwable $e) {
            return $this->error(__('Unable to generate the IranKish authentication envelope. Check the gateway settings and OpenSSL.', 'parsigate'));
        }

        $body = [
            'request' => [
                'acceptorId' => $acceptor,
                'amount' => (int) $amount,
                'billInfo' => $args['billInfo'] ?? null,
                'requestId' => $args['requestId'],
                'paymentId' => (string) $args['paymentId'],
                'requestTimestamp' => (int) $args['requestTimestamp'],
                'revertUri' => $args['revertUri'],
                'terminalId' => $terminal,
                'transactionType' => $args['transactionType'],
            ],
            'authenticationEnvelope' => $envelope,
        ];

        $url = 'https://ikc.shaparak.ir/api/v3/tokenization/make';
        $result = $this->post_json($url, $body);
        if (!$result['ok']) {
            return $this->error($result['message'], $result['log'], $result['code']);
        }
        $json = $result['json'];
        if (self::is_success_code($json['responseCode'])) {
            $token = $json['result']['token'] ?? null;
            if (!is_string($token) || trim($token) === '') {
                return $this->error(__('IranKish returned a successful response without a payment token.', 'parsigate'), $result['log'], $result['code']);
            }
            return $this->success([
                'authority' => $token,
                'redirect' => [
                    'with_post' => true,
                    'url' => 'https://ikc.shaparak.ir/iuiv3/IPG/Index/',
                    'inputs' => ['tokenIdentity' => $token],
                ],
            ], $result['log'], $result['code']);
        }
        return $this->error($this->bank_error_message($json), $result['log'], $result['code']);
    }

    public function verify(array $args = []): array
    {
        if (!self::is_success_code($args['responseCode'] ?? null)) {
            return $this->error($this->bank_error_message($args));
        }
        $body = [];
        foreach (['terminalId', 'retrievalReferenceNumber', 'systemTraceAuditNumber', 'tokenIdentity'] as $field) {
            if (!isset($args[$field]) || !is_scalar($args[$field]) || trim((string) $args[$field]) === '') {
                return $this->error(__('The IranKish callback is missing required payment confirmation parameters.', 'parsigate'));
            }
            $body[$field] = trim((string) $args[$field]);
        }
        $url = 'https://ikc.shaparak.ir/api/v3/confirmation/purchase';
        $result = $this->post_json($url, $body);
        if (!$result['ok']) {
            return $this->error($result['message'], $result['log'], $result['code']);
        }
        if (self::is_success_code($result['json']['responseCode'])) {
            return $this->success(['transaction_id' => $body['retrievalReferenceNumber']], $result['log'], $result['code']);
        }
        return $this->error($this->bank_error_message($result['json']), $result['log'], $result['code']);
    }

    private static function is_success_code($code): bool
    {
        return in_array($code, [0, '0', '00'], true);
    }

    private function bank_error_message(array $response): string
    {
        $code = $response['responseCode'] ?? null;
        if (!self::is_valid_code($code)) {
            return __('The IranKish response code is missing or invalid.', 'parsigate');
        }
        $message = $this->get_error_message($code);
        if (isset($response['description']) && is_string($response['description']) && $response['description'] !== '') {
            $message .= ' (' . sanitize_text_field($response['description']) . ')';
        }
        return $message;
    }

    private static function is_valid_code($code): bool
    {
        return is_int($code) || (is_string($code) && preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $code));
    }

    private function post_json(string $url, array $body): array
    {
        $headers = ['Content-Type' => 'application/json'];
        // Keep the request authentication envelope out of logs; Log redacts sensitive response fields.
        $log_body = $body;
        foreach (['authenticationEnvelope', 'tokenIdentity'] as $field) {
            if (isset($log_body[$field])) {
                $log_body[$field] = '[redacted]';
            }
        }
        $log = ['url' => $url, 'body' => $log_body, 'response' => [], 'header' => $headers];
        $encoded = wp_json_encode($body);
        if (!is_string($encoded)) {
            return ['ok' => false, 'message' => __('Unable to encode the IranKish request.', 'parsigate'), 'log' => $log, 'code' => 0];
        }
        $response = wp_remote_post($url, [
            'body' => $encoded,
            'timeout' => 30,
            'redirection' => 0,
            'blocking' => true,
            'sslverify' => true,
            'headers' => $headers,
        ]);
        if (is_wp_error($response)) {
            $log['response'] = ['transport_error' => $response->get_error_code()];
            return ['ok' => false, 'message' => __('Unable to connect to IranKish. Check the server connection to the bank.', 'parsigate'), 'log' => $log, 'code' => 0];
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        $json = json_decode(wp_remote_retrieve_body($response), true);
        $response_code = is_array($json) ? ($json['responseCode'] ?? null) : null;
        $valid_code = self::is_valid_code($response_code);
        // Preserve the decoded bank response for diagnostics. Sensitive fields are redacted by Log.
        $log['response'] = is_array($json) ? $json : ['responseCode' => null];
        if ($code < 200 || $code >= 300) {
            // translators: %d: HTTP status code.
            $message = sprintf(__('IranKish communication error (HTTP %d).', 'parsigate'), $code);
            if ($valid_code && !self::is_success_code($response_code)) {
                $message .= ' ' . $this->get_error_message($response_code);
            }
            return ['ok' => false, 'message' => $message, 'log' => $log, 'code' => $code];
        }
        if (!$valid_code) {
            return ['ok' => false, 'message' => __('Invalid IranKish response: the response code is missing or invalid.', 'parsigate'), 'log' => $log, 'code' => $code];
        }
        return ['ok' => true, 'json' => $json, 'log' => $log, 'code' => $code];
    }

    public static function normalize_public_key($public_key): string
    {
        if (!is_string($public_key)) {
            throw new \RuntimeException(__('The IranKish public key is invalid.', 'parsigate'));
        }
        $key = trim($public_key);
        $key = preg_replace('/^\xEF\xBB\xBF/', '', $key);
        $key = trim(str_replace(['\\r\\n', '\\n', '\\r'], "\n", $key));
        // Accept a full PEM (including flattened PEM from the old text field) or bare Base64.
        if (preg_match('/^-----BEGIN PUBLIC KEY-----\s*(.*?)\s*-----END PUBLIC KEY-----$/sD', $key, $matches)) {
            $key = $matches[1];
        }
        $key = preg_replace('/\s+/', '', $key);
        if ($key === '' || !preg_match('/^[A-Za-z0-9+\/]+={0,2}$/D', $key) || base64_decode($key, true) === false) {
            throw new \RuntimeException(__('Invalid IranKish public key format. Enter the complete public key provided by the bank.', 'parsigate'));
        }
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split($key, 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    public function key($pub_key, $terminalID, $password, $amount): array
    {
        if (!function_exists('openssl_pkey_get_public') || !function_exists('openssl_public_encrypt') || !function_exists('openssl_encrypt')) {
            throw new \RuntimeException(__('The PHP OpenSSL extension is not available on the server.', 'parsigate'));
        }
        $terminalID = trim((string) $terminalID);
        $password = trim((string) $password);
        $amount = (string) $amount;
        if ($terminalID === '' || $password === '' || !ctype_xdigit($terminalID) || !ctype_xdigit($password)) {
            throw new \RuntimeException(__('The IranKish terminal ID or password is missing or has an invalid hexadecimal format.', 'parsigate'));
        }
        if (!preg_match('/^[0-9]{1,12}$/D', $amount) || ltrim($amount, '0') === '') {
            throw new \RuntimeException(__('The IranKish payment amount is invalid.', 'parsigate'));
        }
        $hex = $terminalID . $password . str_pad($amount, 12, '0', STR_PAD_LEFT) . '00';
        if (strlen($hex) % 2 !== 0) {
            throw new \RuntimeException(__('Invalid IranKish encryption data length. Check the terminal ID and password.', 'parsigate'));
        }
        $pem = self::normalize_public_key($pub_key);
        $public_key = @openssl_pkey_get_public($pem);
        if ($public_key === false) {
            throw new \RuntimeException(__('OpenSSL could not read the IranKish public key.', 'parsigate'));
        }
        $details = openssl_pkey_get_details($public_key);
        if (!$details || $details['type'] !== OPENSSL_KEYTYPE_RSA) {
            throw new \RuntimeException(__('The IranKish public key must be an RSA key.', 'parsigate'));
        }
        // Retain the original Iran Kish protocol: hex data, AES-128-CBC, SHA-256, RSA PKCS#1 v1.5.
        $data = hex2bin($hex);
        $cipher = 'AES-128-CBC';
        $AESSecretKey = random_bytes(16);
        $iv = random_bytes(openssl_cipher_iv_length($cipher));
        $ciphertext_raw = openssl_encrypt($data, $cipher, $AESSecretKey, OPENSSL_RAW_DATA, $iv);
        if ($ciphertext_raw === false) {
            throw new \RuntimeException(__('IranKish AES encryption failed.', 'parsigate'));
        }
        $hmac = hash('sha256', $ciphertext_raw, true);
        $crypttext = '';
        if (!@openssl_public_encrypt($AESSecretKey . $hmac, $crypttext, $public_key, OPENSSL_PKCS1_PADDING) || $crypttext === '') {
            throw new \RuntimeException(__('IranKish RSA encryption failed. Check the public key.', 'parsigate'));
        }
        return ['data' => bin2hex($crypttext), 'iv' => bin2hex($iv)];
    }

    public function get_error_message($resCode): string
    {
        $messages = [
            5 => 'از انجام تراکنش صرف نظر شد',
            17 => 'از انجام تراکنش صرف نظر شد',
            3 => 'پذیرنده فروشگاهی نامعتبر است',
            64 => 'مبلغ تراکنش نادرست است، جمع مبالغ تقسیم وجوه برابر مبلغ کل تراکنش نمی باشد',
            94 => 'تراکنش تکراری است',
            25 => 'تراکنش اصلی یافت نشد',
            77 => 'روز مالی تراکنش نا معتبر است',
            63 => 'کد اعتبار سنجی پیام نا معتبر است',
            97 => 'کد تولید کد اعتبار سنجی نا معتبر است',
            30 => 'فرمت پیام نادرست است',
            86 => 'شتاب در حال  Off Sign است',
            55 => 'رمز کارت نادرست است',
            40 => 'عمل درخواستی پشتیبانی نمی شود',
            57 => 'انجام تراکنش مورد درخواست توسط پایانه انجام دهنده مجاز نمی باشد',
            58 => 'انجام تراکنش مورد درخواست توسط پایانه انجام دهنده مجاز نمی باشد',
            96 => 'قوانین سامانه نقض گردیده است ، خطای داخلی سامانه',
            2 => 'تراکنش قبال برگشت شده است',
            54 => 'تاریخ انقضا کارت سررسید شده است',
            62 => 'کارت محدود شده است',
            75 => 'تعداد دفعات ورود رمز اشتباه از حد مجاز فراتر رفته است',
            14 => 'اطالعات کارت صحیح نمی باشد',
            51 => 'موجودی حساب کافی نمی باشد',
            56 => 'اطالعات کارت یافت نشد',
            61 => 'مبلغ تراکنش بیش از حد مجاز است',
            65 => 'تعداد دفعات انجام تراکنش بیش از حد مجاز است',
            78 => 'کارت فعال نیست',
            79 => 'حساب متصل به کارت بسته یا دارای اشکال است',
            42 => 'کارت یا حساب مبدا در وضعیت پذیرش نمی باشد',
            31 => 'عدم تطابق کد ملی خریدار با دارنده کارت',
            98 => 'سقف استفاده از رمز دوم ایستا به پایان رسیده است',
            901 => 'درخواست نا معتبر است )Tokenization(',
            902 => 'پارامترهای اضافی درخواست نامعتبر می باشد )Tokenization(',
            903 => 'شناسه پرداخت نامعتبر می باشد )Tokenization(',
            904 => 'اطالعات مرتبط با قبض نا معتبر می باشد )Tokenization(',
            905 => 'شناسه درخواست نامعتبر می باشد )Tokenization(',
            906 => 'درخواست تاریخ گذشته است )Tokenization(',
            907 => 'آدرس بازگشت نتیجه پرداخت نامعتبر می باشد )Tokenization(',
            909 => 'پذیرنده نامعتبر می باشد)Tokenization(',
            910 => 'پارامترهای مورد انتظار پرداخت تسهیمی تامین نگردیده است)Tokenization(',
            911 => 'پارامترهای مورد انتظار پرداخت تسهیمی نا معتبر یا دارای اشکال می باشد)Tokenization(',
            912 => 'تراکنش درخواستی برای پذیرنده فعال نیست )Tokenization(',
            913 => 'تراکنش تسهیم برای پذیرنده فعال نیست )Tokenization(',
            914 => 'آدرس آی پی دریافتی درخواست نا معتبر می باشد',
            915 => 'شماره پایانه نامعتبر می باشد )Tokenization(',
            916 => 'شماره پذیرنده نا معتبر می باشد )Tokenization(',
            917 => 'نوع تراکنش اعالم شده در خواست نا معتبر می باشد )Tokenization(',
            918 => 'پذیرنده فعال نیست)Tokenization(',
            919 => 'مبالغ تسهیمی ارائه شده با توجه به قوانین حاکم بر وضعیت تسهیم پذیرنده ، نا معتبر است )Tokenization(',
            920 => 'شناسه نشانه نامعتبر می باشد',
            921 => 'شناسه نشانه نامعتبر و یا منقضی شده است',
            922 => 'نقض امنیت درخواست )Tokenization(',
            923 => 'ارسال شناسه پرداخت در تراکنش قبض مجاز نیست)Tokenization(',
            928 => 'مبلغ مبادله شده نا معتبر می باشد)Tokenization(',
            929 => 'شناسه پرداخت ارائه شده با توجه به الگوریتم متناظر نا معتبر می باشد)Tokenization(',
            930 => 'کد ملی ارائه شده نا معتبر می باشد)Tokenization('
        ];

        return __('Error Code: ', 'parsigate') . $resCode . ( ! empty( $messages[$resCode] ) ? ' (' . $messages[$resCode] . ')' : '' );
    }
}