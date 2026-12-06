<?php
/**
 * Plugin Name: Farida contact details
 * Description: The shop's contact details, edited in WordPress and shown by the storefront (footer and
 *              contact page): support phone, WhatsApp, email, address, opening hours, map location and
 *              social links.
 * Version:     1.0.0
 *
 * Must-use plugin: copy to wp-content/mu-plugins/. Checked by infra/woo-staging/spike-store-info.mjs.
 *
 * - Admin: "Contact details / معلومات التواصل" (menu), for anyone who can manage WooCommerce (the owner, shop
 *   managers); not the product editor. Every field is optional: the storefront shows what is filled in.
 * - The storefront reads GET /wp-json/farida/v1/contact-info (public, both languages, cached a minute).
 * - Checked on save: phone numbers 6–15 digits (spaces, dashes and a leading + allowed), a valid email, map
 *   coordinates within range, social links https:// on facebook.com, instagram.com or tiktok.com. Anything
 *   else is not saved and the screen says why.
 */

defined( 'ABSPATH' ) || exit;

const FARIDA_STORE_INFO = 'farida_store_info';
const FARIDA_SOCIAL     = array(
	'facebook'  => array( 'facebook.com', 'fb.com' ),
	'instagram' => array( 'instagram.com' ),
	'tiktok'    => array( 'tiktok.com' ),
);

/** Admin text in the user's language (farida-arabic.php defines the shared one). */
function farida_info_text( $en, $ar ) {
	return function_exists( 'farida_admin_text' ) ? farida_admin_text( $en, $ar ) : $en;
}

function farida_store_info() {
	$saved = get_option( FARIDA_STORE_INFO, array() );
	$keys  = array( 'phone', 'whatsapp', 'email', 'address_en', 'address_ar', 'hours_en', 'hours_ar', 'map', 'facebook', 'instagram', 'tiktok' );
	return array_merge( array_fill_keys( $keys, '' ), is_array( $saved ) ? $saved : array() );
}

// --- Checks ------------------------------------------------------------------------------------------

function farida_info_phone( $value ) {
	$value = trim( preg_replace( '/[\s\-\.]+/', ' ', (string) $value ) );
	return preg_match( '/^\+?\d[\d ]{4,18}\d$/', $value ) && strlen( preg_replace( '/\D/', '', $value ) ) >= 6 && strlen( preg_replace( '/\D/', '', $value ) ) <= 15 ? $value : null;
}

/** "30.0444, 31.2357" → normalised, or null. */
function farida_info_map( $value ) {
	if ( ! preg_match( '/^\s*(-?\d{1,2}(?:\.\d+)?)\s*[,،]\s*(-?\d{1,3}(?:\.\d+)?)\s*$/u', (string) $value, $m ) ) {
		return null;
	}
	$lat = (float) $m[1];
	$lng = (float) $m[2];
	return abs( $lat ) <= 90 && abs( $lng ) <= 180 ? sprintf( '%.6F, %.6F', $lat, $lng ) : null;
}

function farida_info_social( $value, $network ) {
	$url  = esc_url_raw( trim( (string) $value ), array( 'https' ) );
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	foreach ( FARIDA_SOCIAL[ $network ] as $allowed ) {
		if ( $host === $allowed || str_ends_with( $host, '.' . $allowed ) ) {
			return $url;
		}
	}
	return null;
}

