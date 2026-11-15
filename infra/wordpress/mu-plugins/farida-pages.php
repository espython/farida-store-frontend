<?php
/**
 * Plugin Name: Farida store pages
 * Description: About us and the legal and trust pages (privacy, terms, shipping, returns, FAQ) for the
 *              Farida storefront (F5 #224, #198). One "Store pages" list in the admin, one entry per page
 *              and language; the storefront reads GET /wp-json/farida/v1/pages?lang=en|ar.
 * Version:     1.0.0
 *
 * Must-use plugin: copy to wp-content/mu-plugins/ (staging: setup.sh; production: part of the image).
 * No dependencies (no ACF, no Polylang): the page and the language are fields on each entry.
 */

defined( 'ABSPATH' ) || exit;

const FARIDA_PAGE_TYPE  = 'farida_page';
const FARIDA_PAGE_KEYS  = array( 'about', 'privacy', 'terms', 'shipping', 'returns', 'faq' );
const FARIDA_PAGE_LANGS = array( 'en', 'ar' );

add_action( 'init', function () {
	register_post_type( FARIDA_PAGE_TYPE, array(
		'labels'          => array(
			'name'          => __( 'Store pages', 'farida' ),
			'singular_name' => __( 'Store page', 'farida' ),
			'add_new_item'  => __( 'Add store page', 'farida' ),
			'edit_item'     => __( 'Edit store page', 'farida' ),
			'all_items'     => __( 'All store pages', 'farida' ),
		),
		'description'     => 'About us, privacy, terms, shipping, returns and FAQ, in English and Arabic.',
		// Not public WordPress pages: only the admin list and the storefront route below.
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => true,
		'menu_position'   => 57,
		'menu_icon'       => 'dashicons-media-document',
		// Off: the classic editor (headings, paragraphs, lists, bold, links is all the storefront shows).
		'show_in_rest'    => false,
		'supports'        => array( 'title', 'editor', 'revisions' ),
		'capability_type' => 'page',
		'map_meta_cap'    => true,
	) );

	// No registered default: WordPress would then skip storing a value equal to it, and the
	// route's language filter needs the stored value.
	foreach ( array( '_farida_page_key', '_farida_lang' ) as $key ) {
		register_post_meta( FARIDA_PAGE_TYPE, $key, array(
			'type'          => 'string',
			'single'        => true,
			'show_in_rest'  => false,
			'auth_callback' => function () {
				return current_user_can( 'edit_pages' );
			},
		) );
	}
} );

function farida_page_field( $post_id, $key, $allowed ) {
	$value = get_post_meta( $post_id, $key, true );
	return in_array( $value, $allowed, true ) ? $value : null;
}

function farida_page_labels() {
	return array(
		'about'    => __( 'About us', 'farida' ),
		'privacy'  => __( 'Privacy policy', 'farida' ),
		'terms'    => __( 'Terms and conditions', 'farida' ),
		'shipping' => __( 'Shipping and delivery', 'farida' ),
		'returns'  => __( 'Returns and refunds', 'farida' ),
		'faq'      => __( 'FAQ (each question a heading, the answer below it)', 'farida' ),
	);
}

// ---------------------------------------------------------------------------
// Admin: one box with the page and the language. Title = the page heading,
// editor = the text (headings, paragraphs, lists, bold and links are shown).
// ---------------------------------------------------------------------------

add_action( 'add_meta_boxes_' . FARIDA_PAGE_TYPE, function () {
	add_meta_box( 'farida_page_details', __( 'Which page', 'farida' ), 'farida_page_box', FARIDA_PAGE_TYPE, 'side', 'high' );
} );

function farida_page_box( $post ) {
	wp_nonce_field( 'farida_page_save', 'farida_page_nonce' );
	$page = farida_page_field( $post->ID, '_farida_page_key', FARIDA_PAGE_KEYS ) ?? 'about';
	$lang = farida_page_field( $post->ID, '_farida_lang', FARIDA_PAGE_LANGS ) ?? 'en';
	echo '<p><label for="farida_page_key"><strong>' . esc_html__( 'Page', 'farida' ) . '</strong></label><br><select id="farida_page_key" name="farida_page_key" style="width:100%">';
	foreach ( farida_page_labels() as $value => $label ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $page, $value, false ), esc_html( $label ) );
	}
	echo '</select></p><p><label for="farida_page_lang"><strong>' . esc_html__( 'Language', 'farida' ) . '</strong></label><br><select id="farida_page_lang" name="farida_page_lang" style="width:100%">';
	foreach ( array( 'en' => __( 'English', 'farida' ), 'ar' => __( 'Arabic', 'farida' ) ) as $value => $label ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $lang, $value, false ), esc_html( $label ) );
	}
	echo '</select></p>';
	echo '<p class="description">' . esc_html__( 'One published entry per page and language; if there are two, the storefront shows the one changed last. The storefront shows headings, paragraphs, lists, bold text and links. Changes show within a minute.', 'farida' ) . '</p>';
}

