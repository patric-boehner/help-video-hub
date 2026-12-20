<?php
/**
 * Hub-side embed resolution.
 *
 * The hub resolves each video's URL through oEmbed once, on save, and caches
 * the canonical iframe src plus a thumbnail, title, and duration. Clients then
 * receive clean, ready-to-render data and never call out to video providers
 * themselves. If oEmbed can't resolve a URL, we fall back to treating the
 * stored URL as a direct embed src (the original POC behaviour).
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register providers core doesn't know about (Loom). YouTube and Vimeo are
 * built-in WordPress oEmbed providers, so they resolve without registration.
 */
function hvh_register_oembed_providers() {
	wp_oembed_add_provider( 'https://www.loom.com/share/*', 'https://www.loom.com/v1/oembed', false );
	wp_oembed_add_provider( 'https://loom.com/share/*', 'https://www.loom.com/v1/oembed', false );
}
add_action( 'init', 'hvh_register_oembed_providers' );

/**
 * Normalize a pasted embed URL to a form oEmbed can resolve.
 *
 * A directly-pasted embed URL (loom.com/embed/{id}, youtube.com/embed/{id})
 * won't match a provider's share/watch pattern. Rewrite it so the embed link
 * still resolves to a thumbnail and title. Other URLs pass through unchanged.
 *
 * @param string $url Raw URL.
 * @return string
 */
function hvh_normalize_video_url( $url ) {
	// Loom embed URL → share form.
	if ( preg_match( '#^https?://(?:www\.)?loom\.com/embed/([a-z0-9]+)#i', $url, $m ) ) {
		return 'https://www.loom.com/share/' . $m[1];
	}
	// YouTube (or nocookie) embed URL → watch form, so core oEmbed resolves it.
	if ( preg_match( '#^https?://(?:www\.)?youtube(?:-nocookie)?\.com/embed/([\w-]+)#i', $url, $m ) ) {
		return 'https://www.youtube.com/watch?v=' . $m[1];
	}
	// Vimeo player embed URL → canonical form, so core oEmbed resolves it.
	if ( preg_match( '#^https?://player\.vimeo\.com/video/(\d+)#i', $url, $m ) ) {
		return 'https://vimeo.com/' . $m[1];
	}
	return $url;
}

/**
 * Rewrite a YouTube embed src to the privacy-enhanced (cookieless) host, so
 * clients always embed via youtube-nocookie.com — regardless of which YouTube
 * URL was added. Non-YouTube srcs pass through unchanged.
 *
 * @param string $embed_url Resolved iframe src.
 * @return string
 */
function hvh_youtube_nocookie( $embed_url ) {
	return (string) preg_replace(
		'#^(?:https?:)?//(?:www\.)?youtube\.com/embed/#i',
		'https://www.youtube-nocookie.com/embed/',
		$embed_url
	);
}

/**
 * Resolve a video URL to structured embed data via oEmbed.
 *
 * @param string $url Share/watch (or embed) URL.
 * @return array|null { embed_url, thumbnail, title, duration } or null on failure.
 */
function hvh_resolve_oembed( $url ) {
	if ( empty( $url ) ) {
		return null;
	}

	// A pasted embed URL still resolves: rewrite it to a resolvable form first.
	$url = hvh_normalize_video_url( $url );

	// _wp_oembed_get_object() is a private core function; guard it so a future
	// core change can never fatal the save path.
	if ( function_exists( '_wp_oembed_get_object' ) ) {
		// discover => false so we only contact known providers (Loom plus core's
		// YouTube/Vimeo). Discovery would have the hub fetch any admin-supplied
		// URL server-side — an unnecessary SSRF surface.
		$oembed   = _wp_oembed_get_object();
		$provider = $oembed->get_provider( $url, array( 'discover' => false ) );
		if ( ! $provider ) {
			return null;
		}

		$data = $oembed->fetch( $provider, $url );
		if ( ! $data || empty( $data->html ) ) {
			return null;
		}

		$html     = $data->html;
		$thumbnail = isset( $data->thumbnail_url ) ? (string) $data->thumbnail_url : '';
		$title    = isset( $data->title ) ? (string) $data->title : '';
		$duration = isset( $data->duration ) ? (int) $data->duration : 0;
	} else {
		// Fallback via the public wp_oembed_get(). It returns only embed HTML (no
		// thumbnail/title/duration), so we degrade gracefully rather than fatal.
		$html = wp_oembed_get( $url );
		if ( ! $html ) {
			return null;
		}
		$thumbnail = '';
		$title     = '';
		$duration  = 0;
	}

	// Pull the iframe src out of the returned markup so the companion can build
	// its own iframe (and run it through its domain allowlist).
	$embed_url = '';
	if ( preg_match( '/<iframe[^>]+src=("|\')([^"\']+)\1/i', $html, $m ) ) {
		$embed_url = hvh_youtube_nocookie( html_entity_decode( $m[2] ) );
	}

	return array(
		'embed_url' => $embed_url,
		'thumbnail' => $thumbnail,
		'title'     => $title,
		'duration'  => $duration,
	);
}

/**
 * On video save, resolve and cache embed data when the URL is new or changed.
 *
 * Runs at priority 20 so the URL meta (saved at the default priority) is
 * already in place.
 *
 * @param int $post_id Video post ID.
 */
