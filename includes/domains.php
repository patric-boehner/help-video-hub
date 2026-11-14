<?php
/**
 * Passive domain visibility.
 *
 * The companion reports its own site URL on each request; we record the
 * distinct domains a client's key has been used from, with a last-seen time.
 * This is a small signal for spotting casual/accidental misuse — the reported
 * URL is self-reported and spoofable, so it is not hardened evidence.
 *
 * We store only the distinct domains (a tiny array), not a full request log.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Record (or refresh) the domain a client's key was just used from.
 *
 * Writes are throttled to at most once per hour per domain so a chatty client
 * doesn't cause a DB write on every request.
 *
 * @param int    $client_id Client post ID.
 * @param string $raw_url   Self-reported site URL from the X-HVH-Site header.
 */
function hvh_record_client_domain( $client_id, $raw_url ) {
	$host = wp_parse_url( esc_url_raw( (string) $raw_url ), PHP_URL_HOST );
	if ( empty( $host ) ) {
		return;
	}

	// why: the X-HVH-Site header is self-reported and spoofable. For a bound
	// client, only record hosts that pass the allow-check — otherwise one valid
	// key could seed the stored list with arbitrary hosts it isn't bound to.
	if ( ! empty( hvh_get_client_allowed_domains( $client_id ) )
		&& ! hvh_client_domain_is_allowed( $client_id, $raw_url ) ) {
		return;
	}

	$seen = get_post_meta( $client_id, 'hvh_seen_domains', true );
	if ( ! is_array( $seen ) ) {
		$seen = array();
	}

	$now  = time();
	$last = isset( $seen[ $host ] ) ? (int) $seen[ $host ] : 0;

	// Throttle: skip the write if we saw this domain within the last hour.
	if ( $last && ( $now - $last ) < HOUR_IN_SECONDS ) {
		return;
	}

	$seen[ $host ] = $now;

	// why: an unbound key accepts any host, so a spoofed X-HVH-Site could loop
	// distinct values and grow this single serialized meta row without bound.
	// Cap to the most-recent N so the array can never grow unbounded.
	$seen = hvh_cap_seen_domains( $seen, (int) apply_filters( 'hvh_max_seen_domains', HVH_MAX_SEEN_DOMAINS ) );

	update_post_meta( $client_id, 'hvh_seen_domains', $seen );

	// A single, sortable "last active" timestamp — the most recent contact from
	// any domain — used by the Clients list column and its sort.
	update_post_meta( $client_id, 'hvh_last_active', $now );
}

/**
 * Default cap on how many distinct seen-domains we retain per client. Tunable
 * via the 'hvh_max_seen_domains' filter.
 */
const HVH_MAX_SEEN_DOMAINS = 20;

/**
 * Cap a host => last-seen-timestamp map to the $max most-recently-seen entries,
 * dropping the oldest first. Preserves the array's arsort (newest-first) order.
 *
 * @param array $domains Map of host => last-seen unix timestamp.
 * @param int   $max     Maximum entries to retain.
 * @return array Capped map, ordered newest-first.
 */
function hvh_cap_seen_domains( array $domains, $max ) {
	$max = max( 1, (int) $max );

	// Newest-first, matching how the Manage/Clients views render the list, so
	// slicing keeps the most-recent hosts and drops the stalest.
	arsort( $domains );

	if ( count( $domains ) > $max ) {
		$domains = array_slice( $domains, 0, $max, true );
	}

	return $domains;
}

// The distinct domains seen are surfaced on the dedicated client Manage page
// (includes/client-page.php), not as a native-editor meta box.

/**
 * Normalize a URL or bare hostname to a comparable host.
 *
 * Lowercases and drops a leading "www." so an apex and its "www." variant match
 * — a common source of false mismatches. Returns '' when nothing host-like is
 * found.
 *
 * @param string $value A URL or hostname.
 * @return string Normalized host, or '' if none.
 */
function hvh_normalize_host( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}

	// wp_parse_url only reliably finds the host when a scheme is present.
	if ( false === strpos( $value, '//' ) ) {
		$value = 'https://' . $value;
	}

	$host = wp_parse_url( $value, PHP_URL_HOST );
	if ( empty( $host ) ) {
		return '';
	}

	$host = strtolower( $host );
	if ( 0 === strpos( $host, 'www.' ) ) {
		$host = substr( $host, 4 );
	}

	return $host;
}

/**
 * The domains a client's key is bound to, if any. An empty list means unbound —
 * the key works from any domain, which is the default.
 *
 * @param int $client_id Client post ID.
 * @return string[] Normalized allowed hosts.
 */
function hvh_get_client_allowed_domains( $client_id ) {
	$allowed = get_post_meta( $client_id, 'hvh_allowed_domains', true );
	return is_array( $allowed ) ? $allowed : array();
}

/**
 * Whether a request's self-reported site URL is allowed for this client.
 *
 * Unbound clients (no allowed domains) always pass. The X-HVH-Site header is
 * self-reported and spoofable, so this stops accidental key reuse across a
 * partner's other sites — it is not a defense against deliberate theft.
 *
 * @param int    $client_id Client post ID.
 * @param string $raw_url   Self-reported site URL from the X-HVH-Site header.
 * @return bool
 */
function hvh_client_domain_is_allowed( $client_id, $raw_url ) {
	$allowed = hvh_get_client_allowed_domains( $client_id );
	if ( empty( $allowed ) ) {
		return true; // Unbound: works from any domain.
	}

	$host = hvh_normalize_host( $raw_url );
	if ( '' === $host ) {
		return false; // Bound, but the caller reported no usable domain.
	}

	return in_array( $host, $allowed, true );
}

/**
 * Parse the admin's free-text domain input (one host or URL per line, commas
 * also accepted) into a normalized, de-duplicated list ready to store.
 *
 * @param string $raw Raw textarea value.
 * @return string[] Normalized allowed hosts.
 */
function hvh_parse_allowed_domains_input( $raw ) {
	$hosts = array();
	foreach ( preg_split( '/[\r\n,]+/', (string) $raw ) as $line ) {
		$host = hvh_normalize_host( $line );
		if ( '' !== $host ) {
			$hosts[] = $host;
		}
	}
	return array_values( array_unique( $hosts ) );
}