add_action( 'save_post_' . FARIDA_PAGE_TYPE, function ( $post_id ) {
	if ( ! isset( $_POST['farida_page_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['farida_page_nonce'] ) ), 'farida_page_save' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$page = isset( $_POST['farida_page_key'] ) ? sanitize_key( wp_unslash( $_POST['farida_page_key'] ) ) : '';
	$lang = isset( $_POST['farida_page_lang'] ) ? sanitize_key( wp_unslash( $_POST['farida_page_lang'] ) ) : '';
	update_post_meta( $post_id, '_farida_page_key', in_array( $page, FARIDA_PAGE_KEYS, true ) ? $page : 'about' );
	update_post_meta( $post_id, '_farida_lang', in_array( $lang, FARIDA_PAGE_LANGS, true ) ? $lang : 'en' );
} );

add_filter( 'manage_' . FARIDA_PAGE_TYPE . '_posts_columns', function ( $cols ) {
	$date = $cols['date'] ?? null;
	unset( $cols['date'] );
	$cols['farida_page_key'] = __( 'Page', 'farida' );
	$cols['farida_lang']     = __( 'Language', 'farida' );
	if ( $date ) {
		$cols['date'] = $date;
	}
	return $cols;
} );

add_action( 'manage_' . FARIDA_PAGE_TYPE . '_posts_custom_column', function ( $col, $post_id ) {
	if ( 'farida_page_key' === $col ) {
		$key = farida_page_field( $post_id, '_farida_page_key', FARIDA_PAGE_KEYS );
		echo esc_html( $key ? farida_page_labels()[ $key ] : '—' );
	} elseif ( 'farida_lang' === $col ) {
		echo esc_html( farida_page_field( $post_id, '_farida_lang', FARIDA_PAGE_LANGS ) ?? '—' );
	}
}, 10, 2 );

// ---------------------------------------------------------------------------
// Storefront: GET /wp-json/farida/v1/pages?lang=en|ar. Published only, one per
// page (the last changed wins); public (the same text is on the public site).
// The content is HTML; the storefront keeps only text, structure and safe links.
// ---------------------------------------------------------------------------

add_action( 'rest_api_init', function () {
	register_rest_route( 'farida/v1', '/pages', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'args'                => array(
			'lang' => array(
				'required'          => true,
				'type'              => 'string',
				'enum'              => FARIDA_PAGE_LANGS,
				// Explicit: a custom sanitize callback would skip the enum check.
				'validate_callback' => 'rest_validate_request_arg',
			),
		),
		'callback'            => 'farida_pages_response',
	) );
} );

function farida_pages_response( WP_REST_Request $request ) {
	$posts = get_posts( array(
		'post_type'        => FARIDA_PAGE_TYPE,
		'post_status'      => 'publish',
		'posts_per_page'   => 100,
		'orderby'          => 'modified',
		'order'            => 'DESC',
		'suppress_filters' => false,
		'meta_query'       => array(
			array(
				'key'   => '_farida_lang',
				'value' => $request->get_param( 'lang' ),
			),
		),
	) );
	$out = array();
	foreach ( $posts as $post ) {
		$key = farida_page_field( $post->ID, '_farida_page_key', FARIDA_PAGE_KEYS );
		// Newest first: the first entry for a page wins.
		if ( ! $key || isset( $out[ $key ] ) ) {
			continue;
		}
		$out[ $key ] = array(
			'key'      => $key,
			'title'    => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
			// kses drops <script>/<style> tags but keeps their text: drop the whole element first.
			'content'  => wp_kses_post( wpautop( preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $post->post_content ) ) ),
			'modified' => get_post_modified_time( 'c', true, $post ),
		);
	}
	$response = rest_ensure_response( array_values( $out ) );
	$response->header( 'Cache-Control', 'public, max-age=60' );
	return $response;
}
