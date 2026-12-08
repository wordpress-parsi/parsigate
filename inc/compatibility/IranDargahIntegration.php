<?php
/**
 * IranDargah order integration.
 *
 * @package ParsiGate
 */

namespace ParsiGate\compatibility;

use ParsiGate\gateways\IranDargah as Driver;
use ParsiGate\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Bind IranDargah requests to a serialized WooCommerce payment attempt. */
final class IranDargahIntegration {


	public const META = '_parsigate_irandargah_attempt';

	private static $locks = [];

	/** Serialize the entire WooCommerce operation on this database connection. */
	public static function lock( int $order_id ): bool {
		global $wpdb;
		if ( $order_id < 1 || isset( self::$locks[ $order_id ] ) ) {
			return false;
		}
		$name = 'pg-idg-' . substr( hash( 'sha256', DB_NAME . ':' . $wpdb->prefix . ':' . $order_id ), 0, 56 );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Connection-scoped advisory lock; no WordPress cache or CRUD equivalent.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, 8 ) ) ) {
			return false;
		}
		self::$locks[ $order_id ] = $name;
		// The shared callback terminates with exit; finally alone is insufficient.
		register_shutdown_function( [ self::class, 'unlock' ], $order_id );
		return true;
	}

	/** Check ownership again before persisting a remote result. */
	public static function holds_lock( int $order_id ): bool {
		global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Ownership must be checked on the current database connection, never cached.
		return isset( self::$locks[ $order_id ] ) && '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', self::$locks[ $order_id ] ) );
	}

	public static function unlock( int $order_id ): void {
		global $wpdb;
		if ( isset( self::$locks[ $order_id ] ) ) {
			$name = self::$locks[ $order_id ];
			unset( self::$locks[ $order_id ] );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the connection-scoped advisory lock; caching would be incorrect.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	/**
     * Return a review-required error without exposing secrets.
     *
     * @return \WP_Error
     */
	private static function error(): \WP_Error {
		return new \WP_Error( 'parsigate_irandargah_review', __( 'IranDargah payment requires review before continuing.', 'parsigate' ) );
	}

	/**
     * Select credentials for the requested payment environment.
     *
     * @param array $option Gateway settings.
     * @param string $environment Payment environment.
     * @return array
     */
	public static function credentials( array $option, string $environment ): array {
		$sandbox = 'sandbox' === $environment;
		return [
			'environment'       => $environment,
			'token'             => $option[ $sandbox ? 'sandbox_token' : 'api_token' ] ?? '',
			'secret_key'        => $option[ $sandbox ? 'sandbox_secret_key' : 'secret_key' ] ?? '',
			'signature_version' => $option['signature_version'] ?? '2',
		];
	}

	/**
     * Bind the attempt to the terminal configuration without storing credentials.
     *
     * @param array $credentials Terminal configuration.
     * @return string|null
     */
	private static function credential_fingerprint( array $credentials ): ?string {
		if ( ! Driver::valid_credentials( $credentials ) ) {
			return null;
		}
		$encoded = wp_json_encode( [ $credentials['environment'], $credentials['token'], $credentials['secret_key'], $credentials['signature_version'] ] );
		$salt    = wp_salt( 'auth' );
		return is_string( $encoded ) && is_string( $salt ) && '' !== $salt ? hash_hmac( 'sha256', $encoded, $salt ) : null;
	}

	/**
     * Derive a stable provider identifier for the order.
     *
     * @param \WC_Order $order Order instance.
     * @return string
     */
	private static function provider_order_id( $order ): string {
		return 'pg-' . substr( hash( 'sha256', home_url( '/' ) ), 0, 12 ) . '-' . (string) $order->get_id();
	}

	/**
     * Check whether the exact prepared request can be replayed.
     *
     * @param mixed $attempt Stored attempt.
     * @param array $identity Expected request identity.
     * @param int $now Current Unix timestamp.
     * @return bool
     */
	public static function replayable( $attempt, array $identity, int $now ): bool {
		if ( ! is_array( $attempt ) || ! in_array( $attempt['state'] ?? null, [ 'prepared', 'created' ], true ) || ! Driver::valid_idempotency_key( $attempt['idempotency_key'] ?? null ) || ! is_int( $attempt['created_at'] ?? null ) || $attempt['created_at'] < 1 || $now < $attempt['created_at'] || $now - $attempt['created_at'] >= 86400 ) {
			return false;
		}
		if ( 'created' === $attempt['state'] && ( ! is_string( $attempt['environment'] ?? null ) || ! Driver::valid_redirect( $attempt['gateway_url'] ?? null, $attempt['authority'] ?? null, $attempt['environment'] ) ) ) {
			return false;
		}
		foreach ( [ 'environment', 'amount', 'provider_order_id', 'callback_hash', 'credential_fingerprint' ] as $field ) {
			if ( ! array_key_exists( $field, $identity ) || ! array_key_exists( $field, $attempt ) || $attempt[ $field ] !== $identity[ $field ] ) {
				return false;
			}
		}
		return true;
	}

	/**
     * Validate currency and compare the converted amount.
     *
     * @param \WC_Order $order Order instance.
     * @param mixed $framework_amount Amount supplied by ParsiGate.
     * @param string $environment Payment environment.
     * @return int|null
     */
	public static function order_amount( $order, $framework_amount, string $environment ): ?int {
		$currency = strtolower( (string) $order->get_currency() );
		$map      = [
			'irr'           => 1,
			'rial'          => 1,
			'ریال'          => 1,
			'irt'           => 10,
			'toman'         => 10,
			'iran toman'    => 10,
			'iranian toman' => 10,
			'iran-toman'    => 10,
			'iran_toman'    => 10,
			'تومان'         => 10,
			'تومان ایران'   => 10,
			'irhr'          => 1000,
			'irht'          => 10000
		];
		$total    = $order->get_total();
		if ( PHP_INT_SIZE < 8 || ! isset( $map[ $currency ] ) || ( ! is_string( $total ) && ! is_int( $total ) ) || ! preg_match( '/^(?:0|[1-9][0-9]{0,9})(?:\.0+)?$/D', (string) $total ) ) {
			return null;
		}
		$calculated = (int) $total * $map[ $currency ];
		$amount     = Driver::rial( $framework_amount, $environment );
		return $amount === $calculated ? $amount : null;
	}

	/**
     * Prepare or replay a payment attempt.
     *
     * @param mixed $amount Amount supplied by ParsiGate.
     * @param \WC_Order $order Order instance.
     * @param array $option Gateway settings.
     * @param mixed $callback_url Callback URL.
     * @return array|\WP_Error
     */
	public static function pay_args( $amount, $order, array $option, $callback_url ) {
		if ( ! self::holds_lock( (int) $order->get_id() ) || 'irandargah' !== $order->get_payment_method() || $order->is_paid() || ! $order->needs_payment() ) {
			return self::error();
		}
		$environment = ( $option['sandbox'] ?? 'no' ) === 'yes' ? 'sandbox' : 'production';
		$amount      = self::order_amount( $order, $amount, $environment );
		$credentials = self::credentials( $option, $environment );
		if ( null === $amount || ! Driver::valid_callback( $callback_url ) ) {
			return self::error();
		}
		$provider_id = self::provider_order_id( $order );
		$fingerprint = self::credential_fingerprint( $credentials );
		if ( null === $fingerprint || ! preg_match( '/^[A-Za-z0-9_-]{1,50}$/D', $provider_id ) ) {
			return self::error();
		}
		$identity = [
			'environment'            => $environment,
			'amount'                 => $amount,
			'provider_order_id'      => $provider_id,
			'callback_hash'          => hash( 'sha256', $callback_url ),
			'credential_fingerprint' => $fingerprint
		];
		$attempt  = $order->get_meta( self::META, true );
		$now      = time();
		if ( '' === $attempt ) {
			$key = wp_generate_uuid4();
			if ( ! Driver::valid_idempotency_key( $key ) ) {
				return self::error();
			}
			$attempt = $identity + [
				'idempotency_key' => $key,
				'created_at'      => $now,
				'state'           => 'prepared'
			];
			// Persist before the request, while the WooCommerce wrapper holds the order lock.
			$order->update_meta_data( self::META, $attempt );
			$order->save();
			$order->read_meta_data( true );
			if ( ! self::holds_lock( (int) $order->get_id() ) || $order->get_meta( self::META, true ) !== $attempt ) {
				return self::error();
			}
		} elseif ( self::replayable( $attempt, $identity, $now ) ) {
			// A partially persisted Create response is not a safe replay.
			if ( 'created' === $attempt['state'] && $order->get_meta( 'authority', true ) !== $attempt['authority'] ) {
				return self::error();
			}
			// Only replay identical input with the same key; do not extend the expiry.
			$key = $attempt['idempotency_key'];
		} else {
			return self::error();
		}
		return $credentials + [
			'amount'          => $amount,
			'order_id'        => $provider_id,
			'callback_url'    => $callback_url,
			'idempotency_key' => $key
		];
	}

	/**
     * Persist the validated authority and payment URL.
     *
     * @param array $result Driver result.
     * @param \WC_Order $order Order instance.
     * @param string $gateway_id Gateway identifier.
     * @return void
     */
	public static function after_pay( $result, $order, $gateway_id ): void {
		if ( 'irandargah' !== $gateway_id || true !== ( $result['success'] ?? false ) ) {
			return;
		}
		$attempt   = $order->get_meta( self::META, true );
		$authority = $result['data']['authority'] ?? null;
		$url       = $result['data']['redirect'] ?? null;
		if ( ! self::holds_lock( (int) $order->get_id() ) || ! is_array( $attempt ) || ! in_array( $attempt['state'] ?? null, [ 'prepared', 'created' ], true ) || ! is_string( $attempt['environment'] ?? null ) || ! Driver::valid_redirect( $url, $authority, $attempt['environment'] ) || ( $attempt['provider_order_id'] ?? null ) !== self::provider_order_id( $order ) ) {
			throw new \RuntimeException( 'IRANDARGAH_ATTEMPT_STATE_MISMATCH' );
		}
		if ( 'created' === $attempt['state'] ) {
			if ( $authority !== $attempt['authority'] || $url !== $attempt['gateway_url'] || $authority !== $order->get_meta( 'authority', true ) ) {
				throw new \RuntimeException( 'IRANDARGAH_REPLAY_MISMATCH' );
			}
			return;
		}
		$attempt['state']       = 'created';
		$attempt['authority']   = $authority;
		$attempt['gateway_url'] = $url;
		$order->update_meta_data( self::META, $attempt );
		// Write both values in the same WC save invocation (not a DB transaction guarantee).
		$order->update_meta_data( 'authority', $authority );
		$order->save();
		$order->read_meta_data( true );
		if ( ! self::holds_lock( (int) $order->get_id() ) || $order->get_meta( self::META, true ) !== $attempt || $order->get_meta( 'authority', true ) !== $authority ) {
			throw new \RuntimeException( 'IRANDARGAH_ATTEMPT_PERSISTENCE_UNCONFIRMED' );
		}
	}

	/**
     * Bind the verification request to the stored attempt.
     *
     * @param mixed $amount Amount supplied by ParsiGate.
     * @param \WC_Order $order Order instance.
     * @param array $option Gateway settings.
     * @param array $request Callback input.
     * @return array|\WP_Error
     */
	public static function verify_args( $amount, $order, array $option, array $request ) {
		if ( ! self::holds_lock( (int) $order->get_id() ) || 'irandargah' !== $order->get_payment_method() || $order->is_paid() || ! $order->needs_payment() ) {
			return self::error();
		}
		$attempt = $order->get_meta( self::META, true );
		$post    = $request['post'] ?? null;
		if ( ! is_array( $attempt ) || 'created' !== ( $attempt['state'] ?? null ) || ! is_array( $post ) || ! is_string( $attempt['environment'] ?? null ) ) {
			return self::error();
		}
		$environment = $attempt['environment'];
		$authority   = $post['authority'] ?? null;
		$provider_id = $post['order_id'] ?? null;
		$status      = $post['status_code'] ?? null;
		$stored      = $attempt['authority'] ?? null;
		$stored_id   = $attempt['provider_order_id'] ?? null;
		if ( ! Driver::valid_authority( $authority ) || ! Driver::valid_authority( $stored ) || ! hash_equals( $stored, $authority ) || ! is_string( $provider_id ) || ! is_string( $stored_id ) || ! hash_equals( $stored_id, $provider_id ) || ! in_array( $status, [ '201', '100', 201, 100 ], true ) ) {
			return self::error();
		}
		$current = self::order_amount( $order, $amount, $environment );
		$saved   = Driver::rial( $attempt['amount'] ?? null, $environment );
		if ( null === $saved || $current !== $saved || ! is_string( $order->get_meta( 'authority', true ) ) || ! hash_equals( $stored, $order->get_meta( 'authority', true ) ) ) {
			return self::error();
		}
		// Environment from saved attempt, not the current sandbox toggle. Callback amount/ref/card ignored.
		$credentials = self::credentials( $option, $environment );
		$fingerprint = self::credential_fingerprint( $credentials );
		if ( $stored_id !== self::provider_order_id( $order ) || ! is_string( $attempt['credential_fingerprint'] ?? null ) || null === $fingerprint || ! hash_equals( $attempt['credential_fingerprint'], $fingerprint ) ) {
			return self::error();
		}
		return $credentials + [
			'amount'    => $saved,
			'authority' => $stored
		];
	}

	/** Snapshot the order fields that authorize this payment, without storing credentials. */
	public static function order_state( $order ): array {
		return array(
			'status'      => $order->get_status( 'edit' ),
			'total'       => $order->get_total( 'edit' ),
			'currency'    => $order->get_currency( 'edit' ),
			'method'      => $order->get_payment_method( 'edit' ),
			'customer'    => $order->get_customer_id( 'edit' ),
			'key'         => $order->get_order_key( 'edit' ),
			'transaction' => $order->get_transaction_id( 'edit' ),
			'paid'        => $order->get_date_paid( 'edit' ) !== null,
			'attempt'     => $order->get_meta( self::META, true, 'edit' ),
			'authority'   => $order->get_meta( 'authority', true, 'edit' ),
		);
	}

	/** Reload one order through CRUD, including when HPOS raw data caching is enabled. */
	public static function load_order( int $id ) {
		try {
			clean_post_cache( $id );
			$util = \Automattic\WooCommerce\Utilities\OrderUtil::class;
			if ( is_callable( array( $util, 'custom_orders_table_datastore_cache_enabled' ) ) && $util::custom_orders_table_datastore_cache_enabled() ) {
				$cache = wc_get_container()->get( \Automattic\WooCommerce\Caching\WPCacheEngine::class );
				// Clear only the target order, not the entire cache group or database.
				foreach ( array( 'orders_data', 'orders_meta' ) as $group ) {
					$cache->delete_cached_object( (string) $id, $group );
					if ( $cache->is_cached( (string) $id, $group ) ) {
						return null;
					}
				}
			}
			$fresh = new \WC_Order( $id );
			$fresh->read_meta_data( true );
			return $fresh->get_id() === $id ? $fresh : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/** Check persisted and effective terminal settings without relying on the option cache. */
	public static function credentials_match( array $params ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Another request can change this exact option while the current process retains its old alloptions cache.
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'woocommerce_irandargah_settings' ) );
		if ( '' !== $wpdb->last_error || ! is_string( $raw ) ) {
			return false;
		}
		$persisted = maybe_unserialize( $raw );
		$effective = WooCommerce::get_gateway_option( 'irandargah' );
		if ( ! is_array( $persisted ) || ! is_array( $effective ) ) {
			return false;
		}
		$credentials = self::credentials( $persisted, $params['environment'] );
		return $credentials === self::credentials( $effective, $params['environment'] )
			&& $credentials === array_intersect_key( $params, $credentials );
	}

	/** Reload and compare the bound order before accepting a remote payment result. */
	public static function current_order( $order, array $state, array $params, ?array $request = null ) {
		$id = (int) $order->get_id();
		try {
			if ( ! self::holds_lock( $id ) ) {
				return null;
			}
			$fresh = self::load_order( $id );
			if ( ! $fresh || 'irandargah' !== $fresh->get_payment_method() || ! $fresh->needs_payment() || $fresh->is_paid()
				|| $state !== self::order_state( $fresh ) || $state !== self::order_state( $order ) ) {
				return null;
			}
			if ( null !== $request && $params !== self::verify_args( $params['amount'], $fresh, WooCommerce::get_gateway_option( 'irandargah' ), $request ) ) {
				return null;
			}
			return self::credentials_match( $params ) && self::holds_lock( $id ) ? $fresh : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

}

add_action( 'parsigate_gateway_after_process_payment', [ IranDargahIntegration::class, 'after_pay' ], 10, 3 );
