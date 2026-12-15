<?php
/**
 * IranDargah gateway regression tests.
 *
 * @package ParsiGate
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ParsiGate\gateways\IranDargah;

require_once __DIR__ . '/../../inc/gateways/IranDargah.php';

// Standalone PHPUnit bootstrap does not load WordPress.
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}
}

/** Regression coverage for the IranDargah driver. */
final class IranDargahTest extends TestCase {

	/**
	 * Clear the synthetic HTTP response.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['parsigate_http_response'] );
	}

	/**
	 * Provide amount validation cases.
	 *
	 * @return iterable
	 */
	public static function amounts(): iterable {
		yield 'min' => array( 100000, 'production', 100000 );
		yield 'max' => array( '4000000000', 'production', 4000000000 );
		yield 'below-min' => array( 99999, 'production', null );
		yield 'above-max' => array( '4000000001', 'production', null );
		yield 'sandbox-max' => array( 10000000, 'sandbox', 10000000 );
		yield 'sandbox-above' => array( 10000001, 'sandbox', null );
		yield 'float' => array( 100000.0, 'production', null );
		yield 'fraction' => array( '100000.1', 'production', null );
		yield 'scientific' => array( '1e5', 'production', null );
		yield 'boolean' => array( true, 'production', null );
		yield 'array' => array( array( 100000 ), 'production', null );
		yield 'newline' => array( "100000\n", 'production', null );
		yield 'unknown-env' => array( 100000, 'unknown', null );
	}

	/**
	 * Assert strict amount validation.
	 *
	 * @param mixed    $value Input amount.
	 * @param string   $environment Payment environment.
	 * @param int|null $expected Expected result.
	 * @return void
	 */
	#[DataProvider( 'amounts' )]
	public function test_amount( $value, string $environment, ?int $expected ): void {
		$this->assertSame( $expected, IranDargah::rial( $value, $environment ) );
	}

	/**
	 * Verify documented HMAC test vectors.
	 *
	 * @return void
	 */
	public function test_documented_signatures(): void {
		$secret    = 'irdg_test_secret_0123456789abcdef';
		$timestamp = '1767225600';
		$this->assertSame( '2821a709b57106aeb2a549c5af874045013accbb5ac1603918c533fd32ed7b1e', IranDargah::sign_v2( $secret, 'POST', '/v2/payments', '', $timestamp, 'a1b2c3d4e5f60718293a4b5c6d7e8f90', '{"amount":100000,"callback_url":"https://shop.example/callback","order_id":"ORDER-123"}' ) );
		$this->assertSame( '1faeb16f154312cd5ed4960d16a3653720cc4cf2592602e275bdd8ae5a97b7a8', IranDargah::sign_v2( $secret, 'GET', '/v2/transactions', 'status=paid&page=2&from=2026-01-01', $timestamp, 'Zm9vYmFyYmF6cXV4MTIzNDU2', '' ) );
	}

	/**
	 * Provide verification response fixtures.
	 *
	 * @return iterable
	 */
	public static function verification_cases(): iterable {
		$ok = array(
			'success'     => true,
			'status_code' => 200,
			'data'        => array(
				'verification' => array(
					'authority' => 'AUTH42',
					'amount'    => 100000,
					'ref_id'    => 'REF42',
				),
			),
		);
		yield 'verified' => array( 200, $ok, true );
		$x            = $ok;
		$x['success'] = 'false';
		yield 'string-success' => array( 200, $x, false );
		$x                                   = $ok;
		$x['data']['verification']['amount'] = 100001;
		yield 'wrong-amount' => array( 200, $x, false );
		$x                                   = $ok;
		$x['data']['verification']['amount'] = 100000.1;
		yield 'fraction' => array( 200, $x, false );
		$x = $ok;
		unset( $x['data']['verification']['authority'] );
		yield 'missing-authority' => array( 200, $x, false );
		$x                                      = $ok;
		$x['data']['verification']['authority'] = 'OTHER';
		yield 'wrong-authority' => array( 200, $x, false );
		$x                                   = $ok;
		$x['data']['verification']['ref_id'] = null;
		yield 'missing-reference' => array( 200, $x, false );
		$x                = $ok;
		$x['status_code'] = 201;
		yield 'pending' => array( 200, $x, false );
		yield 'wrong-http' => array( 401, $ok, false );
		yield 'invalid-json' => array( 200, 'not JSON', false );
	}

