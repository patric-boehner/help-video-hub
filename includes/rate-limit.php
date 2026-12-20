<?php
/**
 * Lightweight brute-force throttle for the token-gated REST endpoint.
 *
 * The per-client key carries ~190 bits of entropy, so guessing it is already
 * infeasible; this is defense in depth, not the primary control. We count only
 * FAILED key attempts (missing or unrecognized key) per client IP within a
 * rolling window, so legitimate companions — which poll on a schedule and cache
 * — never write here. A valid key used from the wrong bound domain is not a
 * failure and is not counted, so a misconfigured partner cannot lock itself out.
 *
 * Counts live in a transient (a persistent object cache when available, else the
 * options table). Because writes happen only on failures, the common path adds
 * no database write.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Failed attempts allowed from one IP within the window before we start
 * returning 429. Filterable for stricter or looser installs.
 *
 * @return int
 */
function hvh_auth_fail_limit() {
	return (int) apply_filters( 'hvh_auth_fail_limit', 20 );
}

/**
 * The window, in seconds, over which failures are counted. Each new failure
 * refreshes it, so an IP must go quiet for the whole window before the count
 * clears.
 *
 * @return int
 */
function hvh_auth_fail_window() {
	return (int) apply_filters( 'hvh_auth_fail_window', 10 * MINUTE_IN_SECONDS );
}

/**
 * Best-effort client IP for throttling. Uses REMOTE_ADDR only — forwarded
 * headers (X-Forwarded-For etc.) are trivially spoofable, so we never trust
 * them by default.
 *
 * KNOWN LIMITATION (accepted): behind a shared proxy or CDN, many clients
 * present the same REMOTE_ADDR (so they share one throttle bucket), and an
 * attacker rotating source IPs sidesteps the per-IP counter entirely. This is
 * accepted because the throttle is only defense-in-depth: we count FAILED key
 * attempts, the key itself carries ~190 bits of entropy (guessing is
 * infeasible regardless of throttling), and a shared bucket only ever risks a
 * brief 429 for co-located legitimate clients, never a security bypass.
 *
 * Escape hatch: sites behind a trusted proxy/CDN can hook the
 * `hvh_request_ip` filter below to substitute the real client IP (e.g. from a
 * proxy header they control), restoring per-client throttling.
 *
 * @return string Validated IP, or '' if none.
 */
function hvh_get_request_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
	$ip = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	return (string) apply_filters( 'hvh_request_ip', $ip );
}

/**
 * The transient key holding an IP's recent failure count.
 *
 * @param string $ip Client IP.
 * @return string
 */
function hvh_auth_throttle_key( $ip ) {
	// why: one IPv6 customer is handed a whole /64, so counting each address on
	// its own would let a single machine rotate through them, never reach the
	// limit, and leave a new row behind for every request. Count the /64.
	if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
		$ip = bin2hex( substr( (string) inet_pton( $ip ), 0, 8 ) );
	}

	return 'hvh_authfail_' . md5( $ip );
}

/**
 * Whether this IP has reached the failed-attempt limit for the current window.
 *
 * @param string $ip Client IP.
 * @return bool
 */
function hvh_auth_is_throttled( $ip ) {
	if ( '' === $ip ) {
		return false;
	}
	return (int) get_transient( hvh_auth_throttle_key( $ip ) ) >= hvh_auth_fail_limit();
}

/**
 * Record one failed key attempt from this IP, refreshing the window.
 *
 * @param string $ip Client IP.
 */
function hvh_auth_note_failure( $ip ) {
	if ( '' === $ip ) {
		return;
	}
	$key   = hvh_auth_throttle_key( $ip );
	$count = (int) get_transient( $key );
	set_transient( $key, $count + 1, hvh_auth_fail_window() );
}
