<?php
/**
 * Plugin Name: Farida Arabic fields
 * Description: The Arabic catalog without a translation plugin (W4 #229): Arabic name and descriptions on
 *              products, categories and colors, served by the Store API when the storefront asks for `lang=ar`.
 * Version:     1.1.0
 *
 * Must-use plugin: copy to wp-content/mu-plugins/. Checked by infra/woo-staging/spike-arabic.mjs.
 *
 * One product per item, so price and stock cannot drift between languages. The English fields are
 * WooCommerce's own; the Arabic ones are meta:
 *   products            _farida_name_ar, _farida_short_description_ar, _farida_description_ar
 *   product categories  _farida_name_ar, _farida_description_ar   (term meta)
 *   colors (pa_color)   _farida_name_ar                           (term meta; the description stays the hex code)
 * Every catalog read of the storefront carries `lang=<locale>`, and so do the signed-in cart and checkout calls.
 * With `lang=ar` the Store API answers (products, categories, color terms, the cart's items) carry the Arabic
 * text wherever it is filled in, and the English text where it is not. Order history asks the catalog for the
 * names the same way (the order itself keeps the English name). Product search also matches the
 * Arabic name. Not translated: WooCommerce's own emails.
 * The importer infra/wordpress/tools/import-catalog.php fills the same keys.
 */

defined( 'ABSPATH' ) || exit;

const FARIDA_AR_NAME        = '_farida_name_ar';
const FARIDA_AR_SHORT       = '_farida_short_description_ar';
const FARIDA_AR_DESCRIPTION = '_farida_description_ar';
const FARIDA_AR_TAXONOMIES  = array( 'product_cat', 'pa_color' );

function farida_ar_meta( $type, $id, $key ) {
	$value = 'post' === $type ? get_post_meta( $id, $key, true ) : get_term_meta( $id, $key, true );
	return is_string( $value ) ? trim( $value ) : '';
}

// --- Store API answers in Arabic --------------------------------------------------------------------

/** A field of a Store API item, which may be an array or (attributes, terms) an object. */
function farida_ar_get( $item, $key ) {
	if ( is_array( $item ) ) {
		return $item[ $key ] ?? null;
	}
	return is_object( $item ) && isset( $item->$key ) ? $item->$key : null;
}

function farida_ar_set( &$item, $key, $value ) {
	if ( is_array( $item ) ) {
		$item[ $key ] = $value;
	} elseif ( is_object( $item ) ) {
		$item->$key = $value;
	}
}

/** Replaces the English text of one Store API product with its Arabic fields, where filled in. */
function farida_ar_product( $p ) {
	$id = (int) farida_ar_get( $p, 'id' );
	if ( ! $id ) {
		return $p;
	}
	if ( '' !== ( $name = farida_ar_meta( 'post', $id, FARIDA_AR_NAME ) ) && null !== farida_ar_get( $p, 'name' ) ) {
		farida_ar_set( $p, 'name', wp_kses_post( $name ) );
	}
	if ( '' !== ( $short = farida_ar_meta( 'post', $id, FARIDA_AR_SHORT ) ) && null !== farida_ar_get( $p, 'short_description' ) ) {
		farida_ar_set( $p, 'short_description', wc_format_content( wp_kses_post( $short ) ) );
	}
	if ( '' !== ( $desc = farida_ar_meta( 'post', $id, FARIDA_AR_DESCRIPTION ) ) && null !== farida_ar_get( $p, 'description' ) ) {
		farida_ar_set( $p, 'description', wc_format_content( wp_kses_post( $desc ) ) );
	}
	$categories = farida_ar_get( $p, 'categories' );
	if ( is_array( $categories ) ) {
		farida_ar_set( $p, 'categories', array_map( 'farida_ar_term', $categories ) );
	}
	$attributes = farida_ar_get( $p, 'attributes' );
	if ( is_array( $attributes ) ) {
		foreach ( $attributes as $i => $attribute ) {
			$terms = farida_ar_get( $attribute, 'terms' );
			if ( is_array( $terms ) ) {
				farida_ar_set( $attributes[ $i ], 'terms', array_map( 'farida_ar_term', $terms ) );
			}
		}
		farida_ar_set( $p, 'attributes', $attributes );
	}
	return $p;
}