	/**
	 * Assert verification response handling.
	 *
	 * @param int   $http HTTP status.
	 * @param mixed $body Response body.
	 * @param bool  $expected Expected success.
	 * @return void
	 */
	#[DataProvider( 'verification_cases' )]
	public function test_verify_contract( int $http, $body, bool $expected ): void {
		$GLOBALS['parsigate_http_response'] = array(
			'response' => array( 'code' => $http ),
			'body'     => is_array( $body ) ? json_encode( $body ) : $body,
		);
		$result                             = ( new IranDargah() )->verify(
			array(
				'environment' => 'production',
				'token'       => 'idg_live_pg07_fixture',
				'amount'      => 100000,
				'authority'   => 'AUTH42',
			)
		);
		$this->assertSame( $expected, $result['success'] );
		$this->assertSame(
			$expected ? array(
				'transaction_id' => 'REF42',
				'paid_amount'    => 100000,
			) : null,
			$result['data']
		);
		$this->assertSame( '[REDACTED]', $result['request']['header']['Authorization'] );
	}

	/**
	 * Provide key format fixtures.
	 *
	 * @return iterable
	 */
	public static function idempotency_keys(): iterable {
		yield 'empty' => array( '', false );
		yield '15' => array( str_repeat( 'a', 15 ), false );
		yield '16' => array( str_repeat( 'a', 16 ), true );
		yield '64' => array( str_repeat( 'a', 64 ), true );
		yield '65' => array( str_repeat( 'a', 65 ), false );
		yield 'mixed' => array( 'ABCdef0123_-abcd', true );
		yield 'newline' => array( str_repeat( 'a', 16 ) . "\n", false );
		yield 'space' => array( str_repeat( 'a', 16 ) . ' ', false );
		yield 'unicode' => array( str_repeat( 'a', 15 ) . "é", false );
		yield 'null' => array( null, false );
		yield 'array' => array( array( 'abcdefghijklmnop' ), false );
		yield 'int' => array( 1234567890123456, false );
	}

	/**
	 * Assert idempotency key validation.
	 *
	 * @param mixed $key Input key.
	 * @param bool  $expected Expected validity.
	 * @return void
	 */
	#[DataProvider( 'idempotency_keys' )]
	public function test_idempotency_key( $key, bool $expected ): void {
		$this->assertSame( $expected, IranDargah::valid_idempotency_key( $key ) );
	}

	/**
	 * Provide create response fixtures.
	 *
	 * @return iterable
	 */
	public static function creation_cases(): iterable {
		foreach ( array( 'production', 'sandbox' ) as $env ) {
			$url    = IranDargah::base_url( $env ) . '/startpay/AUTH42';
			$status = 'sandbox' === $env ? 100 : 200;
			yield $env . '-valid' => array( $env, $status, $url, true );
			yield $env . '-wrong-status' => array( $env, 201, $url, false );
			yield $env . '-hostile-host' => array( $env, $status, 'https://evil.invalid/startpay/AUTH42', false );
			yield $env . '-wrong-authority' => array( $env, $status, IranDargah::base_url( $env ) . '/startpay/OTHER', false );
		}
	}