function farida_info_sanitize( $input ) {
	$input = is_array( $input ) ? wp_unslash( $input ) : array();
	$out   = farida_store_info();
	$error = function ( $field, $en, $ar ) {
		add_settings_error( FARIDA_STORE_INFO, "farida_$field", farida_info_text( $en, $ar ) );
	};
	foreach ( array( 'phone', 'whatsapp' ) as $field ) {
		$raw = trim( (string) ( $input[ $field ] ?? '' ) );
		if ( '' === $raw ) {
			$out[ $field ] = '';
		} elseif ( null !== ( $ok = farida_info_phone( $raw ) ) ) {
			$out[ $field ] = $ok;
		} else {
			$error( $field, "Not saved: \"$raw\" is not a phone number (digits only, e.g. 01012345678).", "لم يُحفظ: «{$raw}» ليس رقم هاتف (أرقام فقط، مثل 01012345678)." );
		}
	}
	$email = trim( (string) ( $input['email'] ?? '' ) );
	if ( '' === $email || is_email( $email ) ) {
		$out['email'] = $email ? sanitize_email( $email ) : '';
	} else {
		$error( 'email', "Not saved: \"$email\" is not an email address.", "لم يُحفظ: «{$email}» ليس بريدًا إلكترونيًا." );
	}
	foreach ( array( 'address_en', 'address_ar', 'hours_en', 'hours_ar' ) as $field ) {
		$out[ $field ] = sanitize_textarea_field( (string) ( $input[ $field ] ?? '' ) );
	}
	$map = trim( (string) ( $input['map'] ?? '' ) );
	if ( '' === $map ) {
		$out['map'] = '';
	} elseif ( null !== ( $ok = farida_info_map( $map ) ) ) {
		$out['map'] = $ok;
	} else {
		$error( 'map', "Not saved: the map location must look like 30.0444, 31.2357.", 'لم يُحفظ: موقع الخريطة يجب أن يكون مثل 30.0444, 31.2357.' );
	}
	foreach ( array_keys( FARIDA_SOCIAL ) as $network ) {
		$raw = trim( (string) ( $input[ $network ] ?? '' ) );
		if ( '' === $raw ) {
			$out[ $network ] = '';
		} elseif ( null !== ( $ok = farida_info_social( $raw, $network ) ) ) {
			$out[ $network ] = $ok;
		} else {
			$error( $network, "Not saved: the $network link must start with https:// and be on $network.", "لم يُحفظ: رابط $network يجب أن يبدأ بـ https:// ويكون على $network." );
		}
	}
	return $out;
}

// --- Admin -------------------------------------------------------------------------------------------

add_action( 'admin_init', function () {
	register_setting( FARIDA_STORE_INFO, FARIDA_STORE_INFO, array( 'type' => 'array', 'sanitize_callback' => 'farida_info_sanitize', 'default' => array() ) );
} );
// options.php asks for manage_options by default; shop managers may edit these.
add_filter( 'option_page_capability_' . FARIDA_STORE_INFO, fn() => 'manage_woocommerce' );

add_action( 'admin_menu', function () {
	add_menu_page(
		farida_info_text( 'Contact details', 'معلومات التواصل' ),
		farida_info_text( 'Contact details', 'معلومات التواصل' ),
		'manage_woocommerce',
		'farida-store-info',
		'farida_info_screen',
		'dashicons-phone',
		57
	);
} );

