<?php
/**
 * Uninstall routine for FlexExt Event Tickets, PDF Pass & QR Scanner.
 *
 * @package FlexExt_Event_Tickets
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_transient( 'flexevtl_rl_store' );

$flexevtl_opts = get_option( 'flexevtl_settings', array() );
if ( is_array( $flexevtl_opts ) && ! empty( $flexevtl_opts['delete_on_uninstall'] ) ) {
	global $wpdb;
	$flexevtl_events  = $wpdb->prefix . 'flexext_events';
	$flexevtl_tickets = $wpdb->prefix . 'flexext_tickets';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $flexevtl_tickets ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $flexevtl_events ) );
	delete_option( 'flexevtl_settings' );
	delete_option( 'flexevtl_scanner_page_ver' );
	delete_option( 'flexevtl_db_version' );
}