	/**
	 * Assert create response handling.
	 *
	 * @param string $env Payment environment.
	 * @param int    $status Provider status.
	 * @param string $url Payment URL.
	 * @param bool   $expected Expected success.
	 * @return void
	 */
	#[DataProvider( 'creation_cases' )]
	public function test_create_contract( string $env, int $status, string $url, bool $expected ): void {
		$GLOBALS['parsigate_http_response'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode(
				array(
					'success'     => true,
					'status_code' => $status,
					'data'        => array(
						'transaction' => array(
							'authority'   => 'AUTH42',
							'gateway_url' => $url,
						),
					),
				)
			),
		);
		$result                             = ( new IranDargah() )->pay(
			array(
				'environment'     => $env,
				'token'           => 'sandbox' === $env ? 'idg_test_pg07_fixture' : 'idg_live_pg07_fixture',
				'amount'          => 100000,
				'order_id'        => 'ORDER-42',
				'callback_url'    => 'https://shop.invalid/?wc-api=irandargah&order_id=42',
				'idempotency_key' => 'pg07-fixture-key',
			)
		);
		$this->assertSame( $expected, $result['success'] );
		$this->assertSame(
			$expected ? array(
				'authority' => 'AUTH42',
				'redirect'  => $url,
			) : null,
			$result['data']
		);
		$this->assertSame( '[REDACTED]', $result['request']['header']['Authorization'] );
	}

	/** Reject unsafe callback URLs before any positive fixture can be accepted. */
	public function test_invalid_callback_urls(): void {
		$GLOBALS['parsigate_http_response'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode(
				array(
					'success'     => true,
					'status_code' => 200,
					'data'        => array(
						'transaction' => array(
							'authority'   => 'AUTH42',
							'gateway_url' => IranDargah::LIVE_BASE . '/startpay/AUTH42',
						),
					),
				)
			),
		);
		foreach ( array( 'http://shop.invalid/cb', 'https://user:pass@shop.invalid/cb', 'https://shop.invalid/cb#fragment', 'https://', 'https://shop.invalid/' . str_repeat( 'a', 500 ) ) as $url ) {
			$result = ( new IranDargah() )->pay(
				array(
					'environment'     => 'production',
					'token'           => 'idg_live_pg07_fixture',
					'amount'          => 100000,
					'order_id'        => 'ORDER-42',
					'callback_url'    => $url,
					'idempotency_key' => 'pg07-fixture-key',
				)
			);
			$this->assertSame( false, $result['success'] );
		}
	}

	/** Configured terminal tokens must work without a hard-coded fixture allowlist. */
	public function test_configured_credentials(): void {
		foreach ( array( 'production', 'sandbox' ) as $environment ) {
			$base                               = IranDargah::base_url( $environment );
			$token                              = ( 'production' === $environment ? 'idg_live_' : 'idg_test_' ) . str_repeat( 'a', 32 );
			$args                               = array(
				'environment'     => $environment,
				'token'           => $token,
				'amount'          => 100000,
				'order_id'        => 'ORDER-42',
				'callback_url'    => 'https://shop.invalid/cb',
				'idempotency_key' => 'pg07-fixture-key',
			);
			$GLOBALS['parsigate_http_response'] = array(
				'response' => array( 'code' => 200 ),
				'body'     => json_encode(
					array(
						'success'     => true,
						'status_code' => 'sandbox' === $environment ? 100 : 200,
						'data'        => array(
							'transaction' => array(
								'authority'   => 'AUTH42',
								'gateway_url' => $base . '/startpay/AUTH42',
							),
						),
					)
				),
			);
			$this->assertSame( true, IranDargah::valid_credentials( $args ) );
			$result = ( new IranDargah() )->pay( $args );
			$this->assertSame( true, $result['success'] );
			$this->assertSame( '[REDACTED]', $result['request']['header']['Authorization'] );
			$args['token'] = ( 'production' === $environment ? 'idg_test_' : 'idg_live_' ) . str_repeat( 'a', 32 );
			$this->assertSame( false, IranDargah::valid_credentials( $args ) );
			$this->assertSame( false, ( new IranDargah() )->pay( $args )['success'] );
		}
		$this->assertSame(
			false,
			IranDargah::valid_credentials(
				array(
					'environment' => 'production',
					'token'       => 'idg_live_example',
					'secret_key'  => array(),
				)
			)
		);
		$this->assertSame(
			false,
			IranDargah::valid_credentials(
				array(
					'environment'       => 'production',
					'token'             => 'idg_live_example',
					'signature_version' => '3',
				)
			)
		);
	}
}