function hvh_resolve_video_embed( $post_id ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( wp_is_post_revision( $post_id ) ) {
		return;
	}

	$url = (string) get_post_meta( $post_id, 'hvh_embed_url', true );

	if ( '' === $url ) {
		hvh_clear_oembed_cache( $post_id );
		return;
	}

	// Skip the network call if we already resolved this exact URL.
	if ( $url === (string) get_post_meta( $post_id, 'hvh_oembed_source', true ) ) {
		return;
	}

	$resolved = hvh_resolve_oembed( $url );
	update_post_meta( $post_id, 'hvh_oembed_source', $url );

	if ( null === $resolved ) {
		hvh_clear_oembed_cache( $post_id, false );
		return;
	}

	update_post_meta( $post_id, 'hvh_oembed_embed_url', esc_url_raw( $resolved['embed_url'] ) );
	update_post_meta( $post_id, 'hvh_oembed_thumbnail', esc_url_raw( $resolved['thumbnail'] ) );
	update_post_meta( $post_id, 'hvh_oembed_duration', (int) $resolved['duration'] );

	hvh_fill_blank_video_title( $post_id, $resolved['title'] );
}
add_action( 'save_post_hvh_video', 'hvh_resolve_video_embed', 20 );

/**
 * Give an untitled video the title its host reports (e.g. the Loom's name).
 *
 * Only a blank title is filled, so a title typed by hand always wins. This runs
 * inside save_post, so the resolver is unhooked while the post updates; the
 * nested save re-runs the other save handlers, which are idempotent.
 *
 * @param int    $post_id Video post ID.
 * @param string $title   Title from the oEmbed response.
 */
function hvh_fill_blank_video_title( $post_id, $title ) {
	$title = sanitize_text_field( $title );
	if ( '' === $title || '' !== trim( (string) get_post_field( 'post_title', $post_id ) ) ) {
		return;
	}

	remove_action( 'save_post_hvh_video', 'hvh_resolve_video_embed', 20 );
	wp_update_post(
		array(
			'ID'         => $post_id,
			'post_title' => $title,
		)
	);
	add_action( 'save_post_hvh_video', 'hvh_resolve_video_embed', 20 );
}

/**
 * Clear cached oEmbed data for a video.
 *
 * @param int  $post_id     Video post ID.
 * @param bool $clear_source Also clear the resolved-source marker (default true).
 */
function hvh_clear_oembed_cache( $post_id, $clear_source = true ) {
	delete_post_meta( $post_id, 'hvh_oembed_embed_url' );
	delete_post_meta( $post_id, 'hvh_oembed_thumbnail' );
	delete_post_meta( $post_id, 'hvh_oembed_duration' );
	// Legacy purge: hvh_oembed_title is no longer written (never read anywhere;
	// REST uses get_the_title()). This one cheap delete opportunistically clears
	// the orphaned meta from installs that stored it under the old code whenever a
	// video's cache is cleared or re-resolved. Safe to drop once no install has it.
	delete_post_meta( $post_id, 'hvh_oembed_title' );
	if ( $clear_source ) {
		delete_post_meta( $post_id, 'hvh_oembed_source' );
	}
}

/**
 * The embed src to ship for a video: the oEmbed-resolved iframe src when we
 * have one, otherwise the raw stored URL (direct-embed fallback).
 *
 * @param int $post_id Video post ID.
 * @return string
 */
function hvh_get_video_embed_src( $post_id ) {
	$resolved = (string) get_post_meta( $post_id, 'hvh_oembed_embed_url', true );
	if ( '' !== $resolved ) {
		return $resolved;
	}
	return (string) get_post_meta( $post_id, 'hvh_embed_url', true );
}

/**
 * The providers the hub supports, as an ordered slug => label map.
 *
 * Single source of truth for the three places the provider list must stay in
 * sync: the video editor's provider <select>, the save-time validation
 * allowlist, and the badge label map (see hvh_provider_label()). Order and
 * labels match the editor's dropdown.
 *
 * @return array<string,string>
 */
function hvh_supported_providers() {
	return array(
		'loom'    => 'Loom',
		'youtube' => 'YouTube',
		'vimeo'   => 'Vimeo',
		'bunny'   => 'Bunny Stream',
		'wptv'    => 'WordPress.tv',
	);
}

/**
 * A short, human-facing badge label for a provider slug (e.g. "loom" → "Loom").
 *
 * Reads from hvh_supported_providers() so labels stay in sync, with a couple of
 * badge-only overrides: the list-table badge uses the shorter "WP.TV" for
 * WordPress.tv, and the legacy "wp_tv" slug still resolves.
 *
 * @param string $provider Stored provider slug.
 * @return string
 */
function hvh_provider_label( $provider ) {
	$provider = (string) $provider;

	$overrides = array(
		'wptv'  => 'WP.TV',
		'wp_tv' => 'WP.TV',
	);
	if ( isset( $overrides[ $provider ] ) ) {
		return $overrides[ $provider ];
	}

	$providers = hvh_supported_providers();
	if ( isset( $providers[ $provider ] ) ) {
		return $providers[ $provider ];
	}

	return '' !== $provider ? ucfirst( $provider ) : '';
}