function farida_info_screen() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$v     = farida_store_info();
	$field = function ( $key, $label, $help = '', $type = 'text', $dir = 'ltr' ) use ( $v ) {
		$name = FARIDA_STORE_INFO . "[$key]";
		echo '<tr><th scope="row"><label for="farida_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		if ( 'textarea' === $type ) {
			printf( '<textarea id="farida_%1$s" name="%2$s" rows="3" class="large-text" dir="%3$s">%4$s</textarea>', esc_attr( $key ), esc_attr( $name ), esc_attr( $dir ), esc_textarea( $v[ $key ] ) );
		} else {
			printf( '<input id="farida_%1$s" name="%2$s" type="%3$s" value="%4$s" class="regular-text" dir="%5$s">', esc_attr( $key ), esc_attr( $name ), esc_attr( $type ), esc_attr( $v[ $key ] ), esc_attr( $dir ) );
		}
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	};
	echo '<div class="wrap"><h1>' . esc_html( farida_info_text( 'Contact details', 'معلومات التواصل' ) ) . '</h1>';
	echo '<p>' . esc_html( farida_info_text( 'Shown in the shop footer and on the contact page. Leave a field empty to hide it.', 'تظهر في أسفل المتجر وفي صفحة «تواصل معنا». اترك الخانة فارغة لإخفائها.' ) ) . '</p>';
	settings_errors( FARIDA_STORE_INFO );
	echo '<form method="post" action="options.php">';
	settings_fields( FARIDA_STORE_INFO );
	echo '<h2>' . esc_html( farida_info_text( 'Phone and email', 'الهاتف والبريد' ) ) . '</h2><table class="form-table" role="presentation">';
	$field( 'phone', farida_info_text( 'Customer support phone', 'رقم خدمة العملاء' ), farida_info_text( 'e.g. 01012345678', 'مثال: 01012345678' ), 'tel' );
	$field( 'whatsapp', farida_info_text( 'WhatsApp number', 'رقم واتساب' ), farida_info_text( 'Leave empty if there is no WhatsApp. Can be the same as the phone.', 'اتركه فارغًا إذا لم يكن هناك واتساب. يمكن أن يكون نفس رقم الهاتف.' ), 'tel' );
	$field( 'email', farida_info_text( 'Support email', 'بريد خدمة العملاء' ), '', 'email' );
	echo '</table><h2>' . esc_html( farida_info_text( 'Store or showroom', 'المحل أو المعرض' ) ) . '</h2><table class="form-table" role="presentation">';
	$field( 'address_ar', farida_info_text( 'Address in Arabic', 'العنوان بالعربية' ), '', 'textarea', 'rtl' );
	$field( 'address_en', farida_info_text( 'Address in English', 'العنوان بالإنجليزية' ), '', 'textarea' );
	$field( 'hours_ar', farida_info_text( 'Opening hours in Arabic', 'مواعيد العمل بالعربية' ), farida_info_text( 'One line per row, e.g. "Sun–Thu: 10:00–22:00".', 'سطر لكل فترة، مثل «الأحد–الخميس: 10:00–22:00».' ), 'textarea', 'rtl' );
	$field( 'hours_en', farida_info_text( 'Opening hours in English', 'مواعيد العمل بالإنجليزية' ), '', 'textarea' );
	$field( 'map', farida_info_text( 'Map location', 'موقع الخريطة' ), farida_info_text( 'In Google Maps, right-click the place and click the numbers at the top to copy them, then paste here, e.g. 30.0444, 31.2357.', 'في خرائط جوجل اضغط بزر الفأرة الأيمن على المكان، ثم اضغط على الأرقام في أعلى القائمة لنسخها، والصقها هنا. مثال: 30.0444, 31.2357' ) );
	echo '</table><h2>' . esc_html( farida_info_text( 'Social media', 'التواصل الاجتماعي' ) ) . '</h2><table class="form-table" role="presentation">';
	$field( 'facebook', 'Facebook', 'https://www.facebook.com/…', 'url' );
	$field( 'instagram', 'Instagram', 'https://www.instagram.com/…', 'url' );
	$field( 'tiktok', 'TikTok', 'https://www.tiktok.com/@…', 'url' );
	echo '</table>';
	submit_button();
	echo '</form></div>';
}

// --- Storefront route --------------------------------------------------------------------------------

add_action( 'rest_api_init', function () {
	register_rest_route( 'farida/v1', '/contact-info', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function () {
			$v   = farida_store_info();
			$map = null;
			if ( '' !== $v['map'] && preg_match( '/^(-?[\d.]+), (-?[\d.]+)$/', $v['map'], $m ) ) {
				$map = array( 'lat' => (float) $m[1], 'lng' => (float) $m[2] );
			}
			$response = new WP_REST_Response( array(
				'phone'    => $v['phone'],
				'whatsapp' => $v['whatsapp'],
				'email'    => $v['email'],
				'address'  => array( 'en' => $v['address_en'], 'ar' => $v['address_ar'] ),
				'hours'    => array( 'en' => $v['hours_en'], 'ar' => $v['hours_ar'] ),
				'map'      => $map,
				'social'   => array( 'facebook' => $v['facebook'], 'instagram' => $v['instagram'], 'tiktok' => $v['tiktok'] ),
			) );
			$response->header( 'Cache-Control', 'public, max-age=60' );
			return $response;
		},
	) );
} );
