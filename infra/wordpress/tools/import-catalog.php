<?php
/**
 * Imports the bilingual catalog sheets (categories.csv, colors.csv, products.csv + images/) into WooCommerce,
 * with the Arabic fields of farida-arabic.php (W4 #229). The sheets and their columns: catalog-import README.
 *
 *   wp eval-file import-catalog.php <folder> [dry-run]      (production: farida-import-catalog <folder> [--dry-run])
 *
 * Every row of every sheet is checked first; on any error nothing is written. Running it again updates:
 * categories by slug, colors by English name, products by SKU. A photo is uploaded once per file name and
 * reused after that (to replace a photo, give the new one a new file name).
 */

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$farida_args = isset( $args ) ? (array) $args : array();
// wp-cli keeps --options for itself, so the dry run is the plain word "dry-run".
$dry_run     = (bool) array_intersect( array( 'dry-run', '--dry-run' ), $farida_args );
$dir         = rtrim( (string) current( array_filter( $farida_args, fn( $a ) => ! in_array( $a, array( 'dry-run', '--dry-run' ), true ) ) ), '/' );
if ( '' === $dir || ! is_dir( $dir ) ) {
	WP_CLI::error( 'Usage: wp eval-file import-catalog.php <folder with the CSV sheets> [dry-run]' );
}

/** Rows of a sheet as column => value, with the line number; null when the file is absent. */
function farida_read_sheet( $path, array $required ) {
	if ( ! file_exists( $path ) ) {
		return null;
	}
	$fh     = fopen( $path, 'r' );
	$header = fgetcsv( $fh, 0, ',', '"', '' );
	if ( ! $header ) {
		WP_CLI::error( basename( $path ) . ': empty file' );
	}
	$header[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $header[0] ); // Excel's UTF-8 mark
	$header    = array_map( 'trim', $header );
	$missing   = array_diff( $required, $header );
	if ( $missing ) {
		WP_CLI::error( basename( $path ) . ': missing columns ' . implode( ', ', $missing ) . ' (keep the first row as it was)' );
	}
	$rows = array();
	$line = 1;
	while ( false !== ( $cells = fgetcsv( $fh, 0, ',', '"', '' ) ) ) {
		$line++;
		if ( array( null ) === $cells || '' === trim( implode( '', $cells ) ) ) {
			continue; // blank line
		}
		$row = array();
		foreach ( $header as $i => $col ) {
			$row[ $col ] = trim( (string) ( $cells[ $i ] ?? '' ) );
		}
		$row['_line'] = $line;
		$rows[]       = $row;
	}
	fclose( $fh );
	if ( ! mb_check_encoding( file_get_contents( $path ), 'UTF-8' ) ) {
		WP_CLI::error( basename( $path ) . ': not UTF-8. Save it as "CSV UTF-8" (the Arabic would be lost).' );
	}
	return $rows;
}

$list = fn( $s ) => array_values( array_filter( array_map( 'trim', explode( ',', $s ) ), 'strlen' ) );

$categories = farida_read_sheet( "$dir/categories.csv", array( 'slug', 'parent_slug', 'name_en', 'name_ar', 'description_en', 'description_ar', 'image' ) ) ?? array();
$colors     = farida_read_sheet( "$dir/colors.csv", array( 'name_en', 'name_ar', 'hex' ) ) ?? array();
$products   = farida_read_sheet( "$dir/products.csv", array( 'sku', 'category_slugs', 'name_en', 'name_ar', 'short_description_en', 'short_description_ar', 'description_en', 'description_ar', 'regular_price', 'sale_price', 'stock', 'colors', 'images', 'featured' ) ) ?? array();

// --- Check everything first -------------------------------------------------------------------------

$errors = array();
$err    = function ( $sheet, $row, $msg ) use ( &$errors ) {
	$errors[] = sprintf( '%s line %d: %s', $sheet, $row['_line'], $msg );
};
$image_ok = function ( $file ) use ( $dir ) {
	return preg_match( '/^[A-Za-z0-9._-]+\.(jpe?g|png|webp)$/i', $file ) && is_file( "$dir/images/$file" );
};

