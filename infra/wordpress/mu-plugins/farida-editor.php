<?php
/**
 * Plugin Name: Farida product editor
 * Description: A simple, Arabic-first wp-admin for the person who enters the catalog (W4 #229): the
 *              "Product editor" role, a trimmed product screen, publish checks, and easier category and
 *              color screens.
 * Version:     1.2.0
 *
 * Must-use plugin: copy to wp-content/mu-plugins/. Works with farida-arabic.php (the Arabic fields).
 *
 * - Role `farida_catalog_editor` ("محرر المنتجات"): products, product categories, colors and photos only.
 *   No orders, customers, settings, users, plugins or pages. Create the account with the Arabic admin:
 *   wp user create <login> <email> --role=farida_catalog_editor --porcelain, then wp user meta update <id> locale ar
 * - Publish check (every staff member, from the product screen): a product goes live only with an Arabic
 *   name, an English name, a price, a category and a photo; otherwise it is kept as a draft and an
 *   Arabic (or English) message lists what is missing.
 * - For the editor role: no product types other than simple, no shipping / linked products / advanced tabs,
 *   no tags or brands.
 * - For the editor and shop managers (not administrators): colors are ticked in a Colors box (swatch, Arabic
 *   and English name) that sets the product's Color attribute, instead of the attributes tab, which invites
 *   free-text attributes the shop cannot filter on. Saving from that screen keeps only the Color attribute.
 * - Category and color screens: the Arabic name comes first, the built-in name is labelled as the English
 *   one, and colors get a color picker instead of a typed hex code.
 */

defined( 'ABSPATH' ) || exit;

const FARIDA_EDITOR_ROLE         = 'farida_catalog_editor';
const FARIDA_EDITOR_ROLE_VERSION = '1';

/** Shop staff who pick colors in the Colors box (no attributes tab): the product editor and shop managers. */
function farida_uses_colors_box() {
	$user = wp_get_current_user();
	return $user->exists() && array_intersect( array( FARIDA_EDITOR_ROLE, 'shop_manager' ), (array) $user->roles ) && ! current_user_can( 'manage_options' );
}

function farida_is_catalog_editor() {
	$user = wp_get_current_user();
	return $user->exists() && in_array( FARIDA_EDITOR_ROLE, (array) $user->roles, true );
}

// --- The role -----------------------------------------------------------------------------------------

add_action( 'init', function () {
	if ( get_option( 'farida_editor_role_version' ) === FARIDA_EDITOR_ROLE_VERSION && get_role( FARIDA_EDITOR_ROLE ) ) {
		return;
	}
	remove_role( FARIDA_EDITOR_ROLE );
	add_role( FARIDA_EDITOR_ROLE, 'محرر المنتجات — Product editor', array(
		'read'                      => true,
		'view_admin_dashboard'      => true, // WooCommerce lets only these into wp-admin
		'upload_files'              => true,
		'edit_products'             => true,
		'edit_published_products'   => true,
		'edit_others_products'      => true,
		'edit_private_products'     => true,
		'read_private_products'     => true,
		'publish_products'          => true,
		'delete_products'           => true,
		'delete_published_products' => true,
		'delete_others_products'    => true,
		'manage_product_terms'      => true, // categories and the Color attribute's terms
		'edit_product_terms'        => true,
		'delete_product_terms'      => true,
		'assign_product_terms'      => true,
	) );
	update_option( 'farida_editor_role_version', FARIDA_EDITOR_ROLE_VERSION );
} );

// WordPress sends users who cannot edit blog posts to their profile after signing in: send the editor to
// the dashboard, which says where to start.
add_filter( 'login_redirect', function ( $redirect_to, $requested, $user ) {
	// After this filter wp-login.php swaps the plain admin URL for profile.php; index.php is left alone.
	$to_admin_home = '' === $redirect_to || admin_url() === $redirect_to || false !== strpos( $redirect_to, 'profile.php' );
	if ( $user instanceof WP_User && in_array( FARIDA_EDITOR_ROLE, (array) $user->roles, true ) && $to_admin_home ) {
		return admin_url( 'index.php' );
	}
	return $redirect_to;
}, 10, 3 );

