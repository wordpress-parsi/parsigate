<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ParsiGate\gateways\Mellat;

require_once __DIR__ . '/../../inc/gateways/Mellat.php';

final class MellatTest extends TestCase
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
    }

    public static function errorCodes(): iterable
    {
        yield 'known-int' => [11, 'Error Code: 11 (شماره کارت نامعتبر است)'];
        yield 'known-string' => ['51', 'Error Code: 51 (تراکنش تکراری است)'];
        yield 'unknown-int' => [999, 'Error Code: 999'];
        yield 'unknown-string' => ['NEW_CODE', 'Error Code: NEW_CODE'];
        yield 'empty-code' => ['', 'Error Code: '];
    }

    #[DataProvider('errorCodes')]
    public function test_error_message($code, string $expected): void
    {
        $this->assertSame($expected, (new Mellat())->get_error_message($code));
    }

    public static function callbacks(): iterable
    {
        yield 'known-callback' => ['17', 'Error Code: 17 (کاربر از انجام تراکنش منصرف شده است)'];
        yield 'unknown-callback' => ['999', 'Error Code: 999'];
        yield 'unknown-string-callback' => ['NEW_CODE', 'Error Code: NEW_CODE'];
        yield 'empty-callback' => ['', 'Error Code: '];
    }

    #[DataProvider('callbacks')]
    public function test_failed_callback(string $code, string $expected): void
    {
        $result = (new Mellat())->verify(['ResCode' => $code]);
        $this->assertFalse($result['success']);
        $this->assertSame($expected, $result['message']);
        $this->assertNull($result['data']);
    }
}