$cat_slugs = array();
foreach ( $categories as $c ) {
	if ( ! preg_match( '/^[a-z0-9]+(-[a-z0-9]+)*$/', $c['slug'] ) ) {
		$err( 'categories.csv', $c, "slug \"{$c['slug']}\" must be small English letters, digits and -" );
	}
	if ( isset( $cat_slugs[ $c['slug'] ] ) ) {
		$err( 'categories.csv', $c, "slug \"{$c['slug']}\" appears twice" );
	}
	if ( '' !== $c['parent_slug'] && ! isset( $cat_slugs[ $c['parent_slug'] ] ) && ! get_term_by( 'slug', $c['parent_slug'], 'product_cat' ) ) {
		$err( 'categories.csv', $c, "parent_slug \"{$c['parent_slug']}\" is not on an earlier row" );
	}
	if ( '' === $c['name_en'] || '' === $c['name_ar'] ) {
		$err( 'categories.csv', $c, 'name_en and name_ar are required' );
	}
	if ( '' !== $c['image'] && ! $image_ok( $c['image'] ) ) {
		$err( 'categories.csv', $c, "image \"{$c['image']}\" is not in images/ (or has spaces or Arabic in its name)" );
	}
	$cat_slugs[ $c['slug'] ] = true;
}

$color_names = array();
foreach ( $colors as $c ) {
	if ( '' === $c['name_en'] || '' === $c['name_ar'] ) {
		$err( 'colors.csv', $c, 'name_en and name_ar are required' );
	}
	if ( ! preg_match( '/^#[0-9A-Fa-f]{6}$/', $c['hex'] ) ) {
		$err( 'colors.csv', $c, "hex \"{$c['hex']}\" must look like #1A2B3C" );
	}
	if ( isset( $color_names[ strtolower( $c['name_en'] ) ] ) ) {
		$err( 'colors.csv', $c, "color \"{$c['name_en']}\" appears twice" );
	}
	$color_names[ strtolower( $c['name_en'] ) ] = true;
}

$skus  = array();
$price = '/^\d+(\.\d{1,2})?$/';
foreach ( $products as $p ) {
	if ( '' === $p['sku'] || preg_match( '/\s/', $p['sku'] ) ) {
		$err( 'products.csv', $p, 'sku is required, without spaces' );
	} elseif ( isset( $skus[ $p['sku'] ] ) ) {
		$err( 'products.csv', $p, "sku \"{$p['sku']}\" appears twice" );
	}
	$skus[ $p['sku'] ] = true;
	if ( '' === $p['name_en'] || '' === $p['name_ar'] ) {
		$err( 'products.csv', $p, 'name_en and name_ar are required' );
	}
	$cats = $list( $p['category_slugs'] );
	if ( ! $cats ) {
		$err( 'products.csv', $p, 'category_slugs is required' );
	}
	foreach ( $cats as $slug ) {
		if ( ! isset( $cat_slugs[ $slug ] ) && ! get_term_by( 'slug', $slug, 'product_cat' ) ) {
			$err( 'products.csv', $p, "category \"$slug\" is not in categories.csv" );
		}
	}
	if ( ! preg_match( $price, $p['regular_price'] ) ) {
		$err( 'products.csv', $p, "regular_price \"{$p['regular_price']}\" must be digits only, e.g. 1500 or 1499.50" );
	}
	if ( '' !== $p['sale_price'] && ( ! preg_match( $price, $p['sale_price'] ) || (float) $p['sale_price'] >= (float) $p['regular_price'] ) ) {
		$err( 'products.csv', $p, "sale_price \"{$p['sale_price']}\" must be digits only and lower than regular_price" );
	}
	if ( ! preg_match( '/^\d+$/', $p['stock'] ) ) {
		$err( 'products.csv', $p, "stock \"{$p['stock']}\" must be a whole number" );
	}
	foreach ( $list( $p['colors'] ) as $color ) {
		if ( ! isset( $color_names[ strtolower( $color ) ] ) && ! get_term_by( 'slug', sanitize_title( $color ), 'pa_color' ) ) {
			$err( 'products.csv', $p, "color \"$color\" is not in colors.csv" );
		}
	}
	foreach ( $list( $p['images'] ) as $file ) {
		if ( ! $image_ok( $file ) ) {
			$err( 'products.csv', $p, "image \"$file\" is not in images/ (or has spaces or Arabic in its name)" );
		}
	}
	if ( ! in_array( strtolower( $p['featured'] ), array( '', 'yes', 'no' ), true ) ) {
		$err( 'products.csv', $p, 'featured must be yes, no or empty' );
	}
	$existing = wc_get_product_id_by_sku( $p['sku'] );
	if ( $existing && 'simple' !== WC_Product_Factory::get_product_type( $existing ) ) {
		$err( 'products.csv', $p, "sku \"{$p['sku']}\" belongs to a product that is not a simple product; change it in the admin" );
	}
}