// The dashboard says where to start.
add_action( 'wp_dashboard_setup', function () {
	if ( ! farida_is_catalog_editor() ) {
		return;
	}
	remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );
	remove_meta_box( 'dashboard_quick_press', 'dashboard', 'side' );
	remove_meta_box( 'dashboard_site_health', 'dashboard', 'normal' );
	remove_meta_box( 'dashboard_activity', 'dashboard', 'normal' );
	wp_add_dashboard_widget( 'farida_editor_start', 'ابدأ من هنا', function () {
		printf(
			'<p style="font-size:15px"><a class="button button-primary button-hero" href="%s">إضافة منتج جديد</a></p><ul style="font-size:14px;list-style:disc;margin-inline-start:20px"><li><a href="%s">كل المنتجات</a></li><li><a href="%s">التصنيفات</a></li><li><a href="%s">الألوان</a></li></ul>',
			esc_url( admin_url( 'post-new.php?post_type=product' ) ),
			esc_url( admin_url( 'edit.php?post_type=product' ) ),
			esc_url( admin_url( 'edit-tags.php?taxonomy=product_cat&post_type=product' ) ),
			esc_url( admin_url( 'edit-tags.php?taxonomy=pa_color&post_type=product' ) )
		);
	} );
} );

// --- Product screen: only what the editor needs ---------------------------------------------------------

add_filter( 'product_type_selector', function ( $types ) {
	return farida_is_catalog_editor() ? array_intersect_key( $types, array( 'simple' => true ) ) : $types;
} );
add_filter( 'product_type_options', function ( $options ) {
	return farida_is_catalog_editor() ? array() : $options; // virtual, downloadable
} );
add_filter( 'woocommerce_product_data_tabs', function ( $tabs ) {
	if ( farida_is_catalog_editor() ) {
		unset( $tabs['shipping'], $tabs['linked_product'], $tabs['advanced'], $tabs['variations'] );
	}
	if ( farida_uses_colors_box() ) {
		// Colors come from the Colors box: the attributes tab invites free-text attributes the shop cannot filter on.
		unset( $tabs['attribute'] );
	}
	return $tabs;
} );
add_action( 'admin_menu', function () {
	if ( farida_is_catalog_editor() ) {
		remove_submenu_page( 'edit.php?post_type=product', 'edit-tags.php?taxonomy=product_tag&amp;post_type=product' );
		remove_submenu_page( 'edit.php?post_type=product', 'edit-tags.php?taxonomy=product_brand&amp;post_type=product' );
	}
}, 999 );
add_filter( 'manage_edit-product_columns', function ( $columns ) {
	if ( farida_is_catalog_editor() ) {
		unset( $columns['product_tag'], $columns['taxonomy-product_brand'] );
	}
	return $columns;
}, 20 );
add_action( 'add_meta_boxes_product', function () {
	if ( farida_uses_colors_box() ) {
		add_meta_box( 'farida-colors', farida_admin_text( 'Colors', 'الألوان' ), 'farida_colors_box', 'product', 'side', 'default' );
	}
	if ( farida_is_catalog_editor() ) {
		remove_meta_box( 'product_branddiv', 'product', 'side' );
		remove_meta_box( 'tagsdiv-product_tag', 'product', 'side' );
		remove_meta_box( 'postcustom', 'product', 'normal' );
		remove_meta_box( 'slugdiv', 'product', 'normal' );
	}
}, 99 );

/** The editor's Colors box: one checkbox per shop color, with its swatch and both names. */
function farida_colors_box( $post ) {
	wp_nonce_field( 'farida_colors', 'farida_colors_nonce' );
	$product = wc_get_product( $post->ID );
	$current = array();
	if ( $product && ( $attr = $product->get_attributes()['pa_color'] ?? null ) instanceof WC_Product_Attribute ) {
		$current = array_map( 'intval', $attr->get_options() );
	}
	$ids = taxonomy_exists( 'pa_color' ) ? get_terms( array( 'taxonomy' => 'pa_color', 'hide_empty' => false, 'fields' => 'ids' ) ) : array();
	if ( ! $ids || is_wp_error( $ids ) ) {
		printf( '<p>%s</p>', esc_html( farida_admin_text( 'No colors yet.', 'لا توجد ألوان بعد.' ) ) );
	}
	echo '<ul style="margin:0">';
	foreach ( (array) $ids as $id ) {
		$term = get_term( (int) $id );
		if ( ! $term instanceof WP_Term ) {
			continue;
		}
		$hex = preg_match( '/#[0-9A-Fa-f]{6}/', (string) $term->description, $m ) ? $m[0] : '#ffffff';
		$ar  = farida_ar_meta( 'term', $term->term_id, FARIDA_AR_NAME );
		printf(
			'<li><label style="display:flex;align-items:center;gap:8px;padding:3px 0"><input type="checkbox" name="farida_colors[]" value="%d"%s><span class="farida-swatch" style="background:%s;width:20px;height:20px"></span>%s</label></li>',
			(int) $term->term_id,
			checked( in_array( (int) $term->term_id, $current, true ), true, false ),
			esc_attr( $hex ),
			esc_html( '' !== $ar ? $ar . ' — ' . $term->name : $term->name )
		);
	}
	echo '</ul>';
	printf(
		'<p><a href="%s" target="_blank" rel="noopener">%s</a></p>',
		esc_url( admin_url( 'edit-tags.php?taxonomy=pa_color&post_type=product' ) ),
		esc_html( farida_admin_text( '+ Add a new color', '+ إضافة لون جديد' ) )
	);
}

