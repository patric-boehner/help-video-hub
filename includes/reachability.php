<?php
/**
 * Warns the hub owner when this site can't be reached by its client sites.
 *
 * A password prompt in front of the site (server HTTP auth, an access gateway,
 * a "coming soon" gate) answers every request — including the one companions
 * make for their videos — before WordPress runs. Nothing on the hub can see
 * that happening, so without this check the failure is only ever visible from
 * the client end, which is the wrong place to find out.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ask this site for its own videos endpoint and see what answers.
 *
 * No API key is sent: the hub's own handler replies 401 with a JSON body, which
 * is a healthy result here — it proves the request reached WordPress. What we're
 * looking for is a 401 carrying WWW-Authenticate, which means something in front
 * of the site answered instead.
 *
 * @return bool Whether the endpoint is blocked by a password prompt.
 */
function hvh_endpoint_is_blocked() {
	$response = wp_remote_get(
		rest_url( 'hvh/v1/status' ),
		array(
			'timeout'   => 5,
			'sslverify' => 'local' !== wp_get_environment_type(),
		)
	);

	if ( is_wp_error( $response ) ) {
		return false; // Can't tell — say nothing rather than cry wolf.
	}

	if ( 401 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return false;
	}

	$challenge = wp_remote_retrieve_header( $response, 'www-authenticate' );
	if ( is_array( $challenge ) ) {
		$challenge = implode( ' ', $challenge );
	}

	return '' !== trim( (string) $challenge );
}

/**
 * Re-run the check at most once an hour, and only while a hub screen is open.
 *
 * @return bool Whether the endpoint is blocked.
 */
function hvh_endpoint_blocked_cached() {
	$cached = get_transient( 'hvh_endpoint_blocked' );
	if ( false !== $cached ) {
		return (bool) $cached;
	}

	$blocked = hvh_endpoint_is_blocked();

	// Stored as 1/0 rather than true/false: a false transient is indistinguishable
	// from a missing one, which would re-run the check on every page load.
	set_transient( 'hvh_endpoint_blocked', $blocked ? 1 : 0, HOUR_IN_SECONDS );

	return $blocked;
}

/**
 * Whether the current screen belongs to the hub.
 *
 * @return bool
 */
function hvh_is_hub_screen() {
	$screen = get_current_screen();
	if ( ! $screen ) {
		return false;
	}

	if ( in_array( $screen->post_type, array( 'hvh_video', 'hvh_client' ), true ) ) {
		return true;
	}

	return false !== strpos( $screen->id, 'hvh-' );
}

/**
 * Tell the hub owner their client sites are locked out.
 */
function hvh_endpoint_blocked_notice() {
	if ( ! current_user_can( 'manage_options' ) || ! hvh_is_hub_screen() ) {
		return;
	}

	if ( ! hvh_endpoint_blocked_cached() ) {
		return;
	}

	printf(
		'<div class="notice notice-warning"><p>%s</p></div>',
		esc_html__( 'Client sites can’t reach this site to get their videos, because it asks for a username and password first. Ask your host to let /wp-json/hvh/v1/ through without it, or give each client those details to enter on their Help Videos settings page.', 'help-video-hub' )
	);
}
add_action( 'admin_notices', 'hvh_endpoint_blocked_notice' );
