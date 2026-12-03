<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ParsiGate\gateways\PayStar;

require_once __DIR__ . '/../../inc/gateways/PayStar.php';

final class PayStarTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['parsigate_http_response']);
    }

    private static function arguments(): array
    {
        return [
            'gateway_id'    => 'synthetic-id',
            'sign_key'      => 'synthetic-sign',
            'amount'        => 125000,
            'order_id'      => 42,
            'callback'      => 'https://shop.invalid/callback',
            'name'          => 'Synthetic Buyer',
            'mobile'        => '',
            'status'        => '1',
            'card_number'   => 'synthetic-card',
            'tracking_code' => 'synthetic-track',
            'ref_num'       => 'synthetic-ref',
        ];
    }

    public static function responses(): iterable
    {
        foreach (['pay', 'verify'] as $method) {
            yield $method . '-success' => [$method, 200, '{"status":1,"data":{"token":"synthetic-token","ref_num":"synthetic-ref"}}', true];
            yield $method . '-declined' => [$method, 422, '{"status":0,"message":"Synthetic decline"}', false];
            yield $method . '-invalid-json' => [$method, 200, 'not JSON', false];
            yield $method . '-empty-data' => [$method, 200, '{"status":1,"data":{}}', false];
        }
    }

    #[DataProvider('responses')]
    public function test_reported_request_headers(string $method, int $code, string $body, bool $success): void
    {
        $GLOBALS['parsigate_http_response'] = [
            'response' => ['code' => $code],
            'body'     => $body,
        ];
        $args = self::arguments();
        $result = (new PayStar())->{$method}($args);
        $expected_body = 'pay' === $method ? [
            'amount'   => 125000,
            'order_id' => 42,
            'callback' => $args['callback'],
            'sign'     => hash_hmac('sha512', '125000#42#' . $args['callback'], $args['sign_key']),
            'name'     => 'Synthetic Buyer',
            'phone'    => '',
        ] : [
            'amount'  => 125000,
            'ref_num' => 'synthetic-ref',
            'sign'    => hash_hmac('sha512', '125000#synthetic-ref#synthetic-card#synthetic-track', $args['sign_key']),
        ];
        $expected_data = $success ? ('pay' === $method ? [
            'authority' => 'synthetic-ref',
            'redirect'  => [
                'with_post' => true,
                'url'       => 'https://core.paystar.ir/api/pardakht/payment',
                'inputs'    => ['token' => 'synthetic-token'],
            ],
        ] : ['transaction_id' => 'synthetic-ref']) : null;

        $this->assertSame($success, $result['success']);
        $this->assertSame($code, $result['status_code']);
        $this->assertSame('https://core.paystar.ir/api/pardakht/' . ('pay' === $method ? 'create' : 'verify'), $result['request']['url']);
        $this->assertSame($expected_body, $result['request']['body']);
        $this->assertSame($expected_data, $result['data']);
        $this->assertSame([
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
            'Authorization' => 'Bearer synthetic-id',
        ], $result['request']['header'], 'PayStar Authorization header must be associative.');
    }

    public static function rejectedCallbacks(): iterable
    {
        yield 'cancelled' => ['status', '-98'];
        yield 'missing-card' => ['card_number', ''];
        yield 'missing-tracking' => ['tracking_code', ''];
    }

    #[DataProvider('rejectedCallbacks')]
    public function test_rejected_callback(string $field, string $value): void
    {
        $args = self::arguments();
        $args[ $field ] = $value;
        $result = (new PayStar())->verify($args);
        $this->assertFalse($result['success']);
        $this->assertSame('', $result['request']['header']);
        $this->assertNull($result['data']);
    }
}
