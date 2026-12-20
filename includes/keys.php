<?php
/**
 * Per-client API key handling: generation, hashing, lookup, and migration.
 *
 * Keys are a show-once secret. The hub stores only a keyed hash of the key
 * (so a hub DB leak exposes no usable keys) plus a short, non-sensitive
 * fingerprint for visual verification. The plaintext is shown exactly once,
 * right after it is generated, then discarded.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get (or lazily create) the site-specific pepper used to key the hash.
 *
 * Stored once and reused. Independent of WordPress's own salts so rotating
 * those doesn't silently invalidate every client key.
 *
 * @return string
 */
function hvh_get_key_pepper() {
	$pepper = get_option( 'hvh_key_pepper' );
	if ( ! is_string( $pepper ) || '' === $pepper ) {
		$pepper = wp_generate_password( 64, true, true );
		// Autoloaded: read on every authenticated request.
		add_option( 'hvh_key_pepper', $pepper );
	}
	return $pepper;
}

/**
 * Deterministically hash an API key for storage and lookup.
 *
 * HMAC-SHA256 is one-way but, unlike bcrypt, produces a stable value we can
 * match with a meta query. The keys themselves carry ~190 bits of entropy,
 * so the hash is not brute-forceable; the pepper is defense in depth.
 *
 * @param string $key Plaintext key.
 * @return string Hex hash.
 */
function hvh_hash_key( $key ) {
	return hash_hmac( 'sha256', $key, hvh_get_key_pepper() );
}

/**
 * The non-sensitive fingerprint shown on both hub and companion so an admin
 * can confirm the same key is in place without revealing it.
 *
 * @param string $key Plaintext key.
 * @return string Last four characters.
 */
function hvh_key_fingerprint( $key ) {
	return substr( $key, -4 );
}

/**
 * Generate a fresh key for a client, store its hash + fingerprint, and stash
 * the plaintext for a single subsequent render. Any previous key stops working
 * immediately — this is also the revoke path.
 *
 * @param int $client_id Client post ID.
 * @return string The new plaintext key (caller should not persist it).
 */
function hvh_generate_client_key( $client_id ) {
	// 32 alphanumeric chars, no special characters (URL/header safe).
	$key = wp_generate_password( 32, false );

	update_post_meta( $client_id, 'hvh_api_key_hash', hvh_hash_key( $key ) );
	update_post_meta( $client_id, 'hvh_api_key_hint', hvh_key_fingerprint( $key ) );

	// Shown once on the next reveal-screen render, then discarded. Kept in a
	// short-lived, per-user transient rather than post meta so an unviewed key
	// can't be stranded in the DB, and only the admin who generated it can see it.
	$once_key = 'hvh_api_key_once_' . $client_id . '_' . get_current_user_id();
	set_transient( $once_key, $key, 5 * MINUTE_IN_SECONDS );

	// why: an expired transient stays in the database until something reads it or
	// WordPress's daily cleanup runs. This one holds a plaintext key, so remove a
	// key nobody looked at as soon as it expires.
	wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, 'hvh_expire_key_once', array( $once_key ) );

	// Drop any legacy plaintext that may still be stored.
	delete_post_meta( $client_id, 'hvh_api_key' );

	return $key;
}

/**
 * Remove a one-time key that was never viewed, once its five minutes are up.
 *
 * @param string $once_key Transient name set by hvh_generate_client_key().
 */
function hvh_expire_key_once( $once_key ) {
	delete_transient( (string) $once_key );
}
add_action( 'hvh_expire_key_once', 'hvh_expire_key_once' );

/**
 * Find the published client whose key hash matches the supplied plaintext key.
 *
 * @param string $key Plaintext key from the request.
 * @return WP_Post|null
 */
function hvh_find_client_by_key( $key ) {
	$clients = get_posts(
		array(
			'post_type'        => 'hvh_client',
			'post_status'      => 'publish',
			'numberposts'      => 1,
			'meta_key'         => 'hvh_api_key_hash',
			'meta_value'       => hvh_hash_key( $key ),
			'suppress_filters' => false,
		)
	);

	return empty( $clients ) ? null : $clients[0];
}

/**
 * On client save, generate a key when the client doesn't have one yet.
 *
 * Runs after the meta save (priority 20) and only for real saves. Fires on
 * every client-creation path (native editor and the Add Client flow). Explicit
 * regeneration is handled separately by the admin_post_hvh_regenerate_key form.
 *
 * @param int $client_id Client post ID.
 */
function hvh_handle_client_key_on_save( $client_id ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( wp_is_post_revision( $client_id ) ) {
		return;
	}
	if ( 'auto-draft' === get_post_status( $client_id ) ) {
		return;
	}

	$has_key = '' !== (string) get_post_meta( $client_id, 'hvh_api_key_hash', true );

	if ( ! $has_key ) {
		hvh_generate_client_key( $client_id );

		// Seed a sortable "last active" (0 = never connected) at creation. Sorting
		// the Clients list by that column keys on this meta, which forces an INNER
		// JOIN that silently hides any client lacking the meta; a never-connected
		// client created after the one-time backfill would otherwise vanish. This
		// runs on every client-creation path (the native editor and the Add Client
		// flow both fire save_post_hvh_client). unique=true so a real timestamp
		// written on first sync — or the backfill on a pre-existing client — is
		// never clobbered.
		add_post_meta( $client_id, 'hvh_last_active', 0, true );
	}
}
add_action( 'save_post_hvh_client', 'hvh_handle_client_key_on_save', 20 );

/**
 * One-time migration of legacy plaintext keys to the hashed model.
 *
 * Older clients stored the key in plaintext under hvh_api_key. Convert each to
 * a hash + fingerprint and drop the plaintext. Idempotent and version-gated.
 */
function hvh_maybe_upgrade() {
	$installed = get_option( 'hvh_db_version', '0' );
	if ( version_compare( $installed, '0.3.0', '>=' ) ) {
		return;
	}

	$clients = get_posts(
		array(
			'post_type'   => 'hvh_client',
			'post_status' => 'any',
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);

	foreach ( $clients as $client_id ) {
		$legacy = (string) get_post_meta( $client_id, 'hvh_api_key', true );
		$hash   = (string) get_post_meta( $client_id, 'hvh_api_key_hash', true );

		if ( '' !== $legacy && '' === $hash ) {
			update_post_meta( $client_id, 'hvh_api_key_hash', hvh_hash_key( $legacy ) );
			update_post_meta( $client_id, 'hvh_api_key_hint', hvh_key_fingerprint( $legacy ) );
		}
		// Plaintext is no longer kept once a hash exists.
		delete_post_meta( $client_id, 'hvh_api_key' );
	}

	update_option( 'hvh_db_version', '0.3.0' );
}
add_action( 'admin_init', 'hvh_maybe_upgrade' );
