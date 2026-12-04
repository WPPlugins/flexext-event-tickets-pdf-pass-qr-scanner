<?php
/**
 * Plugin Name: FlexExt Event Tickets, PDF Pass & QR Scanner
 * Plugin URI:  https://flexext.dev/en-gb/product/wordpress-event-tickets-qr-scanner-free
 * Description: Lightweight general-admission event RSVP, 1/3 A4 portrait vector PDF pass generator, HMAC-signed QR codes, and standalone mobile browser camera QR check-in scanner.
 * Version:     2.4.1
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author:      FlexExt
 * Author URI:  https://flexext.dev
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: flexext-event-tickets-pdf-pass-qr-scanner
 * Domain Path: /languages
 *
 * @package FlexExt_Event_Tickets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FLEXEVTL_VERSION', '2.4.1' );
define( 'FLEXEVTL_DB_VERSION', '2.4.0' );
define( 'FLEXEVTL_DIR', plugin_dir_path( __FILE__ ) );
define( 'FLEXEVTL_URL', plugin_dir_url( __FILE__ ) );

require_once FLEXEVTL_DIR . 'includes/class-flexevtl-i18n.php';
require_once FLEXEVTL_DIR . 'includes/class-flexevtl-qr-pdf.php';

final class Flexevtl_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Flexevtl_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return Flexevtl_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'maybe_upgrade' ), 5 );
		add_action( 'init', array( $this, 'register_shortcodes' ) );
		add_action( 'init', array( $this, 'ensure_scanner_page_once' ), 12 );
		add_filter( 'show_admin_bar', array( $this, 'filter_mobile_scanner_admin_bar' ), 99 );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_front_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'prepare_mobile_scanner_assets' ), 999 );
		add_filter( 'template_include', array( $this, 'filter_mobile_scanner_template' ), 99 );
		add_action( 'template_redirect', array( $this, 'handle_public_downloads' ), 2 );

		add_action( 'wp_ajax_flexevtl_register', array( $this, 'ajax_register_ticket' ) );
		add_action( 'wp_ajax_nopriv_flexevtl_register', array( $this, 'ajax_register_ticket' ) );
		add_action( 'wp_ajax_flexevtl_scan', array( $this, 'ajax_scan_ticket' ) );
		add_action( 'wp_ajax_nopriv_flexevtl_scan', array( $this, 'ajax_scan_ticket' ) );

		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_privacy_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_privacy_eraser' ) );

		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'register_privacy_policy' ) );
			add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
			add_action( 'admin_post_flexevtl_save_event', array( $this, 'handle_save_event' ) );
			add_action( 'admin_post_flexevtl_delete_event', array( $this, 'handle_delete_event' ) );
			add_action( 'admin_post_flexevtl_toggle_checkin', array( $this, 'handle_toggle_checkin' ) );
			add_action( 'admin_post_flexevtl_export_csv', array( $this, 'handle_export_csv' ) );
			add_action( 'admin_post_flexevtl_save_settings', array( $this, 'handle_save_settings' ) );
		}
	}

	/**
	 * Create & upgrade events & tickets database tables on plugin activation.
	 */
	public static function activate() {
		self::ensure_tables();
		update_option( 'flexevtl_db_version', FLEXEVTL_DB_VERSION );
		self::ensure_scanner_page();
		update_option( 'flexevtl_scanner_page_ver', FLEXEVTL_VERSION );
	}

	/**
	 * Run schema upgrade only when DB version changes.
	 */
	public function maybe_upgrade() {
		if ( FLEXEVTL_DB_VERSION !== (string) get_option( 'flexevtl_db_version', '' ) ) {
			self::ensure_tables();
			update_option( 'flexevtl_db_version', FLEXEVTL_DB_VERSION );
		}
	}

	/**
	 * Ensure database tables exist with current schema.
	 */
	public static function ensure_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset       = $wpdb->get_charset_collate();
		$events_table  = $wpdb->prefix . 'flexext_events';
		$tickets_table = $wpdb->prefix . 'flexext_tickets';

		dbDelta(
			"CREATE TABLE {$events_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				title varchar(255) NOT NULL,
				subtitle varchar(255) NOT NULL DEFAULT '',
				category varchar(80) NOT NULL DEFAULT 'Conference',
				status varchar(24) NOT NULL DEFAULT 'published',
				event_date varchar(64) NOT NULL DEFAULT '',
				end_date varchar(64) NOT NULL DEFAULT '',
				doors_open varchar(64) NOT NULL DEFAULT '',
				venue varchar(255) NOT NULL DEFAULT '',
				venue_address varchar(255) NOT NULL DEFAULT '',
				organizer varchar(190) NOT NULL DEFAULT '',
				capacity int(10) unsigned NOT NULL DEFAULT 150,
				max_per_order int(10) unsigned NOT NULL DEFAULT 4,
				price decimal(10,2) NOT NULL DEFAULT 0.00,
				currency varchar(10) NOT NULL DEFAULT 'EUR',
				scanner_pin varchar(64) NOT NULL DEFAULT '2026',
				gate_pin varchar(32) NOT NULL DEFAULT '2026',
				accent_color varchar(16) NOT NULL DEFAULT '#0F56B3',
				description text NULL,
				ticket_note text NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$tickets_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				event_id bigint(20) unsigned NOT NULL,
				order_ref varchar(48) NOT NULL DEFAULT '',
				ticket_code varchar(48) NOT NULL,
				download_token varchar(64) NOT NULL DEFAULT '',
				qr_payload varchar(160) NOT NULL DEFAULT '',
				tier_name varchar(190) NOT NULL DEFAULT 'Standard RSVP',
				unit_price decimal(10,2) NOT NULL DEFAULT 0.00,
				price_amount decimal(10,2) NOT NULL DEFAULT 0.00,
				currency varchar(10) NOT NULL DEFAULT 'EUR',
				attendee_name varchar(190) NOT NULL,
				attendee_email varchar(190) NOT NULL,
				payment_status varchar(32) NOT NULL DEFAULT 'confirmed',
				payment_method varchar(48) NOT NULL DEFAULT 'free_rsvp',
				checkin_status varchar(24) NOT NULL DEFAULT 'unused',
				checkin_at datetime DEFAULT NULL,
				checkin_gate varchar(64) NOT NULL DEFAULT '',
				checked_in_at datetime DEFAULT NULL,
				checked_in_gate varchar(120) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY ticket_code (ticket_code),
				KEY event_id (event_id),
				KEY attendee_email (attendee_email),
				KEY download_token (download_token)
			) {$charset};"
		);
	}

	/**
	 * Determine anonymized client IP hash for bounded rate-limiting buckets.
	 *
	 * @return string
	 */
	private static function client_ip_hash() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
		return substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 16 );
	}

	/**
	 * Bounded per-IP rate limiter using a single transient (max 200 buckets) to prevent wp_options bloat.
	 *
	 * @param string $scope   Endpoint scope (register, scan, scan_pin_fail, download).
	 * @param int    $limit   Maximum allowed hits within window.
	 * @param int    $window  Window duration in seconds.
	 * @param bool   $consume Whether to increment the counter (false = peek only).
	 * @return array{allowed:bool,retry_after:int}
	 */
	private static function check_rate_limit( $scope, $limit, $window, $consume = true ) {
		$now   = time();
		$key   = $scope . ':' . self::client_ip_hash();
		$store = get_transient( 'flexevtl_rl_store' );
		if ( ! is_array( $store ) ) {
			$store = array();
		}

		// Prune expired buckets.
		foreach ( $store as $bk => $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['exp'] ) || (int) $entry['exp'] <= $now ) {
				unset( $store[ $bk ] );
			}
		}

		$current = isset( $store[ $key ] ) ? $store[ $key ] : array(
			'cnt' => 0,
			'exp' => $now + $window,
		);

		if ( (int) $current['cnt'] >= $limit ) {
			$retry = max( 1, (int) $current['exp'] - $now );
			return array(
				'allowed'     => false,
				'retry_after' => $retry,
			);
		}

		if ( $consume ) {
			$current['cnt'] = (int) $current['cnt'] + 1;
			if ( (int) $current['exp'] <= $now ) {
				$current['exp'] = $now + $window;
			}
			$store[ $key ] = $current;

			// Enforce hard upper bound of 200 entries (LRU trim).
			if ( count( $store ) > 200 ) {
				$store = array_slice( $store, -200, null, true );
			}

			set_transient( 'flexevtl_rl_store', $store, 1800 );
		}

		return array(
			'allowed'     => true,
			'retry_after' => 0,
		);
	}

	/**
	 * Ensure dedicated Staff QR Scanner page (/qr-ticket-scanner/) exists.
	 *
	 * @return int
	 */
	public static function ensure_scanner_page() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$pid = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND post_name = %s LIMIT 1",
				'qr-ticket-scanner'
			)
		);
		if ( $pid > 0 ) {
			return $pid;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$pid = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND post_content LIKE %s AND post_content NOT LIKE %s ORDER BY ID DESC LIMIT 1",
				'%[flexext_ticket_scanner%',
				'%[flexext_event_ticket%'
			)
		);
		if ( $pid > 0 ) {
			return $pid;
		}
		$new_id = wp_insert_post(
			array(
				'post_title'   => __( 'QR Gate Scanner', 'flexext-event-tickets-pdf-pass-qr-scanner' ),
				'post_name'    => 'qr-ticket-scanner',
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'post_content' => "<!-- wp:shortcode -->\n[flexext_ticket_scanner]\n<!-- /wp:shortcode -->",
			)
		);
		if ( ! is_wp_error( $new_id ) && (int) $new_id > 0 ) {
			flush_rewrite_rules( false );
			return (int) $new_id;
		}
		return 0;
	}

	/**
	 * Ensure dedicated scanner page once per plugin version.
	 */
	public function ensure_scanner_page_once() {
		if ( FLEXEVTL_VERSION === (string) get_option( 'flexevtl_scanner_page_ver', '' ) ) {
			return;
		}
		if ( self::ensure_scanner_page() > 0 ) {
			update_option( 'flexevtl_scanner_page_ver', FLEXEVTL_VERSION );
		}
	}

	/**
	 * Detect whether current request is for the standalone mobile QR Gate Scanner.
	 *
	 * @return bool
	 */
	public static function is_mobile_scanner_request() {
		if ( is_admin() ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['flexevtl_scanner'] ) && '1' === sanitize_key( wp_unslash( $_GET['flexevtl_scanner'] ) ) ) {
			return true;
		}
		if ( is_singular( 'page' ) ) {
			$post = get_queried_object();
			if ( $post && isset( $post->post_name, $post->post_content ) ) {
				if ( 'qr-ticket-scanner' === (string) $post->post_name ) {
					return true;
				}
				$content = (string) $post->post_content;
				if (
					false !== strpos( $content, '[flexext_ticket_scanner' ) &&
					false === strpos( $content, '[flexext_events_catalog' ) &&
					false === strpos( $content, '[flexext_event_ticket' ) &&
					false === strpos( $content, '[flexext_event]' ) &&
					false === strpos( $content, '[flexext_event ' )
				) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Hide admin bar on standalone mobile scanner template.
	 *
	 * @param bool $show Whether to show admin bar.
	 * @return bool
	 */
	public function filter_mobile_scanner_admin_bar( $show ) {
		if ( self::is_mobile_scanner_request() ) {
			return false;
		}
		return $show;
	}

	/**
	 * Enqueue mobile scanner assets and dequeue theme styles on scanner route.
	 */
	public function prepare_mobile_scanner_assets() {
		if ( ! self::is_mobile_scanner_request() ) {
			return;
		}
		wp_enqueue_style( 'flexevtl-front' );
		wp_enqueue_script( 'flexevtl-jsqr' );
		wp_enqueue_script( 'flexevtl-front' );
		$styles = wp_styles();
		if ( $styles && is_array( $styles->queue ) ) {
			foreach ( $styles->queue as $handle ) {
				if ( 0 !== strpos( (string) $handle, 'flexevtl' ) ) {
					wp_dequeue_style( $handle );
				}
			}
		}
	}

	/**
	 * Load dedicated mobile scanner template on /qr-ticket-scanner/.
	 *
	 * @param string $template Default template path.
	 * @return string
	 */
	public function filter_mobile_scanner_template( $template ) {
		if ( self::is_mobile_scanner_request() ) {
			$mobile_tpl = FLEXEVTL_DIR . 'templates/mobile-scanner.php';
			if ( is_file( $mobile_tpl ) ) {
				return $mobile_tpl;
			}
		}
		return $template;
	}

	/**
	 * Find dedicated Staff QR Scanner page URL if published on site.
	 *
	 * @return string
	 */
	public static function find_scanner_page_url() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$pid = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND post_name = %s LIMIT 1",
				'qr-ticket-scanner'
			)
		);
		if ( $pid > 0 ) {
			return (string) get_permalink( $pid );
		}
		return add_query_arg( 'flexevtl_scanner', '1', home_url( '/' ) );
	}

	/**
	 * Find normal website Events page URL for the Back button.
	 *
	 * @return string
	 */
	public static function find_catalog_page_url() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$pid = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND (post_content LIKE %s OR post_content LIKE %s) ORDER BY ID ASC LIMIT 1",
				'%[flexext_event_ticket%',
				'%[flexext_event%'
			)
		);
		return $pid > 0 ? (string) get_permalink( $pid ) : home_url( '/' );
	}

	/**
	 * Sign ticket reference using WordPress auth salt.
	 *
	 * @param string $ref Reference code.
	 * @return string
	 */
	public static function sign_ref( $ref ) {
		return substr( hash_hmac( 'sha256', 'FLXTKT1|' . $ref, wp_salt( 'auth' ) ), 0, 14 );
	}

	/**
	 * Build cryptographic QR payload.
	 *
	 * @param string $ticket_code Ticket code.
	 * @return string
	 */
	public static function make_qr_payload( $ticket_code ) {
		return 'FLXTKT1:' . $ticket_code . ':' . self::sign_ref( $ticket_code );
	}

	/**
	 * Parse stored event_date string into datetime-local + timezone parts.
	 *
	 * @param string $stored Stored date string.
	 * @return array<string,string>
	 */
	public static function parse_stored_datetime( $stored ) {
		$raw = trim( (string) $stored );
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})[T\s](\d{2}:\d{2})(?::\d{2})?(?:\s+([A-Za-z]{2,5}))?$/', $raw, $m ) ) {
			return array(
				'dt' => $m[1] . 'T' . $m[2],
				'tz' => ! empty( $m[3] ) ? strtoupper( $m[3] ) : 'CET',
			);
		}
		return array(
			'dt' => '2026-12-12T10:00',
			'tz' => 'CET',
		);
	}

	/**
	 * Register privacy policy note.
	 */
	public function register_privacy_policy() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				'FlexExt Event Tickets, PDF Pass & QR Scanner',
				wp_kses_post(
					'<p>' . __( 'When visitors register for an event, this site stores their name, email address, ticket code, and gate check-in timestamp locally in your WordPress database solely to issue 1/3 A4 PDF passes and verify event admission. No data is transmitted to external third-party servers.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) . '</p>'
				)
			);
		}
	}

	/**
	 * Register GDPR Personal Data Exporter.
	 *
	 * @param array<string,array<string,mixed>> $exporters Registered exporters.
	 * @return array<string,array<string,mixed>>
	 */
	public function register_privacy_exporter( $exporters ) {
		$exporters['flexext-event-tickets'] = array(
			'exporter_friendly_name' => __( 'FlexExt Event Tickets', 'flexext-event-tickets-pdf-pass-qr-scanner' ),
			'callback'               => array( $this, 'privacy_export_tickets' ),
		);
		return $exporters;
	}

	/**
	 * Export attendee ticket records matching email address.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Batch page number.
	 * @return array<string,mixed>
	 */
	public function privacy_export_tickets( $email_address, $page = 1 ) {
		global $wpdb;
		$tickets_table = $wpdb->prefix . 'flexext_tickets';
		$limit         = 100;
		$offset        = max( 0, ( (int) $page - 1 ) * $limit );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, ticket_code, attendee_name, attendee_email, tier_name, checkin_status, checked_in_at, created_at FROM %i WHERE attendee_email = %s ORDER BY id ASC LIMIT %d OFFSET %d',
				$tickets_table,
				$email_address,
				$limit,
				$offset
			)
		);

		$export_items = array();
		foreach ( (array) $rows as $row ) {
			$export_items[] = array(
				'group_id'    => 'flexext-event-tickets',
				'group_label' => __( 'Event Tickets', 'flexext-event-tickets-pdf-pass-qr-scanner' ),
				'item_id'     => 'flexevtl-ticket-' . (int) $row->id,
				'data'        => array(
					array( 'name' => __( 'Ticket Code', 'flexext-event-tickets-pdf-pass-qr-scanner' ), 'value' => (string) $row->ticket_code ),
					array( 'name' => __( 'Attendee Name', 'flexext-event-tickets-pdf-pass-qr-scanner' ), 'value' => (string) $row->attendee_name ),
					array( 'name' => __( 'Attendee Email', 'flexext-event-tickets-pdf-pass-qr-scanner' ), 'value' => (string) $row->attendee_email ),
					array( 'name' => __( 'Tier', 'flexext-event-tickets-pdf-pass-qr-scanner' ), 'value' => (string) $row->tier_name ),
					array( 'name' => __( 'Check-in Status', 'flexext-event-tickets-pdf-pass-qr-scanner' ), 'value' => (string) $row->checkin_status ),
					array( 'name' => __( 'Checked-in At', 'flexext-event-tickets-pdf-pass-qr-scanner' ), 'value' => (string) $row->checked_in_at ),
					array( 'name' => __( 'Issued At', 'flexext-event-tickets-pdf-pass-qr-scanner' ), 'value' => (string) $row->created_at ),
				),
			);
		}

		return array(
			'data' => $export_items,
			'done' => count( (array) $rows ) < $limit,
		);
	}

	/**
	 * Register GDPR Personal Data Eraser.
	 *
	 * @param array<string,array<string,mixed>> $erasers Registered erasers.
	 * @return array<string,array<string,mixed>>
	 */
	public function register_privacy_eraser( $erasers ) {
		$erasers['flexext-event-tickets'] = array(
			'eraser_friendly_name' => __( 'FlexExt Event Tickets', 'flexext-event-tickets-pdf-pass-qr-scanner' ),
			'callback'             => array( $this, 'privacy_erase_tickets' ),
		);
		return $erasers;
	}

	/**
	 * Erase attendee ticket records matching email address.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Batch page number.
	 * @return array<string,mixed>
	 */
	public function privacy_erase_tickets( $email_address, $page = 1 ) {
		global $wpdb;
		$tickets_table = $wpdb->prefix . 'flexext_tickets';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete( $tickets_table, array( 'attendee_email' => $email_address ), array( '%s' ) );
		return array(
			'items_removed'  => $deleted ? (int) $deleted : 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Register shortcodes.
	 */
	public function register_shortcodes() {
		add_shortcode( 'flexext_event_ticket', array( $this, 'render_event_shortcode' ) );
		add_shortcode( 'flexext_event', array( $this, 'render_event_shortcode' ) );
		add_shortcode( 'flexext_ticket_scanner', array( $this, 'render_scanner_shortcode' ) );
	}

	/**
	 * Register front-end assets with localized JS strings.
	 */
	public function register_front_assets() {
		wp_register_style(
			'flexevtl-front',
			FLEXEVTL_URL . 'assets/css/flexevtl-front.css',
			array(),
			FLEXEVTL_VERSION
		);
		wp_register_script(
			'flexevtl-jsqr',
			FLEXEVTL_URL . 'assets/js/vendor/jsQR.js',
			array(),
			'1.4.0',
			true
		);
		wp_register_script(
			'flexevtl-front',
			FLEXEVTL_URL . 'assets/js/flexevtl-front.js',
			array( 'flexevtl-jsqr' ),
			FLEXEVTL_VERSION,
			true
		);
		wp_localize_script(
			'flexevtl-front',
			'flexevtlConfig',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'flexevtl_public_nonce' ),
				'i18n'    => array(
					'generating'      => Flexevtl_I18n::t( 'js_generating' ),
					'unableToIssue'   => Flexevtl_I18n::t( 'js_unable_issue' ),
					'confirmedBadge'  => Flexevtl_I18n::t( 'js_confirmed_badge' ),
					'ticketCodeLabel' => Flexevtl_I18n::t( 'js_ticket_code' ),
					'tierLabel'       => Flexevtl_I18n::t( 'js_tier' ),
					'downloadPdf'     => Flexevtl_I18n::t( 'fe_dl_pdf' ),
					'addCalendar'     => Flexevtl_I18n::t( 'fe_dl_ics' ),
					'networkError'    => Flexevtl_I18n::t( 'js_network_error' ),
					'pinRequiredHdr'  => Flexevtl_I18n::t( 'js_pin_req_hdr' ),
					'pinRequiredMsg'  => Flexevtl_I18n::t( 'js_pin_req_msg' ),
					'validPassHdr'    => Flexevtl_I18n::t( 'js_valid_hdr' ),
					'alreadyUsedHdr'  => Flexevtl_I18n::t( 'js_used_hdr' ),
					'invalidHdr'      => Flexevtl_I18n::t( 'js_invalid_hdr' ),
					'invalidFallback' => Flexevtl_I18n::t( 'js_invalid_msg' ),
					'scanNetHdr'      => Flexevtl_I18n::t( 'js_scan_net_hdr' ),
					'scanNetMsg'      => Flexevtl_I18n::t( 'js_scan_net_msg' ),
					'camUnavailHdr'   => Flexevtl_I18n::t( 'js_cam_unavail_hdr' ),
					'camUnavailMsg'   => Flexevtl_I18n::t( 'js_cam_unavail_msg' ),
					'camDeniedHdr'    => Flexevtl_I18n::t( 'js_cam_denied_hdr' ),
					'camDeniedMsg'    => Flexevtl_I18n::t( 'js_cam_denied_msg' ),
					'noQrHdr'         => Flexevtl_I18n::t( 'js_no_qr_hdr' ),
					'noQrMsg'         => Flexevtl_I18n::t( 'js_no_qr_msg' ),
				),
			)
		);
	}

	/**
	 * Output Schema.org Event JSON-LD script tag safely via WordPress core helper.
	 * Encodes with JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT to prevent
	 * </script> breakout and prints late via wp_print_inline_script_tag().
	 *
	 * @param object $event     Event row.
	 * @param int    $remaining Remaining RSVP capacity.
	 */
	private static function print_event_schema_tag( $event, $remaining ) {
		if ( ! function_exists( 'wp_print_inline_script_tag' ) || empty( $event->title ) ) {
			return;
		}
		$raw_dt = trim( (string) ( isset( $event->event_date ) ? $event->event_date : '' ) );
		if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2})[T\s](\d{2}:\d{2})(?:\s+([A-Za-z]+))?$/', $raw_dt, $m ) ) {
			return;
		}
		$offsets   = array(
			'CET'  => '+01:00',
			'CEST' => '+02:00',
			'UTC'  => '+00:00',
			'GMT'  => '+00:00',
			'EET'  => '+02:00',
			'EST'  => '-05:00',
			'CST'  => '-06:00',
			'PST'  => '-08:00',
		);
		$tz        = ! empty( $m[3] ) ? strtoupper( $m[3] ) : 'CET';
		$start_iso = $m[1] . 'T' . $m[2] . ':00' . ( isset( $offsets[ $tz ] ) ? $offsets[ $tz ] : '+01:00' );
		$ev_url    = get_permalink() ? get_permalink() : home_url( '/' );
		$schema    = array(
			'@context'            => 'https://schema.org',
			'@type'               => 'Event',
			'name'                => (string) $event->title,
			'description'         => ! empty( $event->description ) ? (string) $event->description : (string) $event->title,
			'startDate'           => $start_iso,
			'isAccessibleForFree' => true,
			'eventStatus'         => 'https://schema.org/EventScheduled',
			'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
			'url'                 => $ev_url,
			'location'            => array(
				'@type'   => 'Place',
				'name'    => ! empty( $event->venue ) ? (string) $event->venue : 'Main Venue',
				'address' => array(
					'@type'         => 'PostalAddress',
					'streetAddress' => ! empty( $event->venue_address ) ? (string) $event->venue_address : (string) $event->venue,
				),
			),
			'organizer'           => array(
				'@type' => 'Organization',
				'name'  => ! empty( $event->organizer ) ? (string) $event->organizer : get_bloginfo( 'name' ),
				'url'   => home_url( '/' ),
			),
			'offers'              => array(
				'@type'         => 'Offer',
				'name'          => 'Free RSVP Pass',
				'price'         => '0.00',
				'priceCurrency' => ! empty( $event->currency ) ? (string) $event->currency : 'EUR',
				'availability'  => (int) $remaining > 0 ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut',
				'url'           => $ev_url,
			),
		);
		$json = wp_json_encode(
			$schema,
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		if ( is_string( $json ) && '' !== $json ) {
			wp_print_inline_script_tag( $json, array( 'type' => 'application/ld+json' ) );
		}
	}

	/**
	 * Render [flexext_event_ticket id="1"] / [flexext_event id="1"] shortcode.
	 *
	 * @param array<string,mixed> $atts Shortcode attributes.
	 * @return string
	 */
	public function render_event_shortcode( $atts ) {
		wp_enqueue_style( 'flexevtl-front' );
		wp_enqueue_script( 'flexevtl-front' );

		$atts          = shortcode_atts( array( 'id' => 0 ), $atts, 'flexext_event_ticket' );
		$event_id      = absint( $atts['id'] );
		global $wpdb;
		$events_table  = $wpdb->prefix . 'flexext_events';
		$tickets_table = $wpdb->prefix . 'flexext_tickets';

		if ( $event_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$event = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE id = %d AND status = %s',
					$events_table,
					$event_id,
					'published'
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$event = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE status = %s ORDER BY id ASC LIMIT 1',
					$events_table,
					'published'
				)
			);
		}

		if ( ! $event ) {
			return '';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$issued      = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE event_id = %d',
				$tickets_table,
				(int) $event->id
			)
		);
		$total_cap   = max( 1, (int) $event->capacity );
		$remaining   = max( 0, $total_cap - $issued );
		$scanner_url = self::find_scanner_page_url();

		ob_start();
		self::print_event_schema_tag( $event, $remaining );
		?>
		<div class="flexevtl-box">
			<div class="flexevtl-box-head">
				<div class="flexevtl-box-meta">
					<span class="flexevtl-badge <?php echo esc_attr( $remaining > 0 ? 'flexevtl-badge-ok' : 'flexevtl-badge-err' ); ?>">
						<?php echo $remaining > 0 ? esc_html( Flexevtl_I18n::t( 'fe_seats_left' ) . ' ' . $remaining . ' / ' . $total_cap ) : esc_html( Flexevtl_I18n::t( 'fe_sold_out' ) ); ?>
					</span>
				</div>
				<div class="flexevtl-box-meta">
					<span class="flexevtl-muted"><?php echo esc_html( $event->event_date ); ?></span>
					<?php if ( '' !== $scanner_url ) : ?>
						<a class="flexevtl-btn flexevtl-btn-secondary" href="<?php echo esc_url( $scanner_url ); ?>"><?php echo esc_html( Flexevtl_I18n::t( 'fe_scanner_link' ) ); ?> &rarr;</a>
					<?php endif; ?>
				</div>
			</div>
			<h3 class="flexevtl-event-title"><?php echo esc_html( $event->title ); ?></h3>
			<p class="flexevtl-muted flexevtl-event-venue"><?php echo esc_html( $event->venue ); ?></p>

			<form class="flexevtl-reg-form">
				<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>">
				<div class="flexevtl-field">
					<label for="flexevtl-name-<?php echo (int) $event->id; ?>"><?php echo esc_html( Flexevtl_I18n::t( 'fe_name' ) ); ?> *</label>
					<input id="flexevtl-name-<?php echo (int) $event->id; ?>" class="flexevtl-input" type="text" name="attendee_name" maxlength="160" required>
				</div>
				<div class="flexevtl-field">
					<label for="flexevtl-email-<?php echo (int) $event->id; ?>"><?php echo esc_html( Flexevtl_I18n::t( 'fe_email' ) ); ?> *</label>
					<input id="flexevtl-email-<?php echo (int) $event->id; ?>" class="flexevtl-input" type="email" name="attendee_email" maxlength="190" required>
				</div>
				<button type="submit" class="flexevtl-btn" <?php disabled( $remaining <= 0 ); ?>>
					<?php echo esc_html( Flexevtl_I18n::t( 'fe_submit' ) ); ?>
				</button>
			</form>
			<div class="flexevtl-reg-output" aria-live="polite"></div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Output standalone mobile-first scanner card HTML with late escaping.
	 */
	public function output_scanner_card() {
		wp_enqueue_style( 'flexevtl-front' );
		wp_enqueue_script( 'flexevtl-jsqr' );
		wp_enqueue_script( 'flexevtl-front' );

		global $wpdb;
		$events_table  = $wpdb->prefix . 'flexext_events';
		$tickets_table = $wpdb->prefix . 'flexext_tickets';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$events = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, title FROM %i WHERE status = %s ORDER BY id DESC LIMIT 50',
				$events_table,
				'published'
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total_tkts = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i',
				$tickets_table
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$checked_cnt = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE checked_in_at IS NOT NULL OR checkin_status = %s',
				$tickets_table,
				'checked_in'
			)
		);
		?>
		<section class="flexevtl-m-card flexevtl-scanner-root" aria-labelledby="flexevtl-m-heading">
			<div class="flexevtl-m-hdr">
				<h1 id="flexevtl-m-heading" class="flexevtl-m-title"><?php echo esc_html( Flexevtl_I18n::t( 'scan_mobile_title' ) ); ?></h1>
				<span class="flexevtl-m-counter">
					<strong data-scan-kpi="checked_in"><?php echo (int) $checked_cnt; ?></strong> / <?php echo (int) $total_tkts; ?>
				</span>
			</div>

			<?php if ( ! empty( $events ) ) : ?>
				<div class="flexevtl-m-field">
					<label class="flexevtl-m-label" for="flexevtl-m-event"><?php echo esc_html( Flexevtl_I18n::t( 'scan_event_filter' ) ); ?></label>
					<select id="flexevtl-m-event" class="flexevtl-m-select flexevtl-event-select">
						<option value="0"><?php echo esc_html( Flexevtl_I18n::t( 'scan_all_events' ) ); ?></option>
						<?php foreach ( $events as $ev ) : ?>
							<option value="<?php echo esc_attr( (string) $ev->id ); ?>"><?php echo esc_html( $ev->title ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php endif; ?>

			<div class="flexevtl-m-field">
				<label class="flexevtl-m-label" for="flexevtl-m-pin"><?php echo esc_html( Flexevtl_I18n::t( 'scan_pin' ) ); ?></label>
				<input id="flexevtl-m-pin"
					type="password"
					inputmode="numeric"
					autocomplete="off"
					class="flexevtl-m-input flexevtl-m-pin flexevtl-pin-input"
					value=""
					placeholder="PIN">
			</div>

			<div class="flexevtl-m-actions">
				<button type="button" class="flexevtl-m-btn flexevtl-m-btn-primary flexevtl-start-cam">
					<?php echo esc_html( Flexevtl_I18n::t( 'scan_start' ) ); ?>
				</button>
				<button type="button" class="flexevtl-m-btn flexevtl-m-btn-danger flexevtl-stop-cam flexevtl-hidden">
					<?php echo esc_html( Flexevtl_I18n::t( 'scan_stop' ) ); ?>
				</button>
				<label class="flexevtl-m-btn flexevtl-m-btn-secondary flexevtl-m-photo-lbl">
					<?php echo esc_html( Flexevtl_I18n::t( 'scan_photo' ) ); ?>
					<input type="file" accept="image/*" capture="environment" class="flexevtl-photo-input" hidden>
				</label>
			</div>

			<div class="flexevtl-video-wrap flexevtl-m-video flexevtl-hidden">
				<video playsinline muted></video>
			</div>

			<div class="flexevtl-scanner-status" role="status" aria-live="polite"></div>

			<div class="flexevtl-m-manual">
				<label class="flexevtl-m-label" for="flexevtl-m-manual-code"><?php echo esc_html( Flexevtl_I18n::t( 'scan_manual' ) ); ?></label>
				<div class="flexevtl-m-manual-row">
					<input id="flexevtl-m-manual-code"
						type="text"
						class="flexevtl-m-input flexevtl-manual-code"
						placeholder="TKT-2026-XXXXXX">
					<button type="button" class="flexevtl-m-btn flexevtl-m-btn-secondary flexevtl-manual-btn">
						<?php echo esc_html( Flexevtl_I18n::t( 'scan_verify' ) ); ?>
					</button>
				</div>
			</div>
		</section>
		<?php
	}

	/**
	 * Return standalone mobile-first scanner card HTML for shortcode usage.
	 *
	 * @return string
	 */
	public function render_scanner_card_html() {
		ob_start();
		$this->output_scanner_card();
		return (string) ob_get_clean();
	}

	/**
	 * Render [flexext_ticket_scanner] shortcode.
	 *
	 * @return string
	 */
	public function render_scanner_shortcode() {
		return $this->render_scanner_card_html();
	}

	/**
	 * Issue General Admission RSVP ticket via AJAX (rate-limited).
	 */
	public function ajax_register_ticket() {
		check_ajax_referer( 'flexevtl_public_nonce', 'nonce' );

		$rl = self::check_rate_limit( 'register', 10, 600, true );
		if ( ! $rl['allowed'] ) {
			header( 'Retry-After: ' . (int) $rl['retry_after'] );
			wp_send_json_error(
				array(
					'status'  => 'rate_limited',
					'message' => __( 'Too many registration requests. Please try again shortly.', 'flexext-event-tickets-pdf-pass-qr-scanner' ),
				),
				429
			);
		}

		$event_id = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;
		$name     = isset( $_POST['attendee_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['attendee_name'] ) ) ) : '';
		$email    = isset( $_POST['attendee_email'] ) ? trim( sanitize_email( wp_unslash( $_POST['attendee_email'] ) ) ) : '';

		if ( '' === $name || strlen( $name ) > 160 || ! is_email( $email ) || strlen( $email ) > 190 ) {
			wp_send_json_error( array( 'message' => __( 'Please provide a valid name and email address.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) ), 400 );
		}

		global $wpdb;
		$events_table  = $wpdb->prefix . 'flexext_events';
		$tickets_table = $wpdb->prefix . 'flexext_tickets';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$event = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d AND status = %s',
				$events_table,
				$event_id,
				'published'
			)
		);
		if ( ! $event ) {
			wp_send_json_error( array( 'message' => __( 'Event not found.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) ), 404 );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$issued = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE event_id = %d',
				$tickets_table,
				(int) $event->id
			)
		);
		if ( $issued >= (int) $event->capacity ) {
			wp_send_json_error( array( 'message' => Flexevtl_I18n::t( 'fe_sold_out' ) ), 409 );
		}

		$code       = 'TKT-' . gmdate( 'Y' ) . '-' . strtoupper( wp_generate_password( 6, false, false ) );
		$token      = strtolower( wp_generate_password( 32, false, false ) );
		$qr_payload = self::make_qr_payload( $code );
		$now        = gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$tickets_table,
			array(
				'event_id'       => (int) $event->id,
				'ticket_code'    => $code,
				'download_token' => $token,
				'qr_payload'     => $qr_payload,
				'attendee_name'  => $name,
				'attendee_email' => $email,
				'tier_name'      => 'Standard RSVP',
				'unit_price'     => 0.00,
				'price_amount'   => 0.00,
				'currency'       => ! empty( $event->currency ) ? (string) $event->currency : 'EUR',
				'payment_status' => 'confirmed',
				'payment_method' => 'free_rsvp',
				'checkin_status' => 'unused',
				'created_at'     => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%f', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			wp_send_json_error( array( 'message' => __( 'Could not save your ticket registration. Please try again.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) ), 500 );
		}

		$pdf_url = add_query_arg(
			array(
				'flexevtl_pdf' => '1',
				'token'        => $token,
			),
			home_url( '/' )
		);
		$ics_url = add_query_arg(
			array(
				'flexevtl_ics' => '1',
				'token'        => $token,
			),
			home_url( '/' )
		);

		$mail_subject = sanitize_text_field( (string) $event->title ) . ' — ' . $code;
		$mail_body    = sanitize_text_field( (string) $event->title )
			. "\n" . __( 'Ticket Code:', 'flexext-event-tickets-pdf-pass-qr-scanner' ) . ' ' . $code
			. "\n" . __( '1/3 A4 PDF Pass:', 'flexext-event-tickets-pdf-pass-qr-scanner' ) . ' ' . esc_url_raw( $pdf_url )
			. "\n" . __( 'Add to Calendar (.ics):', 'flexext-event-tickets-pdf-pass-qr-scanner' ) . ' ' . esc_url_raw( $ics_url );

		wp_mail( $email, $mail_subject, $mail_body );

		wp_send_json_success(
			array(
				'ticketCode'   => $code,
				'eventTitle'   => (string) $event->title,
				'attendeeName' => $name,
				'tierName'     => 'Standard RSVP',
				'pdfUrl'       => $pdf_url,
				'icsUrl'       => $ics_url,
				'qrSvg'        => Flexevtl_Qr_Pdf::render_svg( $qr_payload, 155 ),
			)
		);
	}

	/**
	 * Verify QR scan at gate via AJAX (rate-limited, PIN checked before ticket enumeration).
	 */
	public function ajax_scan_ticket() {
		check_ajax_referer( 'flexevtl_public_nonce', 'nonce' );

		// 1. Check failed-PIN lockout first (max 10 failed PINs / 15 min per IP).
		$pin_rl = self::check_rate_limit( 'scan_pin_fail', 10, 900, false );
		if ( ! $pin_rl['allowed'] ) {
			header( 'Retry-After: ' . (int) $pin_rl['retry_after'] );
			wp_send_json_error(
				array(
					'status'  => 'rate_limited',
					'message' => __( 'Too many invalid PIN attempts. Please wait before trying again.', 'flexext-event-tickets-pdf-pass-qr-scanner' ),
				),
				429
			);
		}

		// 2. General scan rate limit (60 scans / minute per IP).
		$scan_rl = self::check_rate_limit( 'scan', 60, 60, true );
		if ( ! $scan_rl['allowed'] ) {
			header( 'Retry-After: ' . (int) $scan_rl['retry_after'] );
			wp_send_json_error(
				array(
					'status'  => 'rate_limited',
					'message' => __( 'Too many scan requests. Please wait a moment.', 'flexext-event-tickets-pdf-pass-qr-scanner' ),
				),
				429
			);
		}

		global $wpdb;
		$events_table    = $wpdb->prefix . 'flexext_events';
		$tickets_table   = $wpdb->prefix . 'flexext_tickets';
		$pin             = isset( $_POST['pin'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['pin'] ) ) ) : '';
		$payload         = isset( $_POST['payload'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['payload'] ) ) ) : '';
		$filter_event_id = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;

		if ( '' === $pin ) {
			self::check_rate_limit( 'scan_pin_fail', 10, 900, true );
			wp_send_json_error( array( 'status' => 'bad_pin', 'message' => __( 'Invalid Gate Scanner PIN.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) ), 403 );
		}

		// 3. Verify Gate PIN BEFORE looking up any ticket code to prevent unauthenticated ticket enumeration.
		if ( $filter_event_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$filtered_event = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT id, title, gate_pin, scanner_pin FROM %i WHERE id = %d',
					$events_table,
					$filter_event_id
				)
			);
			$expected_filter_pin = ( $filtered_event && ! empty( $filtered_event->gate_pin ) )
				? (string) $filtered_event->gate_pin
				: ( ( $filtered_event && ! empty( $filtered_event->scanner_pin ) ) ? (string) $filtered_event->scanner_pin : '' );

			if ( ! $filtered_event || '' === $expected_filter_pin || ! hash_equals( $expected_filter_pin, $pin ) ) {
				self::check_rate_limit( 'scan_pin_fail', 10, 900, true );
				wp_send_json_error( array( 'status' => 'bad_pin', 'message' => __( 'Invalid Gate Scanner PIN.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) ), 403 );
			}
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$event_pins = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, gate_pin, scanner_pin FROM %i LIMIT 200',
					$events_table
				)
			);
			$pin_matched_any = false;
			foreach ( (array) $event_pins as $ep ) {
				$cand = ! empty( $ep->gate_pin ) ? (string) $ep->gate_pin : (string) $ep->scanner_pin;
				if ( '' !== $cand && hash_equals( $cand, $pin ) ) {
					$pin_matched_any = true;
					break;
				}
			}
			if ( ! $pin_matched_any ) {
				self::check_rate_limit( 'scan_pin_fail', 10, 900, true );
				wp_send_json_error( array( 'status' => 'bad_pin', 'message' => __( 'Invalid Gate Scanner PIN.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) ), 403 );
			}
		}

		// 4. Parse & verify cryptographic HMAC payload.
		$code = $payload;
		if ( 0 === strpos( $payload, 'FLXTKT1:' ) ) {
			$parts = explode( ':', $payload );
			if ( 3 !== count( $parts ) || ! hash_equals( self::sign_ref( $parts[1] ), $parts[2] ) ) {
				wp_send_json_error( array( 'status' => 'forged', 'message' => __( 'Forged cryptographic QR signature!', 'flexext-event-tickets-pdf-pass-qr-scanner' ) ), 403 );
			}
			$code = $parts[1];
		}

		if ( '' === $code || strlen( $code ) > 48 ) {
			wp_send_json_error( array( 'status' => 'not_found', 'message' => __( 'Ticket code not found.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) ), 404 );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ticket = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE ticket_code = %s',
				$tickets_table,
				$code
			)
		);
		if ( ! $ticket ) {
			wp_send_json_error( array( 'status' => 'not_found', 'message' => __( 'Ticket code not found.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) ), 404 );
		}

		if ( $filter_event_id > 0 && (int) $ticket->event_id !== $filter_event_id ) {
			wp_send_json_error(
				array(
					'status'  => 'wrong_event',
					'message' => __( 'This ticket belongs to a different event.', 'flexext-event-tickets-pdf-pass-qr-scanner' ),
				),
				403
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$event        = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$events_table,
				(int) $ticket->event_id
			)
		);
		$expected_pin = ( $event && ! empty( $event->gate_pin ) ) ? (string) $event->gate_pin : ( ( $event && ! empty( $event->scanner_pin ) ) ? (string) $event->scanner_pin : '' );

		if ( '' === $expected_pin || ! hash_equals( $expected_pin, $pin ) ) {
			self::check_rate_limit( 'scan_pin_fail', 10, 900, true );
			wp_send_json_error( array( 'status' => 'bad_pin', 'message' => __( 'Invalid Gate Scanner PIN.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) ), 403 );
		}

		if ( ! in_array( (string) $ticket->payment_status, array( 'confirmed', 'paid' ), true ) ) {
			wp_send_json_error( array( 'status' => 'unconfirmed', 'message' => __( 'Ticket registration is not confirmed.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) ), 403 );
		}

		$used_time = ! empty( $ticket->checked_in_at ) ? $ticket->checked_in_at : $ticket->checkin_at;
		if ( ! empty( $used_time ) || 'checked_in' === $ticket->checkin_status ) {
			wp_send_json_error(
				array(
					'status'  => 'already_used',
					/* translators: %s: UTC check-in timestamp */
					'message' => sprintf( __( 'Ticket already scanned at %s', 'flexext-event-tickets-pdf-pass-qr-scanner' ), (string) $used_time ),
				),
				409
			);
		}

		$now_utc = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$tickets_table,
			array(
				'checkin_status'  => 'checked_in',
				'checkin_at'      => $now_utc,
				'checkin_gate'    => 'Main Gate',
				'checked_in_at'   => $now_utc,
				'checked_in_gate' => 'Main Gate',
			),
			array( 'id' => (int) $ticket->id ),
			array( '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		wp_send_json_success(
			array(
				'ticketCode'   => (string) $ticket->ticket_code,
				'attendeeName' => (string) $ticket->attendee_name,
				'tierName'     => (string) $ticket->tier_name,
				'eventTitle'   => $event ? (string) $event->title : '',
			)
		);
	}

	/**
	 * Stream 1/3 A4 PDF Pass or .ics Calendar download (rate-limited).
	 */
	public function handle_public_downloads() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_pdf = isset( $_GET['flexevtl_pdf'] ) && '1' === sanitize_key( wp_unslash( $_GET['flexevtl_pdf'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_ics = isset( $_GET['flexevtl_ics'] ) && '1' === sanitize_key( wp_unslash( $_GET['flexevtl_ics'] ) );
		if ( ! $is_pdf && ! $is_ics ) {
			return;
		}

		$rl = self::check_rate_limit( 'download', 60, 60, true );
		if ( ! $rl['allowed'] ) {
			header( 'Retry-After: ' . (int) $rl['retry_after'] );
			wp_die( esc_html__( 'Too many download requests. Please try again in a moment.', 'flexext-event-tickets-pdf-pass-qr-scanner' ), '', array( 'response' => 429 ) );
		}

		global $wpdb;
		$events_table  = $wpdb->prefix . 'flexext_events';
		$tickets_table = $wpdb->prefix . 'flexext_tickets';
		$ticket        = null;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sig   = isset( $_GET['sig'] ) ? sanitize_text_field( wp_unslash( $_GET['sig'] ) ) : '';

		if ( '' !== $token ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ticket = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE download_token = %s',
					$tickets_table,
					$token
				)
			);
		} elseif ( '' !== $code && '' !== $sig && hash_equals( self::sign_ref( $code ), $sig ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ticket = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE ticket_code = %s',
					$tickets_table,
					$code
				)
			);
		}

		if ( ! $ticket ) {
			wp_die( esc_html__( 'Invalid or expired ticket link.', 'flexext-event-tickets-pdf-pass-qr-scanner' ), '', array( 'response' => 403 ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$event = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$events_table,
				(int) $ticket->event_id
			)
		);
		if ( ! $event ) {
			wp_die( esc_html__( 'Event not found.', 'flexext-event-tickets-pdf-pass-qr-scanner' ), '', array( 'response' => 404 ) );
		}

		$safe_code = sanitize_file_name( preg_replace( '/[^A-Za-z0-9\-]/', '', (string) $ticket->ticket_code ) );

		if ( $is_ics ) {
			$ics = Flexevtl_Qr_Pdf::generate_ics(
				array(
					'event_title' => (string) $event->title,
					'event_date'  => (string) $event->event_date,
					'venue'       => (string) $event->venue,
					'ticket_code' => (string) $ticket->ticket_code,
				)
			);
			nocache_headers();
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Type: text/calendar; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="event-' . $safe_code . '.ics"' );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- RFC 5545 text/calendar payload.
			echo $ics;
			exit;
		}

		$parsed_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$u_price     = ! empty( $ticket->unit_price ) ? (float) $ticket->unit_price : (float) $ticket->price_amount;
		$price_label = $u_price > 0
			? number_format( $u_price, 2, '.', '' ) . ' ' . $ticket->currency
			: Flexevtl_I18n::t( 'pdf_free_pass' );

		$pdf_bytes = Flexevtl_Qr_Pdf::generate_pdf(
			array(
				'organizer'      => '' !== $event->organizer ? (string) $event->organizer : get_bloginfo( 'name' ),
				'event_title'    => (string) $event->title,
				'event_date'     => (string) $event->event_date,
				'venue'          => (string) $event->venue,
				'attendee_name'  => (string) $ticket->attendee_name,
				'attendee_email' => (string) $ticket->attendee_email,
				'tier_name'      => (string) $ticket->tier_name,
				'price_label'    => $price_label,
				'checked_in_at'  => ! empty( $ticket->checked_in_at ) ? $ticket->checked_in_at : $ticket->checkin_at,
				'ticket_note'    => isset( $event->ticket_note ) ? (string) $event->ticket_note : '',
				'ticket_code'    => (string) $ticket->ticket_code,
				'qr_payload'     => self::make_qr_payload( (string) $ticket->ticket_code ),
				'accent_color'   => (string) $event->accent_color,
				'site_host'      => is_string( $parsed_host ) ? $parsed_host : 'localhost',
			),
			Flexevtl_I18n::pdf_labels()
		);

		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="ticket-' . $safe_code . '.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf_bytes ) );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary %PDF-1.4 stream.
		echo $pdf_bytes;
		exit;
	}

	/**
	 * Register WP Admin menu.
	 */
	public function register_admin_menu() {
		add_menu_page(
			__( 'Event Tickets & QR Scanner', 'flexext-event-tickets-pdf-pass-qr-scanner' ),
			__( 'Event Tickets', 'flexext-event-tickets-pdf-pass-qr-scanner' ),
			'manage_options',
			'flexext-event-tickets',
			array( $this, 'render_admin_page' ),
			'dashicons-tickets-alt',
			58
		);
	}

	/**
	 * Enqueue admin stylesheet only on plugin screen.
	 *
	 * @param string $hook Current admin screen hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( false !== strpos( (string) $hook, 'flexext-event-tickets' ) ) {
			wp_enqueue_style(
				'flexevtl-admin',
				FLEXEVTL_URL . 'assets/css/flexevtl-admin.css',
				array(),
				FLEXEVTL_VERSION
			);
		}
	}

	/**
	 * Save new or edited RSVP event.
	 */
	public function handle_save_event() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) );
		}
		check_admin_referer( 'flexevtl_save_event_nonce' );

		global $wpdb;
		$events_table = $wpdb->prefix . 'flexext_events';
		$event_id     = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;
		$title        = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$dt_raw       = isset( $_POST['event_date_dt'] ) ? sanitize_text_field( wp_unslash( $_POST['event_date_dt'] ) ) : '';
		$tz_raw       = isset( $_POST['event_tz'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', sanitize_text_field( wp_unslash( $_POST['event_tz'] ) ) ) ) : 'CET';
		$event_date   = isset( $_POST['event_date'] ) ? sanitize_text_field( wp_unslash( $_POST['event_date'] ) ) : '';
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})[T\s](\d{2}:\d{2})/', $dt_raw, $m ) ) {
			$event_date = $m[1] . ' ' . $m[2] . ( '' !== $tz_raw ? ' ' . $tz_raw : ' CET' );
		}
		$venue        = isset( $_POST['venue'] ) ? sanitize_text_field( wp_unslash( $_POST['venue'] ) ) : '';
		$organizer    = isset( $_POST['organizer'] ) ? sanitize_text_field( wp_unslash( $_POST['organizer'] ) ) : '';
		$capacity     = isset( $_POST['capacity'] ) ? max( 1, absint( wp_unslash( $_POST['capacity'] ) ) ) : 150;
		$scanner_pin  = isset( $_POST['scanner_pin'] ) ? sanitize_text_field( wp_unslash( $_POST['scanner_pin'] ) ) : '';
		$accent_color = isset( $_POST['accent_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['accent_color'] ) ) : '#0F56B3';
		$ticket_note  = isset( $_POST['ticket_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ticket_note'] ) ) : '';

		if ( '' !== $title ) {
			$pin  = '' !== $scanner_pin ? $scanner_pin : wp_generate_password( 6, false, false );
			$data = array(
				'title'        => $title,
				'event_date'   => $event_date,
				'venue'        => $venue,
				'organizer'    => $organizer,
				'capacity'     => $capacity,
				'scanner_pin'  => $pin,
				'gate_pin'     => $pin,
				'accent_color' => $accent_color ? $accent_color : '#0F56B3',
				'ticket_note'  => $ticket_note,
				'status'       => 'published',
			);
			$formats = array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' );
			if ( $event_id > 0 ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $events_table, $data, array( 'id' => $event_id ), $formats, array( '%d' ) );
			} else {
				$data['created_at'] = gmdate( 'Y-m-d H:i:s' );
				$formats[]          = '%s';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->insert( $events_table, $data, $formats );
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=flexext-event-tickets&notice=saved' ) );
		exit;
	}

	/**
	 * Delete an event and its associated tickets via POST with per-event nonce.
	 */
	public function handle_delete_event() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) );
		}
		$event_id = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;
		check_admin_referer( 'flexevtl_delete_event_' . $event_id );
		if ( $event_id > 0 ) {
			global $wpdb;
			$events_table  = $wpdb->prefix . 'flexext_events';
			$tickets_table = $wpdb->prefix . 'flexext_tickets';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $tickets_table, array( 'event_id' => $event_id ), array( '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $events_table, array( 'id' => $event_id ), array( '%d' ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=flexext-event-tickets&notice=deleted' ) );
		exit;
	}

	/**
	 * Save plugin settings (data retention on uninstall).
	 */
	public function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) );
		}
		check_admin_referer( 'flexevtl_save_settings_nonce' );
		$delete_on_uninstall = isset( $_POST['delete_on_uninstall'] ) && '1' === sanitize_key( wp_unslash( $_POST['delete_on_uninstall'] ) ) ? 1 : 0;
		update_option(
			'flexevtl_settings',
			array(
				'delete_on_uninstall' => $delete_on_uninstall,
			)
		);
		wp_safe_redirect( admin_url( 'admin.php?page=flexext-event-tickets&notice=settings_saved' ) );
		exit;
	}

	/**
	 * Toggle manual check-in status from WP Admin attendee table.
	 */
	public function handle_toggle_checkin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) );
		}
		$ticket_id = isset( $_POST['ticket_id'] ) ? absint( wp_unslash( $_POST['ticket_id'] ) ) : 0;
		check_admin_referer( 'flexevtl_toggle_checkin_' . $ticket_id );

		if ( $ticket_id > 0 ) {
			global $wpdb;
			$tickets_table = $wpdb->prefix . 'flexext_tickets';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT checkin_status, checked_in_at FROM %i WHERE id = %d',
					$tickets_table,
					$ticket_id
				)
			);
			$is_used   = $row && ( 'checked_in' === $row->checkin_status || ! empty( $row->checked_in_at ) );
			$next_stat = $is_used ? 'unused' : 'checked_in';
			$next_time = $is_used ? null : gmdate( 'Y-m-d H:i:s' );
			$next_gate = $is_used ? '' : 'WP Admin';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$tickets_table,
				array(
					'checkin_status'  => $next_stat,
					'checkin_at'      => $next_time,
					'checkin_gate'    => $next_gate,
					'checked_in_at'   => $next_time,
					'checked_in_gate' => $next_gate,
				),
				array( 'id' => $ticket_id )
			);
		}

		wp_safe_redirect( admin_url( 'admin.php?page=flexext-event-tickets' ) );
		exit;
	}

	/**
	 * Escape a single CSV field per RFC 4180 and neutralize spreadsheet formula injection.
	 *
	 * @param mixed $val Cell value.
	 * @return string
	 */
	private static function csv_cell( $val ) {
		$str = (string) ( null === $val ? '' : $val );
		if ( '' !== $str && in_array( $str[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$str = "'" . $str;
		}
		return '"' . str_replace( '"', '""', $str ) . '"';
	}

	/**
	 * Export attendees to RFC 4180 CSV without direct fopen/fclose calls.
	 */
	public function handle_export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'flexext-event-tickets-pdf-pass-qr-scanner' ) );
		}
		check_admin_referer( 'flexevtl_export_csv_nonce' );

		global $wpdb;
		$tickets_table = $wpdb->prefix . 'flexext_tickets';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT ticket_code, attendee_name, attendee_email, tier_name, payment_status, checked_in_at, created_at FROM %i ORDER BY id DESC LIMIT 2000',
				$tickets_table
			),
			ARRAY_A
		);

		$lines   = array();
		$headers = array( 'Ticket Code', 'Attendee Name', 'Email', 'Tier', 'Status', 'Checked-in At (UTC)', 'Issued At (UTC)' );
		$lines[] = implode( ',', array_map( array( __CLASS__, 'csv_cell' ), $headers ) );

		foreach ( (array) $rows as $r ) {
			$lines[] = implode( ',', array_map( array( __CLASS__, 'csv_cell' ), array_values( $r ) ) );
		}

		$csv_output = "\xEF\xBB\xBF" . implode( "\r\n", $lines ) . "\r\n";

		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="attendees-' . gmdate( 'Ymd-His' ) . '.csv"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- RFC 4180 quoted CSV export.
		echo $csv_output;
		exit;
	}

	/**
	 * Render WP Admin Event Tickets Studio.
	 */
	public function render_admin_page() {
		global $wpdb;
		$events_table  = $wpdb->prefix . 'flexext_events';
		$tickets_table = $wpdb->prefix . 'flexext_tickets';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$events = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i ORDER BY id ASC LIMIT 100',
				$events_table
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$tickets = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i ORDER BY id DESC LIMIT 100',
				$tickets_table
			)
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit_id = isset( $_GET['edit_event'] ) ? absint( wp_unslash( $_GET['edit_event'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notice  = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';

		$edit_row = null;
		if ( $edit_id > 0 ) {
			foreach ( (array) $events as $ev ) {
				if ( (int) $ev->id === $edit_id ) {
					$edit_row = $ev;
					break;
				}
			}
		}

		$checked_count = 0;
		foreach ( (array) $tickets as $tk ) {
			if ( ! empty( $tk->checked_in_at ) || 'checked_in' === $tk->checkin_status ) {
				$checked_count++;
			}
		}

		$scanner_page_url = self::find_scanner_page_url();
		$opts             = get_option( 'flexevtl_settings', array() );
		$del_on_uninstall = is_array( $opts ) && ! empty( $opts['delete_on_uninstall'] );
		?>
		<div class="flexevtl-admin-wrap">
			<div class="flexevtl-admin-hdr">
				<div>
					<h1 class="flexevtl-admin-h1"><?php echo esc_html( Flexevtl_I18n::t( 'admin_title' ) ); ?> <span class="flexevtl-ver-tag">v<?php echo esc_html( FLEXEVTL_VERSION ); ?></span></h1>
					<p class="flexevtl-admin-sub"><?php echo esc_html( Flexevtl_I18n::t( 'admin_sub' ) ); ?></p>
				</div>
				<div class="flexevtl-admin-actions">
					<?php if ( '' !== $scanner_page_url ) : ?>
						<a class="button" href="<?php echo esc_url( $scanner_page_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( Flexevtl_I18n::t( 'fe_scanner_link' ) ); ?> &rarr;</a>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'flexevtl_export_csv_nonce' ); ?>
						<input type="hidden" name="action" value="flexevtl_export_csv">
						<button type="submit" class="button button-primary"><?php echo esc_html( Flexevtl_I18n::t( 'btn_csv' ) ); ?></button>
					</form>
				</div>
			</div>

			<?php if ( 'saved' === $notice ) : ?>
				<div class="flexevtl-notice flexevtl-notice-ok" role="status"><?php esc_html_e( 'Event saved successfully.', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></div>
			<?php elseif ( 'deleted' === $notice ) : ?>
				<div class="flexevtl-notice flexevtl-notice-ok" role="status"><?php esc_html_e( 'Event and associated tickets deleted.', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></div>
			<?php elseif ( 'settings_saved' === $notice ) : ?>
				<div class="flexevtl-notice flexevtl-notice-ok" role="status"><?php esc_html_e( 'Settings saved.', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></div>
			<?php endif; ?>

			<div class="flexevtl-pro-banner">
				<div>
					<h2><?php esc_html_e( 'Need Numbered Auditorium Seating, Paid Ticket Tiers & WooCommerce?', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></h2>
					<p><?php esc_html_e( 'Upgrade anytime for interactive Row & Seat auditorium maps (SEAT: A-4), custom hall floorplan uploads, paid VIP/Early-Bird tiers, WooCommerce/Stripe/Przelewy24 BLIK checkout, promo coupons, Organizer Brand Logo inside PDF passes, and 3-per-A4 bulk order sheets.', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></p>
				</div>
				<a class="flexevtl-pro-cta" href="https://flexext.dev/en-gb/product/wordpress-event-tickets-qr-scanner-pro" target="_blank" rel="noopener">
					<?php esc_html_e( 'Explore PRO Edition', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?> &rarr;
				</a>
			</div>

			<div class="flexevtl-grid-2">
				<div class="flexevtl-card">
					<h2 class="flexevtl-card-title"><?php echo esc_html( Flexevtl_I18n::t( 'events_list' ) ); ?> (<?php echo (int) count( (array) $events ); ?>)</h2>
					<?php if ( empty( $events ) ) : ?>
						<p><?php esc_html_e( 'No events created yet.', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></p>
					<?php else : ?>
						<table class="flexevtl-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'ID', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></th>
									<th><?php esc_html_e( 'Event', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></th>
									<th><?php esc_html_e( 'PIN', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></th>
									<th><?php esc_html_e( 'Shortcode', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $events as $ev ) : ?>
									<?php
									$edit_url = admin_url( 'admin.php?page=flexext-event-tickets&edit_event=' . (int) $ev->id );
									$pin_val  = ! empty( $ev->gate_pin ) ? $ev->gate_pin : $ev->scanner_pin;
									?>
									<tr>
										<td>#<?php echo esc_html( (string) $ev->id ); ?></td>
										<td><strong><?php echo esc_html( $ev->title ); ?></strong><br><small><?php echo esc_html( $ev->event_date . ' • ' . $ev->venue ); ?></small></td>
										<td><code><?php echo esc_html( $pin_val ); ?></code></td>
										<td><code>[flexext_event id="<?php echo esc_html( (string) $ev->id ); ?>"]</code></td>
										<td class="flexevtl-row-actions">
											<a class="button button-small" href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( Flexevtl_I18n::t( 'btn_edit' ) ); ?></a>
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="flexevtl-inline-form">
												<?php wp_nonce_field( 'flexevtl_delete_event_' . (int) $ev->id ); ?>
												<input type="hidden" name="action" value="flexevtl_delete_event">
												<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $ev->id ); ?>">
												<button type="submit" class="button button-small"><?php echo esc_html( Flexevtl_I18n::t( 'btn_delete' ) ); ?></button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
					<p class="flexevtl-shortcode-hint">
						<strong><?php esc_html_e( 'Staff QR Scanner Page Shortcode:', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></strong> <code>[flexext_ticket_scanner]</code>
					</p>
				</div>

				<div class="flexevtl-card">
					<h2 class="flexevtl-card-title">
						<?php echo $edit_row ? esc_html( Flexevtl_I18n::t( 'editor_edit' ) . $edit_row->id ) : esc_html( Flexevtl_I18n::t( 'editor_new' ) ); ?>
					</h2>
					<?php
					$parsed_dt = self::parse_stored_datetime( $edit_row ? $edit_row->event_date : '2026-12-12 10:00 CET' );
					$tz_list   = array( 'CET', 'CEST', 'UTC', 'GMT', 'EET', 'EST', 'CST', 'PST' );
					?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'flexevtl_save_event_nonce' ); ?>
						<input type="hidden" name="action" value="flexevtl_save_event">
						<input type="hidden" name="event_id" value="<?php echo $edit_row ? esc_attr( (string) $edit_row->id ) : '0'; ?>">
						<p>
							<label><strong><?php echo esc_html( Flexevtl_I18n::t( 'lbl_title' ) ); ?></strong><br>
							<input type="text" name="title" class="flexevtl-full" value="<?php echo $edit_row ? esc_attr( $edit_row->title ) : ''; ?>" placeholder="<?php echo esc_attr( Flexevtl_I18n::t( 'ph_title' ) ); ?>" required></label>
						</p>
						<div class="flexevtl-grid-date">
							<label><strong><?php echo esc_html( Flexevtl_I18n::t( 'lbl_date' ) ); ?></strong><br>
							<input type="datetime-local" name="event_date_dt" class="flexevtl-full" value="<?php echo esc_attr( $parsed_dt['dt'] ); ?>" required></label>
							<label><strong><?php echo esc_html( Flexevtl_I18n::t( 'lbl_timezone' ) ); ?></strong><br>
							<select name="event_tz" class="flexevtl-full">
								<?php foreach ( $tz_list as $tz_opt ) : ?>
									<option value="<?php echo esc_attr( $tz_opt ); ?>" <?php selected( $parsed_dt['tz'], $tz_opt ); ?>><?php echo esc_html( $tz_opt ); ?></option>
								<?php endforeach; ?>
							</select></label>
							<label><strong><?php echo esc_html( Flexevtl_I18n::t( 'lbl_venue' ) ); ?></strong><br>
							<input type="text" name="venue" class="flexevtl-full" value="<?php echo $edit_row ? esc_attr( $edit_row->venue ) : ''; ?>" placeholder="<?php echo esc_attr( Flexevtl_I18n::t( 'ph_venue' ) ); ?>" required></label>
						</div>
						<div class="flexevtl-grid-3">
							<label><strong><?php echo esc_html( Flexevtl_I18n::t( 'lbl_organizer' ) ); ?></strong><br>
							<input type="text" name="organizer" class="flexevtl-full" value="<?php echo $edit_row ? esc_attr( $edit_row->organizer ) : esc_attr( get_bloginfo( 'name' ) ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></label>
							<label><strong><?php echo esc_html( Flexevtl_I18n::t( 'lbl_capacity' ) ); ?></strong><br>
							<input type="number" name="capacity" class="flexevtl-full" min="1" max="100000" value="<?php echo $edit_row ? esc_attr( (string) $edit_row->capacity ) : '150'; ?>"></label>
							<label><strong><?php echo esc_html( Flexevtl_I18n::t( 'lbl_pin' ) ); ?></strong><br>
							<input type="text" name="scanner_pin" class="flexevtl-full" value="<?php echo $edit_row ? esc_attr( ! empty( $edit_row->gate_pin ) ? $edit_row->gate_pin : $edit_row->scanner_pin ) : '2026'; ?>" required></label>
						</div>
						<div class="flexevtl-grid-2-color">
							<label><strong><?php echo esc_html( Flexevtl_I18n::t( 'lbl_color' ) ); ?></strong><br>
							<input type="color" name="accent_color" class="flexevtl-color-input" value="<?php echo $edit_row && ! empty( $edit_row->accent_color ) ? esc_attr( $edit_row->accent_color ) : '#0F56B3'; ?>"></label>
							<label><strong><?php echo esc_html( Flexevtl_I18n::t( 'lbl_note' ) ); ?></strong><br>
							<input type="text" name="ticket_note" class="flexevtl-full" value="<?php echo $edit_row && isset( $edit_row->ticket_note ) ? esc_attr( (string) $edit_row->ticket_note ) : ''; ?>" placeholder="<?php echo esc_attr( Flexevtl_I18n::t( 'ph_note' ) ); ?>"></label>
						</div>
						<button type="submit" class="button button-primary"><?php echo esc_html( Flexevtl_I18n::t( 'btn_save' ) ); ?></button>
					</form>
				</div>
			</div>

			<div class="flexevtl-card">
				<h2 class="flexevtl-card-title"><?php echo esc_html( Flexevtl_I18n::t( 'roster_title' ) . ' (' . $checked_count . ' / ' . count( (array) $tickets ) . ')' ); ?></h2>
				<?php if ( empty( $tickets ) ) : ?>
					<p><?php esc_html_e( 'No tickets issued yet.', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></p>
				<?php else : ?>
					<table class="flexevtl-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Code', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></th>
								<th><?php esc_html_e( 'Attendee', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></th>
								<th><?php esc_html_e( 'Tier', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></th>
								<th><?php esc_html_e( '1/3 A4 PDF', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></th>
								<th><?php esc_html_e( 'Status', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></th>
								<th><?php esc_html_e( 'Action', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $tickets as $t ) : ?>
								<?php
								$pdf_link = ! empty( $t->download_token )
									? add_query_arg( array( 'flexevtl_pdf' => '1', 'token' => $t->download_token ), home_url( '/' ) )
									: add_query_arg( array( 'flexevtl_pdf' => '1', 'code' => $t->ticket_code, 'sig' => self::sign_ref( $t->ticket_code ) ), home_url( '/' ) );
								$used_at  = ! empty( $t->checked_in_at ) ? $t->checked_in_at : $t->checkin_at;
								$is_used  = ! empty( $used_at ) || 'checked_in' === $t->checkin_status;
								?>
								<tr>
									<td><code><?php echo esc_html( $t->ticket_code ); ?></code></td>
									<td><strong><?php echo esc_html( $t->attendee_name ); ?></strong><br><small><?php echo esc_html( $t->attendee_email ); ?></small></td>
									<td><?php echo esc_html( $t->tier_name ); ?></td>
									<td><a href="<?php echo esc_url( $pdf_link ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'PDF (1/3 A4)', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></a></td>
									<td>
										<?php if ( $is_used ) : ?>
											<span class="flexevtl-pill-err"><?php echo esc_html( __( 'USED', 'flexext-event-tickets-pdf-pass-qr-scanner' ) . ' • ' . $used_at ); ?></span>
										<?php else : ?>
											<span class="flexevtl-pill-ok"><?php esc_html_e( 'VALID', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="flexevtl-inline-form">
											<?php wp_nonce_field( 'flexevtl_toggle_checkin_' . (int) $t->id ); ?>
											<input type="hidden" name="action" value="flexevtl_toggle_checkin">
											<input type="hidden" name="ticket_id" value="<?php echo esc_attr( (string) $t->id ); ?>">
											<button type="submit" class="button button-small">
												<?php echo $is_used ? esc_html( Flexevtl_I18n::t( 'btn_reset' ) ) : esc_html( Flexevtl_I18n::t( 'btn_checkin' ) ); ?>
											</button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<div class="flexevtl-card">
				<h2 class="flexevtl-card-title"><?php esc_html_e( 'Plugin Settings & Data Retention', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'flexevtl_save_settings_nonce' ); ?>
					<input type="hidden" name="action" value="flexevtl_save_settings">
					<p>
						<label>
							<input type="checkbox" name="delete_on_uninstall" value="1" <?php checked( $del_on_uninstall ); ?>>
							<?php esc_html_e( 'Delete all event tables, issued tickets, and plugin options when uninstalling this plugin.', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?>
						</label>
					</p>
					<button type="submit" class="button"><?php esc_html_e( 'Save Settings', 'flexext-event-tickets-pdf-pass-qr-scanner' ); ?></button>
				</form>
			</div>
		</div>
		<?php
	}
}

register_activation_hook( __FILE__, array( 'Flexevtl_Plugin', 'activate' ) );
Flexevtl_Plugin::instance();