/** Arabic name (and description for categories) of one term in a Store API answer. */
function farida_ar_term( $t ) {
	$term_id = (int) farida_ar_get( $t, 'id' );
	if ( ! $term_id ) {
		return $t;
	}
	if ( '' !== ( $name = farida_ar_meta( 'term', $term_id, FARIDA_AR_NAME ) ) && null !== farida_ar_get( $t, 'name' ) ) {
		farida_ar_set( $t, 'name', wp_kses_post( $name ) );
	}
	// Colors keep their description: it holds the swatch's hex code.
	$term = get_term( $term_id );
	if ( $term instanceof WP_Term && 'product_cat' === $term->taxonomy && null !== farida_ar_get( $t, 'description' )
		&& '' !== ( $desc = farida_ar_meta( 'term', $term_id, FARIDA_AR_DESCRIPTION ) ) ) {
		farida_ar_set( $t, 'description', wp_kses_post( $desc ) );
	}
	return $t;
}

add_filter( 'rest_request_after_callbacks', function ( $response, $handler, $request ) {
	if ( ! $response instanceof WP_REST_Response || $response->is_error() || 'ar' !== $request->get_param( 'lang' ) ) {
		return $response;
	}
	$route = $request->get_route();
	$data  = $response->get_data();
	if ( ! is_array( $data ) ) {
		return $response;
	}
	// The customer's cart (and every cart change, which answers with the whole cart): its items carry the
	// product id, so they get the product's Arabic name. /cart/items answers the items themselves.
	if ( 0 === strpos( $route, '/wc/store/v1/cart' ) ) {
		if ( preg_match( '#^/wc/store/v1/cart/items(/|$)#', $route ) ) {
			$is_list = array_is_list( $data );
			$items   = $is_list ? $data : array( $data );
			update_meta_cache( 'post', array_filter( array_map( fn( $i ) => (int) farida_ar_get( $i, 'id' ), $items ) ) );
			$items = array_map( 'farida_ar_product', $items );
			$response->set_data( $is_list ? $items : $items[0] );
		} elseif ( is_array( $items = farida_ar_get( $data, 'items' ) ) ) {
			update_meta_cache( 'post', array_filter( array_map( fn( $i ) => (int) farida_ar_get( $i, 'id' ), $items ) ) );
			farida_ar_set( $data, 'items', array_map( 'farida_ar_product', $items ) );
			$response->set_data( $data );
		}
		return $response;
	}
	if ( 0 !== strpos( $route, '/wc/store/v1/products' ) ) {
		return $response;
	}
	$is_list = array_is_list( $data );
	$items   = $is_list ? $data : array( $data );

	if ( preg_match( '#^/wc/store/v1/products/(categories|attributes/\d+/terms)(/|$)#', $route ) ) {
		$ids = array_filter( array_map( fn( $t ) => (int) farida_ar_get( $t, 'id' ), $items ) );
		update_meta_cache( 'term', $ids );
		$items = array_map( 'farida_ar_term', $items );
	} elseif ( preg_match( '#^/wc/store/v1/products(/[^/]+)?$#', $route ) && ! preg_match( '#^/wc/store/v1/products/(attributes|tags|brands|reviews|collection-data)#', $route ) ) {
		update_meta_cache( 'post', array_filter( array_map( fn( $p ) => (int) farida_ar_get( $p, 'id' ), $items ) ) );
		$items = array_map( 'farida_ar_product', $items );
	} else {
		return $response;
	}
	$response->set_data( $is_list ? $items : $items[0] );
	return $response;
}, 10, 3 );

