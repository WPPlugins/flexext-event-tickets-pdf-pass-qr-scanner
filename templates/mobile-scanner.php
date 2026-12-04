<?php
/**
 * Dedicated Standalone Mobile QR Gate Scanner Template for FlexExt Event Tickets.
 * Uses wp_print_styles / wp_print_scripts directly to isolate the mobile gate terminal
 * from third-party wp_head / wp_footer floating widgets, popups, and bars.
 *
 * @package FlexExt_Event_Tickets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$flexevtl_instance    = Flexevtl_Plugin::instance();
$flexevtl_catalog_url = Flexevtl_Plugin::find_catalog_page_url();
$flexevtl_instance->register_front_assets();

nocache_headers();
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( Flexevtl_I18n::t( 'scan_mobile_title' ) . ' — ' . get_bloginfo( 'name' ) ); ?></title>
	<?php wp_print_styles( array( 'flexevtl-front' ) ); ?>
</head>
<body class="flexevtl-mobile-scanner-body">
	<header class="flexevtl-m-topbar">
		<a class="flexevtl-m-back-btn" href="<?php echo esc_url( $flexevtl_catalog_url ); ?>">
			<?php echo esc_html( Flexevtl_I18n::t( 'fe_back_site' ) ); ?>
		</a>
	</header>

	<main class="flexevtl-m-shell">
		<?php $flexevtl_instance->output_scanner_card(); ?>
	</main>
	<?php wp_print_scripts( array( 'flexevtl-jsqr', 'flexevtl-front' ) ); ?>
</body>
</html>
