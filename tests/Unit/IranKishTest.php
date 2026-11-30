<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ParsiGate\gateways\IranKish;

require_once __DIR__ . '/../../inc/gateways/IranKish.php';

final class IranKishTest extends TestCase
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

    public static function errorCodes(): iterable
    {
        yield 'known-int' => [5, 'Error Code: 5 (از انجام تراکنش صرف نظر شد)'];
        yield 'known-string' => ['51', 'Error Code: 51 (موجودی حساب کافی نمی باشد)'];
        yield 'unknown-int' => [999, 'Error Code: 999'];
        yield 'unknown-string' => ['NEW_CODE', 'Error Code: NEW_CODE'];
    }

    #[DataProvider('errorCodes')]
    public function test_error_message($code, string $expected): void
    {
        $this->assertSame($expected, (new IranKish())->get_error_message($code));
    }

    public static function callbacks(): iterable
    {
        yield 'known-callback' => ['5', 'Error Code: 5 (از انجام تراکنش صرف نظر شد)'];
        yield 'unknown-callback' => ['999', 'Error Code: 999'];
    }

    #[DataProvider('callbacks')]
    public function test_failed_callback(string $code, string $expected): void
    {
        $result = (new IranKish())->verify(['responseCode' => $code]);
        $this->assertFalse($result['success']);
        $this->assertSame($expected, $result['message']);
        $this->assertNull($result['data']);
    }

    private function verify(array $response): array
    {
        $GLOBALS['parsigate_http_response'] = [
            'response' => ['code' => 200],
            'body' => wp_json_encode($response),
        ];
        return (new IranKish())->verify([
            'responseCode' => '00',
            'terminalId' => 'test-terminal',
            'retrievalReferenceNumber' => 'test-reference',
            'systemTraceAuditNumber' => 'test-trace',
            'tokenIdentity' => 'test-token',
        ]);
    }

    public static function verifyErrors(): iterable
    {
        yield 'known-response' => [['responseCode' => 51], 'Error Code: 51 (موجودی حساب کافی نمی باشد)'];
        yield 'unknown-response' => [
            [
                'responseCode' => 999,
                'description'  => 'Synthetic decline',
            ],
            'Error Code: 999 (Synthetic decline)',
        ];
    }

    #[DataProvider('verifyErrors')]
    public function test_verify_error(array $response, string $expected): void
    {
        $result = $this->verify($response);
        $this->assertFalse($result['success']);
        $this->assertSame($expected, $result['message']);
        $this->assertNull($result['data']);
        $this->assertSame(200, $result['status_code']);
    }

    public function test_verify_success(): void
    {
        $result = $this->verify(['responseCode' => '00']);
        $this->assertTrue($result['success']);
        $this->assertSame('test-reference', $result['data']['transaction_id']);
        $this->assertSame(200, $result['status_code']);
    }
}