// Product search also matches the Arabic name (in both languages: a visitor may type either). The Store API
// searches with its own condition, "post_title LIKE x OR sku LIKE x" (StoreApi\Utilities\ProductQuery::
// add_query_clauses, on posts_clauses); this widens exactly that condition. If WooCommerce changes it, the
// condition is not found and search stays English-only.
add_filter( 'posts_clauses', function ( $args, $wp_query ) {
	global $wpdb;
	$term = $wp_query->get( 'search' );
	if ( ! is_string( $term ) || '' === $term || empty( $args['where'] ) ) {
		return $args;
	}
	$like   = '%' . $wpdb->esc_like( $term ) . '%';
	$arabic = $wpdb->prepare(
		"{$wpdb->posts}.ID IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s)",
		FARIDA_AR_NAME,
		$like
	);
	$with_sku = $wpdb->prepare( " AND ( $wpdb->posts.post_title LIKE %s OR wc_product_meta_lookup.sku LIKE %s ) ", $like, $like );
	$title    = $wpdb->prepare( " AND $wpdb->posts.post_title LIKE %s ", $like );
	if ( false !== strpos( $args['where'], $with_sku ) ) {
		$args['where'] = str_replace( $with_sku, rtrim( substr( $with_sku, 0, -3 ) ) . " OR {$arabic} ) ", $args['where'] );
	} elseif ( false !== strpos( $args['where'], $title ) ) {
		$args['where'] = str_replace( $title, " AND ( $wpdb->posts.post_title LIKE " . $wpdb->prepare( '%s', $like ) . " OR {$arabic} ) ", $args['where'] );
	}
	return $args;
}, 11, 2 );

// --- Admin: products --------------------------------------------------------------------------------

add_action( 'add_meta_boxes_product', function () {
	add_meta_box( 'farida-arabic', 'العربية — Arabic', 'farida_ar_product_box', 'product', 'normal', 'high' );
} );

function farida_ar_product_box( $post ) {
	wp_nonce_field( 'farida_ar_product', 'farida_ar_nonce' );
	echo '<p class="description">Shown on the Arabic shop (/ar). Empty fields show the English text.</p>';
	printf(
		'<p><label for="farida_ar_name"><strong>Arabic name / الاسم</strong></label><br><input type="text" id="farida_ar_name" name="farida_ar_name" value="%s" class="widefat" dir="rtl" lang="ar"></p>',
		esc_attr( farida_ar_meta( 'post', $post->ID, FARIDA_AR_NAME ) )
	);
	echo '<p><label for="farida_ar_short"><strong>Arabic short description / وصف مختصر</strong></label></p>';
	wp_editor( farida_ar_meta( 'post', $post->ID, FARIDA_AR_SHORT ), 'farida_ar_short', array(
		'textarea_name' => 'farida_ar_short',
		'textarea_rows' => 4,
		'media_buttons' => false,
		'teeny'         => true,
		'editor_class'  => 'farida-rtl',
	) );
	echo '<p><label for="farida_ar_description"><strong>Arabic description / الوصف</strong></label></p>';
	wp_editor( farida_ar_meta( 'post', $post->ID, FARIDA_AR_DESCRIPTION ), 'farida_ar_description', array(
		'textarea_name' => 'farida_ar_description',
		'textarea_rows' => 10,
		'media_buttons' => false,
		'editor_class'  => 'farida-rtl',
	) );
}

// Right-to-left inside the Arabic editors.
add_filter( 'tiny_mce_before_init', function ( $init, $editor_id ) {
	if ( in_array( $editor_id, array( 'farida_ar_short', 'farida_ar_description' ), true ) ) {
		$init['directionality'] = 'rtl';
	}
	return $init;
}, 10, 2 );
add_action( 'admin_head', function () {
	echo '<style>textarea.farida-rtl{direction:rtl}</style>';
} );