if ( $errors ) {
	foreach ( $errors as $e ) {
		WP_CLI::warning( $e );
	}
	WP_CLI::error( count( $errors ) . ' problem(s) found. Nothing was imported; fix the sheets and run again.' );
}
WP_CLI::log( sprintf( 'Checked: %d categories, %d colors, %d products. No problems.', count( $categories ), count( $colors ), count( $products ) ) );
if ( $dry_run ) {
	WP_CLI::success( 'Dry run: nothing written.' );
	return;
}

// --- Write ------------------------------------------------------------------------------------------

/** Attachment id for a photo in images/, uploading it the first time. */
function farida_image( $dir, $file ) {
	$found = get_posts( array(
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'meta_key'       => '_farida_source_file',
		'meta_value'     => $file,
		'fields'         => 'ids',
		'posts_per_page' => 1,
	) );
	if ( $found ) {
		return (int) $found[0];
	}
	$tmp = wp_tempnam( $file );
	copy( "$dir/images/$file", $tmp );
	$id = media_handle_sideload( array( 'name' => $file, 'tmp_name' => $tmp ), 0 );
	if ( is_wp_error( $id ) ) {
		@unlink( $tmp );
		WP_CLI::error( "images/$file: " . $id->get_error_message() );
	}
	update_post_meta( $id, '_farida_source_file', $file );
	return (int) $id;
}

function farida_set_meta( $type, $id, $key, $value ) {
	$value = trim( (string) $value );
	if ( 'post' === $type ) {
		'' === $value ? delete_post_meta( $id, $key ) : update_post_meta( $id, $key, $value );
	} else {
		'' === $value ? delete_term_meta( $id, $key ) : update_term_meta( $id, $key, $value );
	}
}

$counts = array( 'categories' => array( 0, 0 ), 'colors' => array( 0, 0 ), 'products' => array( 0, 0 ) );

foreach ( $categories as $c ) {
	$parent = '' === $c['parent_slug'] ? 0 : (int) get_term_by( 'slug', $c['parent_slug'], 'product_cat' )->term_id;
	$term   = get_term_by( 'slug', $c['slug'], 'product_cat' );
	$fields = array( 'slug' => $c['slug'], 'parent' => $parent, 'description' => wp_kses_post( $c['description_en'] ) );
	if ( $term ) {
		$res = wp_update_term( $term->term_id, 'product_cat', $fields + array( 'name' => sanitize_text_field( $c['name_en'] ) ) );
		$counts['categories'][1]++;
	} else {
		$res = wp_insert_term( sanitize_text_field( $c['name_en'] ), 'product_cat', $fields );
		$counts['categories'][0]++;
	}
	if ( is_wp_error( $res ) ) {
		WP_CLI::error( "categories.csv line {$c['_line']}: " . $res->get_error_message() );
	}
	$id = (int) $res['term_id'];
	farida_set_meta( 'term', $id, FARIDA_AR_NAME, sanitize_text_field( $c['name_ar'] ) );
	farida_set_meta( 'term', $id, FARIDA_AR_DESCRIPTION, wp_kses_post( $c['description_ar'] ) );
	if ( '' !== $c['image'] ) {
		update_term_meta( $id, 'thumbnail_id', farida_image( $dir, $c['image'] ) );
	}
}