// The ticked colors become the product's Color attribute (WooCommerce has just read the form, without the
// attributes tab, into the product; this runs before it is saved).
add_action( 'woocommerce_admin_process_product_object', function ( $product ) {
	if ( ! farida_uses_colors_box() || ! isset( $_POST['farida_colors_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['farida_colors_nonce'] ) ), 'farida_colors' ) ) {
		return;
	}
	$ids = array_values( array_filter( array_map( 'intval', (array) wp_unslash( $_POST['farida_colors'] ?? array() ) ), function ( $id ) {
		$term = get_term( $id );
		return $term instanceof WP_Term && 'pa_color' === $term->taxonomy;
	} ) );
	$attributes = array_filter( $product->get_attributes(), fn( $a, $key ) => 'pa_color' !== $key, ARRAY_FILTER_USE_BOTH );
	if ( $ids ) {
		$color = new WC_Product_Attribute();
		$color->set_id( wc_attribute_taxonomy_id_by_name( 'pa_color' ) );
		$color->set_name( 'pa_color' );
		$color->set_options( $ids );
		$color->set_visible( true );
		$color->set_variation( false );
		$attributes['pa_color'] = $color;
	}
	$product->set_attributes( $attributes );
} );

// --- Publish check -----------------------------------------------------------------------------------

/** What a product still needs before it can be published, in the user's language. */
function farida_publish_gaps( $post_id ) {
	$gaps = array();
	if ( '' === trim( (string) get_post_meta( $post_id, FARIDA_AR_NAME, true ) ) ) {
		$gaps[] = farida_admin_text( 'the Arabic name', 'الاسم بالعربية' );
	}
	if ( '' === trim( get_post_field( 'post_title', $post_id ) ) ) {
		$gaps[] = farida_admin_text( 'the English name', 'الاسم بالإنجليزية' );
	}
	if ( '' === (string) get_post_meta( $post_id, '_regular_price', true ) ) {
		$gaps[] = farida_admin_text( 'the price (General tab)', 'السعر (تبويب «عام»)' );
	}
	$uncategorized = (int) get_option( 'default_product_cat' );
	$categories    = array_diff( wp_get_post_terms( $post_id, 'product_cat', array( 'fields' => 'ids' ) ), array( $uncategorized ) );
	if ( ! $categories ) {
		$gaps[] = farida_admin_text( 'a category (Product categories box)', 'التصنيف (مربع «تصنيفات المنتج»)' );
	}
	if ( ! get_post_thumbnail_id( $post_id ) ) {
		$gaps[] = farida_admin_text( 'the product photo', 'صورة المنتج' );
	}
	return $gaps;
}

// After WooCommerce and farida-arabic have saved the form: a product that is not complete stays a draft.
// On save_post, late: save_post_product runs before WooCommerce stores the price (its save is on save_post).
add_action( 'save_post', function ( $post_id, $post ) {
	static $running = false;
	if ( 'product' !== $post->post_type ) {
		return;
	}
	if ( $running || ! isset( $_POST['farida_ar_nonce'] ) || wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return; // only the product screen's own save (not imports, REST or quick edit)
	}
	// WooCommerce ticks "Uncategorized" by default: once a real category is chosen, drop it.
	$uncategorized = (int) get_option( 'default_product_cat' );
	$chosen        = wp_get_post_terms( $post_id, 'product_cat', array( 'fields' => 'ids' ) );
	if ( $uncategorized && in_array( $uncategorized, $chosen, true ) && count( $chosen ) > 1 ) {
		wp_remove_object_terms( $post_id, $uncategorized, 'product_cat' );
	}
	if ( 'publish' !== $post->post_status ) {
		return;
	}
	$gaps = farida_publish_gaps( $post_id );
	if ( ! $gaps ) {
		return;
	}
	$running = true;
	wp_update_post( array( 'ID' => $post_id, 'post_status' => 'draft' ) );
	$running = false;
	set_transient( 'farida_publish_gaps_' . get_current_user_id(), $gaps, 120 );
	add_filter( 'redirect_post_location', fn( $location ) => add_query_arg( 'message', 10, remove_query_arg( 'message', $location ) ) ); // "draft updated"
}, 1000, 2 );

add_action( 'admin_notices', function () {
	$key  = 'farida_publish_gaps_' . get_current_user_id();
	$gaps = get_transient( $key );
	if ( ! $gaps ) {
		return;
	}
	delete_transient( $key );
	printf(
		'<div class="notice notice-error"><p style="font-size:15px"><strong>%s</strong></p><ul style="list-style:disc;margin-inline-start:20px;font-size:14px">%s</ul><p>%s</p></div>',
		esc_html( farida_admin_text( 'Not published: the product was saved as a draft. Still missing:', 'لم يُنشر المنتج: تم حفظه كمسودة. ما زال ينقصه:' ) ),
		implode( '', array_map( fn( $g ) => '<li>' . esc_html( $g ) . '</li>', $gaps ) ),
		esc_html( farida_admin_text( 'Fill them in, then click Publish again.', 'أكمل هذه البيانات ثم اضغط «نشر» مرة أخرى.' ) )
	);
} );

// --- Category and color screens ------------------------------------------------------------------------

add_action( 'admin_footer', function () {
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->base, array( 'edit-tags', 'term' ), true ) || ! in_array( $screen->taxonomy, FARIDA_AR_TAXONOMIES, true ) ) {
		return;
	}
	$labels = array(
		'name'        => farida_admin_text( 'English name', 'الاسم بالإنجليزية' ),
		'description' => farida_admin_text( 'English description', 'الوصف بالإنجليزية' ),
		'color'       => farida_admin_text( 'Color', 'اللون' ),
		'colorHelp'   => farida_admin_text( 'Click the square to choose the color shown in the shop.', 'اضغط على المربع لاختيار اللون الذي يظهر في المتجر.' ),
	);
	$is_color      = 'pa_color' === $screen->taxonomy;
	$hide_advanced = farida_is_catalog_editor();
	?>
	<script>
	(function () {
		var L = <?php echo wp_json_encode( $labels ); ?>;
		var isColor = <?php echo $is_color ? 'true' : 'false'; ?>;
		var hideAdvanced = <?php echo $hide_advanced ? 'true' : 'false'; ?>;
		// The built-in name is the English one; the Arabic name goes first.
		var nameLabel = document.querySelector('label[for="tag-name"], label[for="name"]');
		if (nameLabel) nameLabel.textContent = L.name;
		var arField = document.getElementById('farida_ar_name');
		var nameRow = document.getElementById('tag-name') || document.getElementById('name');
		if (arField && nameRow) {
			var arWrap = arField.closest('.form-field, tr');
			var nameWrap = nameRow.closest('.form-field, tr');
			if (arWrap && nameWrap && arWrap !== nameWrap) nameWrap.parentNode.insertBefore(arWrap, nameWrap);
		}
		if (hideAdvanced) {
			var slug = document.getElementById('tag-slug') || document.getElementById('slug');
			var slugWrap = slug && slug.closest('.form-field, tr');
			if (slugWrap) slugWrap.style.display = 'none';
		}
		var desc = document.getElementById('tag-description') || document.getElementById('description');
		if (!desc) return;
		if (!isColor) {
			var descLabel = document.querySelector('label[for="tag-description"], label[for="description"]');
			if (descLabel) descLabel.textContent = L.description;
			return;
		}
		// Colors: the description holds the hex code; offer a color picker instead of typing it.
		var wrap = desc.closest('.form-field, tr');
		var picker = document.createElement('input');
		picker.type = 'color';
		picker.style.cssText = 'width:80px;height:48px;padding:2px;cursor:pointer';
		picker.value = /^#[0-9a-f]{6}$/i.test(desc.value.trim()) ? desc.value.trim() : '#000000';
		desc.value = picker.value.toUpperCase();
		picker.addEventListener('input', function () { desc.value = picker.value.toUpperCase(); });
		desc.style.display = 'none';
		var label = wrap && wrap.querySelector('label');
		if (label) label.textContent = L.color;
		var help = wrap && wrap.querySelector('p, .description');
		if (help) help.textContent = L.colorHelp;
		desc.parentNode.insertBefore(picker, desc);
		// The new-color form clears its fields after adding: reset the picker with it.
		var form = document.getElementById('addtag');
		if (form && window.jQuery) {
			jQuery(document).ajaxComplete(function (e, xhr, settings) {
				if (settings && settings.data && String(settings.data).indexOf('action=add-tag') !== -1) {
					picker.value = '#000000';
					desc.value = '#000000';
				}
			});
		}
	})();
	</script>
	<?php
} );
