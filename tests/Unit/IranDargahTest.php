<?php
/**
 * IranDargah gateway regression tests.
 *
 * @package ParsiGate
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ParsiGate\gateways\IranDargah;
use ParsiGate\compatibility\IranDargahIntegration as Integration;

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
		yield 'min' => [ 100000, 'production', 100000 ];
		yield 'max' => [ '4000000000', 'production', 4000000000 ];
		yield 'below-min' => [ 99999, 'production', null ];
		yield 'above-max' => [ '4000000001', 'production', null ];
		yield 'sandbox-max' => [ 10000000, 'sandbox', 10000000 ];
		yield 'sandbox-above' => [ 10000001, 'sandbox', null ];
		yield 'float' => [ 100000.0, 'production', null ];
		yield 'fraction' => [ '100000.1', 'production', null ];
		yield 'scientific' => [ '1e5', 'production', null ];
		yield 'boolean' => [ true, 'production', null ];
		yield 'array' => [ [ 100000 ], 'production', null ];
		yield 'newline' => [ "100000\n", 'production', null ];
		yield 'unknown-env' => [ 100000, 'unknown', null ];
	}

	/**
     * Assert strict amount validation.
     *
     * @param mixed $value Input amount.
     * @param string $environment Payment environment.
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
		$ok = [
			'success'     => true,
			'status_code' => 200,
			'data'        => [
				'verification' => [
					'authority' => 'AUTH42',
					'amount'    => 100000,
					'ref_id'    => 'REF42'
				]
			]
		];
		yield 'verified' => [ 200, $ok, true ];
		$x            = $ok;
		$x['success'] = 'false';
		yield 'string-success' => [ 200, $x, false ];
		$x                                   = $ok;
		$x['data']['verification']['amount'] = 100001;
		yield 'wrong-amount' => [ 200, $x, false ];
		$x                                   = $ok;
		$x['data']['verification']['amount'] = 100000.1;
		yield 'fraction' => [ 200, $x, false ];
		$x = $ok;
		unset( $x['data']['verification']['authority'] );
		yield 'missing-authority' => [ 200, $x, false ];
		$x                                      = $ok;
		$x['data']['verification']['authority'] = 'OTHER';
		yield 'wrong-authority' => [ 200, $x, false ];
		$x                                   = $ok;
		$x['data']['verification']['ref_id'] = null;
		yield 'missing-reference' => [ 200, $x, false ];
		$x                = $ok;
		$x['status_code'] = 201;
		yield 'pending' => [ 200, $x, false ];
		yield 'wrong-http' => [ 401, $ok, false ];
		yield 'invalid-json' => [ 200, 'not JSON', false ];
	}

	/**
     * Assert verification response handling.
     *
     * @param int $http HTTP status.
     * @param mixed $body Response body.
     * @param bool $expected Expected success.
     * @return void
     */
	#[DataProvider( 'verification_cases' )]
	public function test_verify_contract( int $http, $body, bool $expected ): void {
		$GLOBALS['parsigate_http_response'] = [
			'response' => [ 'code' => $http ],
			'body'     => is_array( $body ) ? json_encode( $body ) : $body
		];
		$result                             = ( new IranDargah() )->verify(
			[
				'environment' => 'production',
				'token'       => 'idg_live_pg07_fixture',
				'amount'      => 100000,
				'authority'   => 'AUTH42'
			]
		);
		$this->assertSame( $expected, $result['success'] );
		$this->assertSame(
			$expected ? [
				'transaction_id' => 'REF42',
				'paid_amount'    => 100000
			] : null,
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
		yield 'empty' => [ '', false ];
		yield '15' => [ str_repeat( 'a', 15 ), false ];
		yield '16' => [ str_repeat( 'a', 16 ), true ];
		yield '64' => [ str_repeat( 'a', 64 ), true ];
		yield '65' => [ str_repeat( 'a', 65 ), false ];
		yield 'mixed' => [ 'ABCdef0123_-abcd', true ];
		yield 'newline' => [ str_repeat( 'a', 16 ) . "\n", false ];
		yield 'space' => [ str_repeat( 'a', 16 ) . ' ', false ];
		yield 'unicode' => [ str_repeat( 'a', 15 ) . "é", false ];
		yield 'null' => [ null, false ];
		yield 'array' => [ [ 'abcdefghijklmnop' ], false ];
		yield 'int' => [ 1234567890123456, false ];
	}

	/**
     * Assert idempotency key validation.
     *
     * @param mixed $key Input key.
     * @param bool $expected Expected validity.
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
		foreach ( [ 'production', 'sandbox' ] as $env ) {
			$url    = IranDargah::base_url( $env ) . '/startpay/AUTH42';
			$status = 'sandbox' === $env ? 100 : 200;
			yield $env . '-valid' => [ $env, $status, $url, true ];
			yield $env . '-wrong-status' => [ $env, 201, $url, false ];
			yield $env . '-hostile-host' => [ $env, $status, 'https://evil.invalid/startpay/AUTH42', false ];
			yield $env . '-wrong-authority' => [ $env, $status, IranDargah::base_url( $env ) . '/startpay/OTHER', false ];
		}
	}

	/**
     * Assert create response handling.
     *
     * @param string $env Payment environment.
     * @param int $status Provider status.
     * @param string $url Payment URL.
     * @param bool $expected Expected success.
     * @return void
     */
	#[DataProvider( 'creation_cases' )]
	public function test_create_contract( string $env, int $status, string $url, bool $expected ): void {
		$GLOBALS['parsigate_http_response'] = [
			'response' => [ 'code' => 200 ],
			'body'     => json_encode(
				[
					'success'     => true,
					'status_code' => $status,
					'data'        => [
						'transaction' => [
							'authority'   => 'AUTH42',
							'gateway_url' => $url
						]
					]
				]
			)
		];
		$result                             = ( new IranDargah() )->pay(
			[
				'environment'     => $env,
				'token'           => 'sandbox' === $env ? 'idg_test_pg07_fixture' : 'idg_live_pg07_fixture',
				'amount'          => 100000,
				'order_id'        => 'ORDER-42',
				'callback_url'    => 'https://shop.invalid/?wc-api=irandargah&order_id=42',
				'idempotency_key' => 'pg07-fixture-key'
			]
		);
		$this->assertSame( $expected, $result['success'] );
		$this->assertSame(
			$expected ? [
				'authority' => 'AUTH42',
				'redirect'  => $url
			] : null,
			$result['data']
		);
		$this->assertSame( '[REDACTED]', $result['request']['header']['Authorization'] );
	}

	/** Reject unsafe callback URLs before any positive fixture can be accepted. */
	public function test_invalid_callback_urls(): void {
		$GLOBALS['parsigate_http_response'] = [
			'response' => [ 'code' => 200 ],
			'body'     => json_encode(
				[
					'success'     => true,
					'status_code' => 200,
					'data'        => [
						'transaction' => [
							'authority'   => 'AUTH42',
							'gateway_url' => IranDargah::LIVE_BASE . '/startpay/AUTH42'
						]
					]
				]
			),
		];
		foreach ( [ 'http://shop.invalid/cb', 'https://user:pass@shop.invalid/cb', 'https://shop.invalid/cb#fragment', 'https://', 'https://shop.invalid/' . str_repeat( 'a', 500 ) ] as $url ) {
			$result = ( new IranDargah() )->pay(
				[
					'environment'     => 'production',
					'token'           => 'idg_live_pg07_fixture',
					'amount'          => 100000,
					'order_id'        => 'ORDER-42',
					'callback_url'    => $url,
					'idempotency_key' => 'pg07-fixture-key'
				]
			);
			$this->assertSame( false, $result['success'] );
		}
	}

	/** Configured terminal tokens must work without a hard-coded fixture allowlist. */
	public function test_configured_credentials(): void {
		foreach ( [ 'production', 'sandbox' ] as $environment ) {
			$base                               = IranDargah::base_url( $environment );
			$token                              = ( 'production' === $environment ? 'idg_live_' : 'idg_test_' ) . str_repeat( 'a', 32 );
			$args                               = [
				'environment'     => $environment,
				'token'           => $token,
				'amount'          => 100000,
				'order_id'        => 'ORDER-42',
				'callback_url'    => 'https://shop.invalid/cb',
				'idempotency_key' => 'pg07-fixture-key'
			];
			$GLOBALS['parsigate_http_response'] = [
				'response' => [ 'code' => 200 ],
				'body'     => json_encode(
					[
						'success'     => true,
						'status_code' => 'sandbox' === $environment ? 100 : 200,
						'data'        => [
							'transaction' => [
								'authority'   => 'AUTH42',
								'gateway_url' => $base . '/startpay/AUTH42'
							]
						]
					]
				)
			];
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
				[
					'environment' => 'production',
					'token'       => 'idg_live_example',
					'secret_key'  => []
				]
			)
		);
		$this->assertSame(
			false,
			IranDargah::valid_credentials(
				[
					'environment'       => 'production',
					'token'             => 'idg_live_example',
					'signature_version' => '3'
				]
			)
		);
	}

	/** Load the integration without booting WordPress in the isolated test. */
	private function load_integration(): void {
		if ( ! function_exists( 'add_action' ) ) {
			function add_action( ...$args ) {
				// No hook dispatch is needed for these pure contract tests.
			}
		}
		require_once __DIR__ . '/../../inc/compatibility/IranDargahIntegration.php';
	}

	/** The same attempt can be replayed, but not changed or expired. */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
	public function test_attempt_replay_contract(): void {
		$this->load_integration();
		$identity = array(
			'environment' => 'sandbox',
			'amount' => 100000,
			'provider_order_id' => 'ORDER-42',
			'callback_hash' => hash( 'sha256', 'https://shop.invalid/cb' ),
			'credential_fingerprint' => str_repeat( 'a', 64 ),
		);
		$attempt = $identity + array( 'state' => 'prepared', 'created_at' => 100000, 'idempotency_key' => 'pg07-fixture-key' );
		$this->assertTrue( Integration::replayable( $attempt, $identity, 100000 ) );
		$this->assertTrue( Integration::replayable( $attempt, $identity, 186399 ) );
		$this->assertFalse( Integration::replayable( $attempt, $identity, 186400 ) );
		$this->assertFalse( Integration::replayable( $attempt, $identity, 99999 ) );
		$this->assertFalse( Integration::replayable( $attempt, array_replace( $identity, array( 'amount' => 120000 ) ), 100001 ) );
		$this->assertFalse( Integration::replayable( $attempt, array_replace( $identity, array( 'credential_fingerprint' => str_repeat( 'b', 64 ) ) ), 100001 ) );
		$created = array_replace( $attempt, array( 'state' => 'created', 'authority' => 'AUTH42', 'gateway_url' => 'https://sandbox.irandargah.com/startpay/AUTH42' ) );
		$this->assertTrue( Integration::replayable( $created, $identity, 100001 ) );
		$this->assertFalse( Integration::replayable( array_replace( $created, array( 'authority' => 'OTHER' ) ), $identity, 100001 ) );
	}

	/** The stored environment chooses credentials independently of the current toggle. */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
	public function test_attempt_environment_contract(): void {
		$this->load_integration();
		$option = array( 'sandbox' => 'no', 'sandbox_token' => 'idg_test_fixture', 'api_token' => 'idg_live_fixture', 'sandbox_secret_key' => 'fixture-sandbox', 'secret_key' => 'fixture-live', 'signature_version' => '1' );
		$this->assertSame( array( 'environment' => 'sandbox', 'token' => 'idg_test_fixture', 'secret_key' => 'fixture-sandbox', 'signature_version' => '1' ), Integration::credentials( $option, 'sandbox' ) );
		$this->assertSame( array( 'environment' => 'production', 'token' => 'idg_live_fixture', 'secret_key' => 'fixture-live', 'signature_version' => '1' ), Integration::credentials( $option, 'production' ) );
	}
}
