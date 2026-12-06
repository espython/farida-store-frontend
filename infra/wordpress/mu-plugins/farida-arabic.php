<?php
/**
 * Plugin Name: Farida Arabic fields
 * Description: The Arabic catalog without a translation plugin (W4 #229): Arabic name and descriptions on
 *              products, categories and colors, served by the Store API when the storefront asks for `lang=ar`.
 * Version:     1.3.0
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

/** Admin text in the user's language: Arabic when their admin is in Arabic (also used by farida-editor.php). */
function farida_admin_text( $en, $ar ) {
	return 0 === strpos( get_user_locale(), 'ar' ) ? $ar : $en;
}

// The product screen is Arabic first: the Arabic name above the (English) title, the Arabic descriptions
// above the English editor. Rendered in the form itself (not a meta box) so they sit where they are read.
add_action( 'edit_form_top', function ( $post ) {
	if ( 'product' !== $post->post_type ) {
		return;
	}
	wp_nonce_field( 'farida_ar_product', 'farida_ar_nonce' );
	printf(
		'<div class="farida-ar-name"><label for="farida_ar_name">%s <span style="color:#b32d2e">*</span></label><input type="text" id="farida_ar_name" name="farida_ar_name" value="%s" dir="rtl" lang="ar" autocomplete="off" placeholder="%s"></div><label class="farida-en-label" for="title">%s <span style="color:#b32d2e">*</span></label>',
		esc_html( farida_admin_text( 'Product name in Arabic', 'اسم المنتج بالعربية' ) ),
		esc_attr( farida_ar_meta( 'post', $post->ID, FARIDA_AR_NAME ) ),
		esc_attr( 'مثال: خلاط كهربائي 600 وات' ),
		esc_html( farida_admin_text( 'Product name in English', 'اسم المنتج بالإنجليزية' ) )
	);
} );

add_filter( 'enter_title_here', function ( $text, $post ) {
	return 'product' === $post->post_type ? 'e.g. Electric Blender 600W' : $text;
}, 10, 2 );

add_action( 'edit_form_after_title', function ( $post ) {
	if ( 'product' !== $post->post_type ) {
		return;
	}
	echo '<div class="farida-ar-texts">';
	printf( '<h2 class="farida-section">%s</h2>', esc_html( farida_admin_text( 'Short description in Arabic', 'وصف مختصر بالعربية' ) ) );
	printf( '<p class="description">%s</p>', esc_html( farida_admin_text( 'One or two lines shown next to the price. The English one is further down, under "Product short description".', 'سطر أو سطران يظهران بجانب السعر. الوصف المختصر بالإنجليزية في أسفل الصفحة.' ) ) );
	wp_editor( farida_ar_meta( 'post', $post->ID, FARIDA_AR_SHORT ), 'farida_ar_short', array(
		'textarea_name' => 'farida_ar_short',
		'textarea_rows' => 3,
		'media_buttons' => false,
		'teeny'         => true,
		'editor_class'  => 'farida-rtl',
	) );
	printf( '<h2 class="farida-section">%s</h2>', esc_html( farida_admin_text( 'Description in Arabic', 'الوصف بالعربية' ) ) );
	wp_editor( farida_ar_meta( 'post', $post->ID, FARIDA_AR_DESCRIPTION ), 'farida_ar_description', array(
		'textarea_name' => 'farida_ar_description',
		'textarea_rows' => 8,
		'media_buttons' => false,
		'editor_class'  => 'farida-rtl',
	) );
	printf( '</div><h2 class="farida-section">%s</h2>', esc_html( farida_admin_text( 'Description in English', 'الوصف بالإنجليزية' ) ) );
} );

