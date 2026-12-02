<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ParsiGate\Gateways\ZarinPal;

require_once __DIR__ . '/../../inc/gateways/ZarinPal.php';

final class ZarinPalTest extends TestCase
{
    protected function setUp(): void
    {
        set_error_handler(static function ($severity, $message, $file, $line) {
            throw new ErrorException($message, 0, $severity, $file, $line);
        }, E_WARNING);
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        unset($GLOBALS['parsigate_http_response']);
    }

    private function request(string $method, int $code, string $body, string $status = 'OK'): array
    {
        $GLOBALS['parsigate_http_response'] = [
            'response' => ['code' => $code],
            'body' => $body,
        ];
        return (new ZarinPal())->$method([
            'merchant_id' => 'test-merchant',
            'amount' => 10000,
            'callback_url' => 'https://example.test/callback',
            'Authority' => 'test-authority',
            'Status' => $status,
        ]);
    }

    public static function errorResponses(): iterable
    {
        foreach (['pay', 'verify'] as $method) {
            yield "$method-html" => [$method, 502, '<html>Bad Gateway</html>', null];
            yield "$method-missing-data" => [$method, 400, '{"errors":[]}', null];
            yield "$method-missing-message" => [$method, 400, '{"data":{"code":-1}}', null];
            yield "$method-scalar" => [$method, 200, '"unavailable"', null];
            yield "$method-string-data" => [$method, 400, '{"data":"unavailable"}', null];
            yield "$method-primary" => [$method, 400, '{"errors":{"message":"Primary"},"data":{"message":"Secondary"}}', 'Primary'];
            yield "$method-fallback" => [$method, 400, '{"errors":{"message":""},"data":{"message":"Fallback"}}', 'Fallback'];
            yield "$method-null" => [$method, 400, '{"data":{"message":null}}', null];
            yield "$method-zero" => [$method, 400, '{"data":{"message":"0"}}', '0'];
        }
    }

    #[DataProvider('errorResponses')]
    public function test_error_response(string $method, int $code, string $body, $expected): void
    {
        $result = $this->request($method, $code, $body);
        $this->assertFalse($result['success']);
        $this->assertNull($result['data']);
        $this->assertSame($expected, $result['errors']);
        $this->assertSame(is_string($expected) ? $expected : '', $result['message']);
        $this->assertSame($code, $result['status_code']);
    }

    public function test_pay_success(): void
    {
        $result = $this->request('pay', 200, '{"data":{"authority":"test-authority"}}');
        $this->assertTrue($result['success']);
        $this->assertSame('test-authority', $result['data']['authority']);
    }

    public function test_verify_success(): void
    {
        $result = $this->request('verify', 200, '{"data":{"code":100,"ref_id":"test-reference"}}');
        $this->assertTrue($result['success']);
        $this->assertSame('test-reference', $result['data']['transaction_id']);
    }

    public function test_cancelled_callback(): void
    {
        $result = $this->request('verify', 200, '{"data":{"code":100,"ref_id":"test-reference"}}', 'NOK');
        $this->assertFalse($result['success']);
        $this->assertSame([], $result['errors']);
    }
}