add_action( 'save_post_product', function ( $post_id ) {
	if ( ! isset( $_POST['farida_ar_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['farida_ar_nonce'] ) ), 'farida_ar_product' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	farida_ar_save( 'post', $post_id, FARIDA_AR_NAME, sanitize_text_field( wp_unslash( $_POST['farida_ar_name'] ?? '' ) ) );
	farida_ar_save( 'post', $post_id, FARIDA_AR_SHORT, wp_kses_post( wp_unslash( $_POST['farida_ar_short'] ?? '' ) ) );
	farida_ar_save( 'post', $post_id, FARIDA_AR_DESCRIPTION, wp_kses_post( wp_unslash( $_POST['farida_ar_description'] ?? '' ) ) );
} );

/** Stores a value, or removes the key when it is empty (so "missing Arabic" stays easy to find). */
function farida_ar_save( $type, $id, $key, $value ) {
	$value = trim( (string) $value );
	if ( 'post' === $type ) {
		'' === $value ? delete_post_meta( $id, $key ) : update_post_meta( $id, $key, $value );
	} else {
		'' === $value ? delete_term_meta( $id, $key ) : update_term_meta( $id, $key, $value );
	}
}

// Product list: an "AR" column shows which products still lack an Arabic name.
add_filter( 'manage_edit-product_columns', function ( $columns ) {
	$columns['farida_ar'] = 'AR';
	return $columns;
} );
add_action( 'manage_product_posts_custom_column', function ( $column, $post_id ) {
	if ( 'farida_ar' === $column ) {
		echo '' !== farida_ar_meta( 'post', $post_id, FARIDA_AR_NAME )
			? '<span title="Arabic name filled in">✓</span>'
			: '<span title="No Arabic name yet" style="color:#b32d2e">—</span>';
	}
}, 10, 2 );

// --- Admin: categories and colors -------------------------------------------------------------------

foreach ( FARIDA_AR_TAXONOMIES as $farida_taxonomy ) {
	add_action( "{$farida_taxonomy}_add_form_fields", function () use ( $farida_taxonomy ) {
		wp_nonce_field( 'farida_ar_term', 'farida_ar_term_nonce' );
		echo '<div class="form-field"><label for="farida_ar_name">Arabic name / الاسم</label><input type="text" id="farida_ar_name" name="farida_ar_name" dir="rtl" lang="ar"><p>Shown on the Arabic shop (/ar).</p></div>';
		if ( 'product_cat' === $farida_taxonomy ) {
			echo '<div class="form-field"><label for="farida_ar_description">Arabic description / الوصف</label><textarea id="farida_ar_description" name="farida_ar_description" rows="4" dir="rtl" lang="ar"></textarea></div>';
		}
	} );
	add_action( "{$farida_taxonomy}_edit_form_fields", function ( $term ) use ( $farida_taxonomy ) {
		wp_nonce_field( 'farida_ar_term', 'farida_ar_term_nonce' );
		printf(
			'<tr class="form-field"><th scope="row"><label for="farida_ar_name">Arabic name / الاسم</label></th><td><input type="text" id="farida_ar_name" name="farida_ar_name" value="%s" dir="rtl" lang="ar"><p class="description">Shown on the Arabic shop (/ar).</p></td></tr>',
			esc_attr( farida_ar_meta( 'term', $term->term_id, FARIDA_AR_NAME ) )
		);
		if ( 'product_cat' === $farida_taxonomy ) {
			printf(
				'<tr class="form-field"><th scope="row"><label for="farida_ar_description">Arabic description / الوصف</label></th><td><textarea id="farida_ar_description" name="farida_ar_description" rows="4" dir="rtl" lang="ar">%s</textarea></td></tr>',
				esc_textarea( farida_ar_meta( 'term', $term->term_id, FARIDA_AR_DESCRIPTION ) )
			);
		}
	} );
	$farida_save_term = function ( $term_id ) use ( $farida_taxonomy ) {
		if ( ! isset( $_POST['farida_ar_term_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['farida_ar_term_nonce'] ) ), 'farida_ar_term' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_product_terms' ) ) {
			return;
		}
		farida_ar_save( 'term', $term_id, FARIDA_AR_NAME, sanitize_text_field( wp_unslash( $_POST['farida_ar_name'] ?? '' ) ) );
		if ( 'product_cat' === $farida_taxonomy ) {
			farida_ar_save( 'term', $term_id, FARIDA_AR_DESCRIPTION, wp_kses_post( wp_unslash( $_POST['farida_ar_description'] ?? '' ) ) );
		}
	};
	add_action( "created_{$farida_taxonomy}", $farida_save_term );
	add_action( "edited_{$farida_taxonomy}", $farida_save_term );
}
unset( $farida_taxonomy, $farida_save_term );