if ( $colors ) {
	if ( ! wc_attribute_taxonomy_id_by_name( 'pa_color' ) ) {
		$attr = wc_create_attribute( array( 'name' => 'Color', 'slug' => 'color', 'type' => 'select', 'order_by' => 'menu_order', 'has_archives' => false ) );
		if ( is_wp_error( $attr ) ) {
			WP_CLI::error( 'Could not create the Color attribute: ' . $attr->get_error_message() );
		}
	}
	if ( ! taxonomy_exists( 'pa_color' ) ) {
		register_taxonomy( 'pa_color', array( 'product' ), array( 'hierarchical' => false, 'show_ui' => false, 'query_var' => true, 'rewrite' => false ) );
	}
	foreach ( $colors as $c ) {
		$slug = sanitize_title( $c['name_en'] );
		$term = get_term_by( 'slug', $slug, 'pa_color' );
		$res  = $term
			? wp_update_term( $term->term_id, 'pa_color', array( 'name' => sanitize_text_field( $c['name_en'] ), 'description' => strtoupper( $c['hex'] ) ) )
			: wp_insert_term( sanitize_text_field( $c['name_en'] ), 'pa_color', array( 'slug' => $slug, 'description' => strtoupper( $c['hex'] ) ) );
		if ( is_wp_error( $res ) ) {
			WP_CLI::error( "colors.csv line {$c['_line']}: " . $res->get_error_message() );
		}
		$counts['colors'][ $term ? 1 : 0 ]++;
		farida_set_meta( 'term', (int) $res['term_id'], FARIDA_AR_NAME, sanitize_text_field( $c['name_ar'] ) );
	}
}

foreach ( $products as $p ) {
	$id      = wc_get_product_id_by_sku( $p['sku'] );
	$product = $id ? wc_get_product( $id ) : new WC_Product_Simple();
	$product->set_sku( $p['sku'] );
	$product->set_name( sanitize_text_field( $p['name_en'] ) );
	$product->set_short_description( wp_kses_post( $p['short_description_en'] ) );
	$product->set_description( wp_kses_post( $p['description_en'] ) );
	$product->set_regular_price( $p['regular_price'] );
	$product->set_sale_price( $p['sale_price'] );
	$product->set_manage_stock( true );
	$product->set_stock_quantity( (int) $p['stock'] );
	$product->set_featured( 'yes' === strtolower( $p['featured'] ) );
	$product->set_status( 'publish' );
	$product->set_category_ids( array_map( fn( $s ) => (int) get_term_by( 'slug', $s, 'product_cat' )->term_id, $list( $p['category_slugs'] ) ) );

	$images = array_map( fn( $f ) => farida_image( $dir, $f ), $list( $p['images'] ) );
	$product->set_image_id( $images[0] ?? '' );
	$product->set_gallery_image_ids( array_slice( $images, 1 ) );

	$attributes = array_filter( $product->get_attributes(), fn( $a, $k ) => 'pa_color' !== $k, ARRAY_FILTER_USE_BOTH );
	$color_ids  = array_map( fn( $c ) => (int) get_term_by( 'slug', sanitize_title( $c ), 'pa_color' )->term_id, $list( $p['colors'] ) );
	if ( $color_ids ) {
		$attr = new WC_Product_Attribute();
		$attr->set_id( wc_attribute_taxonomy_id_by_name( 'pa_color' ) );
		$attr->set_name( 'pa_color' );
		$attr->set_options( $color_ids );
		$attr->set_visible( true );
		$attr->set_variation( false );
		$attributes['pa_color'] = $attr;
	}
	$product->set_attributes( $attributes );

	// On the product itself, so the Arabic is saved together with it (the webhook then sees both languages).
	foreach ( array(
		FARIDA_AR_NAME        => sanitize_text_field( $p['name_ar'] ),
		FARIDA_AR_SHORT       => wp_kses_post( $p['short_description_ar'] ),
		FARIDA_AR_DESCRIPTION => wp_kses_post( $p['description_ar'] ),
	) as $key => $value ) {
		'' === $value ? $product->delete_meta_data( $key ) : $product->update_meta_data( $key, $value );
	}
	$product->save();
	$counts['products'][ $id ? 1 : 0 ]++;
}

foreach ( $counts as $what => list( $created, $updated ) ) {
	WP_CLI::log( sprintf( '%-10s %d created, %d updated', $what, $created, $updated ) );
}
WP_CLI::success( 'Catalog imported.' );
