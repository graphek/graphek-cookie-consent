<?php
/**
 * Rate limit of the public consent endpoint.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\ConsentLog;

defined( 'ABSPATH' ) || exit;

/**
 * Counts requests per client network in a short-lived transient (fixed ten-minute windows).
 *
 * The client address is only used as a salted hash in the transient name and expires with
 * the window; it is never written to the log. Behind a proxy that does not pass the client
 * address, all visitors share one counter, so the default limit is generous.
 */
final class RateLimiter {

	/**
	 * Length of a counting window in seconds.
	 */
	public const WINDOW = 600;

	/**
	 * Default number of requests per client and window.
	 */
	public const LIMIT = 60;

	/**
	 * Counts a request and tells whether it is within the limit.
	 */
	public function allow(): bool {
		/**
		 * Filters the number of consent log requests per client address in ten minutes.
		 *
		 * Return 0 to disable the limit, e.g. when a firewall already limits requests.
		 *
		 * @param int $limit Requests per client and window.
		 */
		$limit = (int) apply_filters( 'graphek_cc_consent_log_rate_limit', self::LIMIT );

		if ( $limit <= 0 ) {
			return true;
		}

		// Fixed windows: the key changes every WINDOW seconds, so a counter never outlives its
		// window. set_transient() would otherwise restart the expiry with every request.
		$window = (int) floor( time() / self::WINDOW );
		$key    = 'graphek_cc_rl_' . $window . '_' . substr( hash_hmac( 'sha256', $this->client(), wp_salt( 'nonce' ) ), 0, 32 );
		$count  = (int) get_transient( $key );

		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, $count + 1, self::WINDOW );

		return true;
	}

	/**
	 * Client address used for counting.
	 */
	private function client(): string {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the client address used for the consent log rate limit.
		 *
		 * Behind a reverse proxy, return the client address the proxy passes on. Forwarded
		 * headers are not trusted by default because any client can send them.
		 *
		 * @param string $address REMOTE_ADDR of the request.
		 */
		$address = (string) apply_filters( 'graphek_cc_consent_log_client_address', $address );

		return self::network( $address );
	}

	/**
	 * Network a client address belongs to: the address itself for IPv4, the /64 prefix for
	 * IPv6. A single IPv6 connection usually owns a whole /64, so counting single addresses
	 * would let one client switch addresses for every request.
	 *
	 * @param string $address Client address.
	 */
	public static function network( string $address ): string {
		$packed = inet_pton( $address );

		if ( false === $packed || 16 !== strlen( $packed ) ) {
			return $address;
		}

		// IPv4-mapped IPv6 address (::ffff:a.b.c.d): count the IPv4 address.
		if ( str_starts_with( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
			return (string) inet_ntop( substr( $packed, 12 ) );
		}

		return (string) inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
	}
}
