<?php
/**
 * Plugin Name:       Magabrodev AI Crawler Controls
 * Plugin URI:        https://magabrodev.com/katalog-produk/magabro-ai-guard-pro/
 * Description:       Zero-bloat AI Crawler & llms.txt Manager: automatic/static llms.txt generator, granular AI bot robots.txt controller (Training vs Search), per-post noai meta box & validator.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            magabrodev
 * Author URI:        https://magabrodev.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       magabrodev-ai-crawler-controls
 */

defined( 'ABSPATH' ) || exit;

define( 'MAIGL_VERSION', '1.0.0' );
define( 'MAIGL_PLUGIN_FILE', __FILE__ );
define( 'MAIGL_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAIGL_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'MAIGL_OPTION_KEY', 'magabro_ai_guard_lite_settings' );

/**
 * Default settings for Magabrodev AI Crawler Controls.
 *
 * @return array
 */
function maigl_get_default_settings() {
	return array(
		'llms_enabled'      => 1,
		'llms_static_file'  => 1,
		'llms_post_types'   => array( 'post', 'page' ),
		'llms_max_items'           => 100,
		'llms_summary'             => get_bloginfo( 'description' ),
		'llms_license_note'        => '',
		'llms_group_by_category'   => 0,
		'llms_sticky_first'        => 1,
		'x_robots_feeds'           => 1,
		'x_robots_attachments'     => 1,
		'wc_shield_transactional'  => 1,
		'ai_crawl_delay'           => 0,
		'ai_path_guard'            => 1,
		'bot_rules'         => array(
			// Training bots.
			'GPTBot'            => 'default', // default, allow, disallow.
			'Google-Extended'   => 'default',
			'CCBot'             => 'default',
			'Bytespider'        => 'default',
			'anthropic-ai'      => 'default',
			// Search / Citation bots.
			'OAI-SearchBot'     => 'allow',
			'PerplexityBot'     => 'allow',
			'ClaudeBot'         => 'allow',
			'Applebot-Extended' => 'default',
		),
	);
}

/**
 * Retrieve merged settings (statically cached per request).
 *
 * @param bool $refresh Force refresh.
 * @return array
 */
function maigl_get_settings( $refresh = false ) {
	static $cached = null;
	if ( null === $cached || $refresh ) {
		$saved = get_option( MAIGL_OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$cached              = wp_parse_args( $saved, maigl_get_default_settings() );
		$cached['bot_rules'] = wp_parse_args(
			isset( $cached['bot_rules'] ) && is_array( $cached['bot_rules'] ) ? $cached['bot_rules'] : array(),
			maigl_get_default_settings()['bot_rules']
		);
	}
	return $cached;
}

/**
 * Activation hook: initialize defaults and generate static llms.txt if enabled.
 */
function maigl_activate() {
	if ( false === get_option( MAIGL_OPTION_KEY ) ) {
		add_option( MAIGL_OPTION_KEY, maigl_get_default_settings(), '', 'yes' );
	}
	require_once MAIGL_PLUGIN_DIR . 'includes/class-maigl-llms.php';
	MAIGL_LLMS::write_static_file();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'maigl_activate' );

/**
 * Deactivation hook: flush rewrite rules.
 */
function maigl_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'maigl_deactivate' );

/**
 * Initialize modules cleanly.
 */
function maigl_init_plugin() {
	if ( defined( 'MAIGP_VERSION' ) ) {
		if ( is_admin() ) {
			add_action( 'admin_notices', 'maigl_pro_active_notice' );
		}
		return;
	}

	require_once MAIGL_PLUGIN_DIR . 'includes/class-maigl-llms.php';
	require_once MAIGL_PLUGIN_DIR . 'includes/class-maigl-robots.php';

	MAIGL_LLMS::init();
	MAIGL_Robots::init();

	if ( is_admin() ) {
		require_once MAIGL_PLUGIN_DIR . 'includes/class-maigl-admin.php';
		MAIGL_Admin::init();
	}
}
add_action( 'plugins_loaded', 'maigl_init_plugin', 20 );

/**
 * Show notice on Plugins page when Magabro AI Guard Pro is also active.
 */
function maigl_pro_active_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'plugins' !== $screen->id ) {
		return;
	}
	printf(
		'<div class="notice notice-info is-dismissible"><p>%s</p></div>',
		esc_html__( 'Magabro AI Guard Pro is active and already includes all Magabrodev AI Crawler Controls features. You can safely deactivate Magabrodev AI Crawler Controls.', 'magabrodev-ai-crawler-controls' )
	);
}

/**
 * Add Settings link on Plugins list page.
 *
 * @param array $links Existing links.
 * @return array
 */
function maigl_plugin_action_links( $links ) {
	if ( defined( 'MAIGP_VERSION' ) ) {
		return $links;
	}
	$settings_link = sprintf(
		'<a href="%s">%s</a>',
		esc_url( admin_url( 'admin.php?page=magabrodev-ai-crawler-controls' ) ),
		esc_html__( 'Settings', 'magabrodev-ai-crawler-controls' )
	);
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'maigl_plugin_action_links' );