// Right-to-left inside the Arabic editors.
add_filter( 'tiny_mce_before_init', function ( $init, $editor_id ) {
	if ( in_array( $editor_id, array( 'farida_ar_short', 'farida_ar_description' ), true ) ) {
		$init['directionality'] = 'rtl';
	}
	return $init;
}, 10, 2 );
add_action( 'admin_head', function () {
	echo '<style>
		textarea.farida-rtl{direction:rtl}
		.farida-ar-name{margin:0 0 14px}
		.farida-ar-name label,.farida-en-label{display:block;font-size:15px;font-weight:600;margin:0 0 6px}
		.farida-ar-name input{width:100%;font-size:1.7em;line-height:1.4;padding:6px 10px;height:auto}
		.farida-ar-texts{margin:16px 0 4px}
		h2.farida-section{font-size:15px;font-weight:600;padding:14px 0 6px!important;margin:0}
		.post-type-product #title{direction:ltr;text-align:left}
		.wp-list-table .column-farida_ar{width:16%}
		.farida-swatch{display:inline-block;width:28px;height:28px;border-radius:4px;border:1px solid #c3c4c7;vertical-align:middle}
	</style>';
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
// Product list: an Arabic name column (a red dash when it is missing), next to the English name.
add_filter( 'manage_edit-product_columns', function ( $columns ) {
	$out = array();
	foreach ( $columns as $key => $label ) {
		$out[ $key ] = $label;
		if ( 'name' === $key ) {
			$out['farida_ar'] = farida_admin_text( 'Arabic name', 'الاسم بالعربية' );
		}
	}
	return isset( $out['farida_ar'] ) ? $out : $columns + array( 'farida_ar' => farida_admin_text( 'Arabic name', 'الاسم بالعربية' ) );
} );
add_action( 'manage_product_posts_custom_column', function ( $column, $post_id ) {
	if ( 'farida_ar' === $column ) {
		$name = farida_ar_meta( 'post', $post_id, FARIDA_AR_NAME );
		echo '' !== $name
			? '<span dir="rtl" lang="ar">' . esc_html( $name ) . '</span>'
			: '<span title="' . esc_attr( farida_admin_text( 'No Arabic name yet', 'لا يوجد اسم عربي بعد' ) ) . '" style="color:#b32d2e;font-weight:600">—</span>';
	}
}, 10, 2 );

// Category and color lists: an Arabic name column; colors also show their swatch.
foreach ( FARIDA_AR_TAXONOMIES as $farida_list_taxonomy ) {
	add_filter( "manage_edit-{$farida_list_taxonomy}_columns", function ( $columns ) use ( $farida_list_taxonomy ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			if ( 'pa_color' === $farida_list_taxonomy && 'description' === $key ) {
				$out['farida_swatch'] = farida_admin_text( 'Color', 'اللون' );
				continue; // the hex code: the swatch shows it
			}
			$out[ $key ] = $label;
			if ( 'name' === $key ) {
				$out['farida_ar'] = farida_admin_text( 'Arabic name', 'الاسم بالعربية' );
			}
		}
		return $out;
	} );
	add_filter( "manage_{$farida_list_taxonomy}_custom_column", function ( $content, $column, $term_id ) {
		if ( 'farida_ar' === $column ) {
			$name = farida_ar_meta( 'term', $term_id, FARIDA_AR_NAME );
			return '' !== $name ? '<span dir="rtl" lang="ar">' . esc_html( $name ) . '</span>' : '<span style="color:#b32d2e;font-weight:600">—</span>';
		}
		if ( 'farida_swatch' === $column ) {
			$hex = trim( (string) term_description( $term_id ) );
			$hex = preg_match( '/#[0-9A-Fa-f]{6}/', wp_strip_all_tags( $hex ), $m ) ? $m[0] : '';
			return $hex ? '<span class="farida-swatch" style="background:' . esc_attr( $hex ) . '" title="' . esc_attr( $hex ) . '"></span>' : '—';
		}
		return $content;
	}, 10, 3 );
}
unset( $farida_list_taxonomy );

// On the product screen, an Arabic admin lists categories and colors by their Arabic name ("خلاطات — Blenders").
add_filter( 'get_terms', function ( $terms, $taxonomies ) {
	if ( ! is_admin() || ! function_exists( 'get_current_screen' ) || 0 !== strpos( get_user_locale(), 'ar' ) ) {
		return $terms;
	}
	$screen = get_current_screen();
	if ( ! $screen || 'post' !== $screen->base || 'product' !== $screen->post_type || ! array_intersect( (array) $taxonomies, FARIDA_AR_TAXONOMIES ) ) {
		return $terms;
	}
	return array_map( function ( $term ) {
		if ( ! $term instanceof WP_Term || ! in_array( $term->taxonomy, FARIDA_AR_TAXONOMIES, true ) ) {
			return $term;
		}
		$ar = farida_ar_meta( 'term', $term->term_id, FARIDA_AR_NAME );
		if ( '' === $ar ) {
			return $term;
		}
		$shown       = clone $term; // the cached term keeps its real name
		$shown->name = $ar . ' — ' . $term->name;
		return $shown;
	}, $terms );
}, 10, 2 );

// --- Admin: categories and colors -------------------------------------------------------------------

foreach ( FARIDA_AR_TAXONOMIES as $farida_taxonomy ) {
	add_action( "{$farida_taxonomy}_add_form_fields", function () use ( $farida_taxonomy ) {
		wp_nonce_field( 'farida_ar_term', 'farida_ar_term_nonce' );
		printf( '<div class="form-field"><label for="farida_ar_name">%s</label><input type="text" id="farida_ar_name" name="farida_ar_name" dir="rtl" lang="ar"><p>%s</p></div>', esc_html( farida_admin_text( 'Arabic name', 'الاسم بالعربية' ) ), esc_html( farida_admin_text( 'Shown on the Arabic shop (/ar).', 'يظهر في المتجر العربي.' ) ) );
		if ( 'product_cat' === $farida_taxonomy ) {
			printf( '<div class="form-field"><label for="farida_ar_description">%s</label><textarea id="farida_ar_description" name="farida_ar_description" rows="4" dir="rtl" lang="ar"></textarea></div>', esc_html( farida_admin_text( 'Arabic description', 'الوصف بالعربية' ) ) );
		}
	} );
	add_action( "{$farida_taxonomy}_edit_form_fields", function ( $term ) use ( $farida_taxonomy ) {
		wp_nonce_field( 'farida_ar_term', 'farida_ar_term_nonce' );
		printf(
			'<tr class="form-field"><th scope="row"><label for="farida_ar_name">%s</label></th><td><input type="text" id="farida_ar_name" name="farida_ar_name" value="%s" dir="rtl" lang="ar"><p class="description">%s</p></td></tr>',
			esc_html( farida_admin_text( 'Arabic name', 'الاسم بالعربية' ) ),
			esc_attr( farida_ar_meta( 'term', $term->term_id, FARIDA_AR_NAME ) ),
			esc_html( farida_admin_text( 'Shown on the Arabic shop (/ar).', 'يظهر في المتجر العربي.' ) )
		);
		if ( 'product_cat' === $farida_taxonomy ) {
			printf(
				'<tr class="form-field"><th scope="row"><label for="farida_ar_description">' . esc_html( farida_admin_text( 'Arabic description', 'الوصف بالعربية' ) ) . '</label></th><td><textarea id="farida_ar_description" name="farida_ar_description" rows="4" dir="rtl" lang="ar">%s</textarea></td></tr>',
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
