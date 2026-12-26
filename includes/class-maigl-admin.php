<?php
/**
 * Admin UI & Settings for Magabrodev AI Crawler Controls.
 *
 * @package Magabro_AI_Guard_Lite
 */

defined( 'ABSPATH' ) || exit;

class MAIGL_Admin {

	/**
	 * Initialize admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_menu_icon_styles' ) );
		add_filter( 'site_status_tests', array( __CLASS__, 'register_site_health_tests' ) );
		add_filter( 'manage_post_posts_columns', array( __CLASS__, 'add_ai_policy_column' ) );
		add_filter( 'manage_page_posts_columns', array( __CLASS__, 'add_ai_policy_column' ) );
		add_action( 'manage_post_posts_custom_column', array( __CLASS__, 'render_ai_policy_column' ), 10, 2 );
		add_action( 'manage_page_posts_custom_column', array( __CLASS__, 'render_ai_policy_column' ), 10, 2 );
		add_filter( 'bulk_actions-edit-post', array( __CLASS__, 'register_bulk_actions' ) );
		add_filter( 'bulk_actions-edit-page', array( __CLASS__, 'register_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-post', array( __CLASS__, 'handle_bulk_actions' ), 10, 3 );
		add_filter( 'handle_bulk_actions-edit-page', array( __CLASS__, 'handle_bulk_actions' ), 10, 3 );
		add_action( 'wp_ajax_maigl_simulate_bot', array( __CLASS__, 'ajax_simulate_bot' ) );
		add_action( 'admin_post_maigl_export_settings', array( __CLASS__, 'handle_export_settings' ) );
		add_action( 'admin_post_maigl_import_settings', array( __CLASS__, 'handle_import_settings' ) );
	}

	/**
	 * AJAX AI Bot Access Simulator for testing any URL path against current rules.
	 */
	public static function ajax_simulate_bot() {
		check_ajax_referer( 'maigl_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'magabrodev-ai-crawler-controls' ) ), 403 );
		}

		$bot      = isset( $_POST['bot'] ) ? sanitize_text_field( wp_unslash( $_POST['bot'] ) ) : 'GPTBot';
		$raw_path = isset( $_POST['path'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['path'] ) ) ) : '/';
		if ( '' === $raw_path || '/' !== $raw_path[0] ) {
			$raw_path = '/' . ltrim( $raw_path, '/' );
		}

		$settings = maigl_get_settings( true );
		$rules    = isset( $settings['bot_rules'] ) && is_array( $settings['bot_rules'] ) ? $settings['bot_rules'] : array();
		$mode     = isset( $rules[ $bot ] ) ? $rules[ $bot ] : 'default';

		if ( 'disallow' === $mode ) {
			wp_send_json_success(
				array(
					'allowed' => false,
					'message' => sprintf( 'BLOCKED: %s has Disallow: / in robots.txt.', $bot ),
				)
			);
		}

		if ( 'allow' === $mode && ! empty( $settings['ai_path_guard'] ) ) {
			foreach ( array( '?s=', '/wp-json/', '/cart/', '/checkout/' ) as $guarded ) {
				if ( false !== strpos( $raw_path, $guarded ) ) {
					wp_send_json_success(
						array(
							'allowed' => false,
							'message' => sprintf( 'BLOCKED: %s is blocked on %s by AI Crawl-Budget Path Guard.', $bot, $raw_path ),
						)
					);
				}
			}
		}

		if ( ! empty( $settings['wc_shield_transactional'] ) && preg_match( '#^/(cart|checkout|my-account)(/|$)#i', $raw_path ) ) {
			wp_send_json_success(
				array(
					'allowed' => false,
					'message' => sprintf( 'PROTECTED (NoAI): %s receives X-Robots-Tag: noai, noimageai via WooCommerce Transactional Shield.', $raw_path ),
				)
			);
		}

		$post_id = url_to_postid( home_url( $raw_path ) );
		if ( $post_id > 0 && '1' === get_post_meta( $post_id, '_maigl_noai_meta', true ) ) {
			wp_send_json_success(
				array(
					'allowed' => false,
					'message' => sprintf( 'PROTECTED (NoAI): Post #%d has NoAI meta + X-Robots-Tag enabled.', $post_id ),
				)
			);
		}

		wp_send_json_success(
			array(
				'allowed' => true,
				'message' => sprintf( 'ALLOWED: %s can access %s (robots.txt rule: %s).', $bot, $raw_path, strtoupper( $mode ) ),
			)
		);
	}

	/**
	 * Export plugin settings as JSON.
	 */
	public static function handle_export_settings() {
		check_admin_referer( 'maigl_export_import_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'magabrodev-ai-crawler-controls' ) );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="magabrodev-ai-crawler-settings.json"' );
		echo wp_json_encode( maigl_get_settings( true ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Import plugin settings from JSON file.
	 */
	public static function handle_import_settings() {
		check_admin_referer( 'maigl_export_import_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'magabrodev-ai-crawler-controls' ) );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$tmp = isset( $_FILES['maigl_import_file']['tmp_name'] ) ? (string) $_FILES['maigl_import_file']['tmp_name'] : '';
		if ( '' !== $tmp && is_uploaded_file( $tmp ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$decoded = json_decode( (string) file_get_contents( $tmp ), true );
			if ( is_array( $decoded ) ) {
				update_option( MAIGL_OPTION_KEY, self::sanitize_settings( $decoded ) );
				delete_transient( 'maigl_llms_cache' );
				MAIGL_LLMS::write_static_file();
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=magabrodev-ai-crawler-controls&imported=1' ) );
		exit;
	}

	/**
	 * Add AI Policy column to Posts/Pages list table.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public static function add_ai_policy_column( $columns ) {
		$columns['maigl_ai_policy'] = __( 'AI Policy', 'magabrodev-ai-crawler-controls' );
		return $columns;
	}

	/**
	 * Render AI Policy column cell.
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Post ID.
	 */
	public static function render_ai_policy_column( $column, $post_id ) {
		if ( 'maigl_ai_policy' !== $column ) {
			return;
		}
		$noai = '1' === get_post_meta( $post_id, '_maigl_noai_meta', true );
		$excl = '1' === get_post_meta( $post_id, '_maigl_exclude_llms', true );
		if ( $noai && $excl ) {
			echo '<span style="color:#b91c1c;font-weight:600;">NoAI + Excluded</span>';
		} elseif ( $noai ) {
			echo '<span style="color:#b91c1c;font-weight:600;">NoAI</span>';
		} elseif ( $excl ) {
			echo '<span style="color:#b45309;font-weight:600;">Excluded</span>';
		} else {
			echo '<span style="color:#15803d;">Allowed</span>';
		}
	}

	/**
	 * Register bulk actions for AI Policy in Posts/Pages list.
	 *
	 * @param array $actions Existing bulk actions.
	 * @return array
	 */
	public static function register_bulk_actions( $actions ) {
		$actions['maigl_mark_noai'] = __( 'Mark as NoAI & Exclude from llms.txt', 'magabrodev-ai-crawler-controls' );
		$actions['maigl_allow_ai']  = __( 'Allow AI Indexing & Include in llms.txt', 'magabrodev-ai-crawler-controls' );
		return $actions;
	}

	/**
	 * Handle bulk actions for AI Policy.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $doaction    Action name.
	 * @param array  $post_ids    Selected post IDs.
	 * @return string
	 */
	public static function handle_bulk_actions( $redirect_to, $doaction, $post_ids ) {
		if ( ! in_array( $doaction, array( 'maigl_mark_noai', 'maigl_allow_ai' ), true ) ) {
			return $redirect_to;
		}
		$val = ( 'maigl_mark_noai' === $doaction ) ? '1' : '0';
		foreach ( (array) $post_ids as $pid ) {
			$pid = absint( $pid );
			if ( $pid > 0 && current_user_can( 'edit_post', $pid ) ) {
				update_post_meta( $pid, '_maigl_noai_meta', $val );
				update_post_meta( $pid, '_maigl_exclude_llms', $val );
			}
		}
		delete_transient( 'maigl_llms_cache' );
		MAIGL_LLMS::write_static_file();
		return $redirect_to;
	}

	/**
	 * Register lightweight WordPress Site Health check.
	 *
	 * @param array $tests Site Health tests.
	 * @return array
	 */
	public static function register_site_health_tests( $tests ) {
		$tests['direct']['maigl_ai_guard_status'] = array(
			'label' => __( 'Magabrodev AI Crawler Controls Status', 'magabrodev-ai-crawler-controls' ),
			'test'  => array( __CLASS__, 'run_site_health_test' ),
		);
		return $tests;
	}

	/**
	 * Execute Site Health check for llms.txt and aggressive AI scrapers.
	 *
	 * @return array
	 */
	public static function run_site_health_test() {
		$settings = maigl_get_settings();
		$issues   = array();

		if ( empty( $settings['llms_enabled'] ) ) {
			$issues[] = __( '/llms.txt is currently disabled.', 'magabrodev-ai-crawler-controls' );
		} elseif ( ! empty( $settings['llms_static_file'] ) && false === get_transient( 'maigl_llms_cache' ) ) {
			$issues[] = __( 'Cached /llms.txt has not been generated yet.', 'magabrodev-ai-crawler-controls' );
		}

		if ( file_exists( ABSPATH . 'robots.txt' ) ) {
			$issues[] = __( 'A physical robots.txt file exists in your site root, which overrides WordPress AI bot rules.', 'magabrodev-ai-crawler-controls' );
		}

		$rules = isset( $settings['bot_rules'] ) && is_array( $settings['bot_rules'] ) ? $settings['bot_rules'] : array();
		if ( ( isset( $rules['Bytespider'] ) && 'disallow' !== $rules['Bytespider'] ) || ( isset( $rules['CCBot'] ) && 'disallow' !== $rules['CCBot'] ) ) {
			$issues[] = __( 'Aggressive AI training scrapers (Bytespider / CCBot) are not blocked in robots.txt.', 'magabrodev-ai-crawler-controls' );
		}

		$status = empty( $issues ) ? 'good' : 'recommended';
		$label  = empty( $issues )
			? __( 'Magabrodev AI Crawler Controls is configured properly', 'magabrodev-ai-crawler-controls' )
			: __( 'Magabrodev AI Crawler Controls has recommendations', 'magabrodev-ai-crawler-controls' );

		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Performance & AI Guard', 'magabrodev-ai-crawler-controls' ),
				'color' => 'blue',
			),
			'description' => empty( $issues )
				? '<p>' . esc_html__( 'Your /llms.txt endpoint and AI bot robots.txt rules are active.', 'magabrodev-ai-crawler-controls' ) . '</p>'
				: '<p>' . esc_html( implode( ' ', $issues ) ) . '</p>',
			'actions'     => sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=magabrodev-ai-crawler-controls' ) ),
				esc_html__( 'Configure AI Crawler Controls', 'magabrodev-ai-crawler-controls' )
			),
			'test'        => 'maigl_ai_guard_status',
		);
	}

	/**
	 * Keep custom PNG menu icon crisp at 18x18 in WP Admin sidebar via wp_add_inline_style.
	 */
	public static function enqueue_menu_icon_styles() {
		wp_add_inline_style(
			'wp-admin',
			'#toplevel_page_magabrodev-ai-crawler-controls .wp-menu-image img,#toplevel_page_magabro-dev .wp-menu-image img{width:18px;height:18px;padding-top:7px;opacity:.9;}'
		);
	}

	/**
	 * Register admin menu (grouped under Magabro Dev if 2+ Magabro plugins are active).
	 */
	public static function register_menu() {
		$count  = 0;
		$count += ( defined( 'MSP_VERSION' ) || defined( 'MSL_VERSION' ) ) ? 1 : 0;
		$count += ( defined( 'MSMTP_VERSION' ) || defined( 'MSMTL_VERSION' ) ) ? 1 : 0;
		$count += ( defined( 'MDBP_VERSION' ) || defined( 'MDBL_VERSION' ) ) ? 1 : 0;
		$count += ( defined( 'MAIGP_VERSION' ) || defined( 'MAIGL_VERSION' ) ) ? 1 : 0;
		$count += ( defined( 'MCNTP_VERSION' ) || defined( 'MCNTL_VERSION' ) ) ? 1 : 0;
		$count += ( defined( 'MAGABRO_SEC_VERSION' ) || defined( 'MAGABRO_LITE_VERSION' ) ) ? 1 : 0;
		$count += ( defined( 'MAGABRO_SEO_VERSION' ) || defined( 'MAGABRO_SEO_LITE_VERSION' ) ) ? 1 : 0;

		if ( $count >= 2 ) {
			global $menu;
			$has_parent = false;
			if ( is_array( $menu ) ) {
				foreach ( $menu as $item ) {
					if ( isset( $item[2] ) && 'magabro-dev' === $item[2] ) {
						$has_parent = true;
						break;
					}
				}
			}
			if ( ! $has_parent ) {
				add_menu_page( 'Magabro Dev', 'Magabro Dev', 'manage_options', 'magabro-dev', array( __CLASS__, 'render_page' ), MAIGL_PLUGIN_URL . 'assets/images/icon-white.png', 65 );
			}
			add_submenu_page( 'magabro-dev', __( 'Magabrodev AI Crawler Controls', 'magabrodev-ai-crawler-controls' ), __( 'Magabro AI Guard', 'magabrodev-ai-crawler-controls' ), 'manage_options', 'magabrodev-ai-crawler-controls', array( __CLASS__, 'render_page' ) );
			remove_submenu_page( 'magabro-dev', 'magabro-dev' );
			return;
		}

		add_menu_page(
			__( 'Magabrodev AI Crawler Controls', 'magabrodev-ai-crawler-controls' ),
			__( 'Magabro AI Guard', 'magabrodev-ai-crawler-controls' ),
			'manage_options',
			'magabrodev-ai-crawler-controls',
			array( __CLASS__, 'render_page' ),
			MAIGL_PLUGIN_URL . 'assets/images/icon-white.png',
			68
		);
	}

	/**
	 * Register settings with sanitization.
	 */
	public static function register_settings() {
		register_setting(
			'maigl_settings_group',
			MAIGL_OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => maigl_get_default_settings(),
			)
		);
	}

	/**
	 * Sanitize submitted settings and regenerate static llms.txt.
	 *
	 * @param array $input Raw POST input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$defaults = maigl_get_default_settings();
		$output   = array();

		$output['llms_enabled']     = ! empty( $input['llms_enabled'] ) ? 1 : 0;
		$output['llms_static_file'] = ! empty( $input['llms_static_file'] ) ? 1 : 0;
		$output['llms_max_items']       = isset( $input['llms_max_items'] ) ? max( 10, min( 500, absint( $input['llms_max_items'] ) ) ) : 100;
		$output['llms_summary']         = isset( $input['llms_summary'] ) ? sanitize_textarea_field( $input['llms_summary'] ) : '';
		$output['llms_license_note']       = isset( $input['llms_license_note'] ) ? sanitize_text_field( $input['llms_license_note'] ) : '';
		$output['llms_group_by_category']  = ! empty( $input['llms_group_by_category'] ) ? 1 : 0;
		$output['llms_sticky_first']       = ! empty( $input['llms_sticky_first'] ) ? 1 : 0;
		$output['x_robots_feeds']          = ! empty( $input['x_robots_feeds'] ) ? 1 : 0;
		$output['x_robots_attachments']    = ! empty( $input['x_robots_attachments'] ) ? 1 : 0;
		$output['wc_shield_transactional'] = ! empty( $input['wc_shield_transactional'] ) ? 1 : 0;
		$delay                          = isset( $input['ai_crawl_delay'] ) ? absint( $input['ai_crawl_delay'] ) : 0;
		$output['ai_crawl_delay']       = in_array( $delay, array( 0, 5, 10, 30 ), true ) ? $delay : 0;
		$output['ai_path_guard']        = ! empty( $input['ai_path_guard'] ) ? 1 : 0;

		$raw_pts                   = isset( $input['llms_post_types'] ) && is_array( $input['llms_post_types'] ) ? array_map( 'sanitize_key', $input['llms_post_types'] ) : array();
		$output['llms_post_types'] = array_values( array_intersect( get_post_types( array( 'public' => true ), 'names' ), $raw_pts ) );

		$allowed_modes = array( 'default', 'allow', 'disallow' );
		$clean_bots    = array();
		foreach ( array_keys( $defaults['bot_rules'] ) as $bot ) {
			$mode               = isset( $input['bot_rules'][ $bot ] ) ? sanitize_key( $input['bot_rules'][ $bot ] ) : 'default';
			$clean_bots[ $bot ] = in_array( $mode, $allowed_modes, true ) ? $mode : 'default';
		}
		$output['bot_rules'] = $clean_bots;

		$merged = wp_parse_args( $output, $defaults );
		// Regenerate static file after saving.
		add_action( 'shutdown', array( 'MAIGL_LLMS', 'write_static_file' ) );

		return $merged;
	}

	/**
	 * Enqueue admin CSS & JS.
	 *
	 * @param string $hook_suffix Current hook.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'toplevel_page_magabrodev-ai-crawler-controls', 'magabro-dev_page_magabrodev-ai-crawler-controls' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'maigl-admin', MAIGL_PLUGIN_URL . 'assets/css/admin.css', array(), MAIGL_VERSION );
		wp_enqueue_script( 'maigl-admin', MAIGL_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), MAIGL_VERSION, true );
		wp_localize_script(
			'maigl-admin',
			'maiglAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'maigl_admin_nonce' ),
				'i18n'    => array(
					'error' => __( 'An error occurred. Please try again.', 'magabrodev-ai-crawler-controls' ),
				),
			)
		);
	}

	/**
	 * Render admin page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = maigl_get_settings();
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		$catalog    = MAIGL_Robots::get_bots_catalog();
		$preview    = MAIGL_LLMS::generate_content();
		$hits_24h   = MAIGL_Robots::get_24h_hit_count();
		?>
		<div class="wrap maigl-wrap">
			<div class="maigl-header">
				<div class="maigl-header-brand">
					<a href="https://magabrodev.com" target="_blank" rel="noopener noreferrer">
						<img src="<?php echo esc_url( MAIGL_PLUGIN_URL . 'assets/images/logo-white.png' ); ?>" alt="Magabro Dev" class="maigl-brand-logo" />
					</a>
					<div>
						<h1><?php esc_html_e( 'Magabrodev AI Crawler Controls', 'magabrodev-ai-crawler-controls' ); ?> <span class="maigl-badge">v<?php echo esc_html( MAIGL_VERSION ); ?></span></h1>
						<p>
							<?php esc_html_e( 'AI Crawler & llms.txt Manager by', 'magabrodev-ai-crawler-controls' ); ?>
							<a href="https://magabrodev.com" target="_blank" rel="noopener noreferrer" class="maigl-dev-link">Magabro Dev</a>
						</p>
					</div>
				</div>
				<a href="#pro" class="maigl-pro-cta maigl-tab-trigger" data-tab="pro"><?php esc_html_e( 'Upgrade to Pro', 'magabrodev-ai-crawler-controls' ); ?> &rarr;</a>
			</div>

			<div class="maigl-activity-banner <?php echo $hits_24h > 0 ? 'has-hits' : ''; ?>">
				<div class="maigl-activity-info">
					<span class="maigl-activity-dot" aria-hidden="true"></span>
					<div>
						<strong>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: formatted number of AI bot requests in the last 24 hours. */
									_n(
										'%s AI bot request detected in the last 24 hours',
										'%s AI bot requests detected in the last 24 hours',
										$hits_24h,
										'magabrodev-ai-crawler-controls'
									),
									number_format_i18n( $hits_24h )
								)
							);
							?>
						</strong>
						<span class="maigl-activity-desc">
							<?php esc_html_e( 'Upgrade to Pro to view per-bot breakdown, rate-limit aggressive scrapers, and enable clean .md endpoints.', 'magabrodev-ai-crawler-controls' ); ?>
						</span>
					</div>
				</div>
				<a href="#pro" class="maigl-activity-cta maigl-tab-trigger" data-tab="pro">
					<?php esc_html_e( 'Unlock Pro Protection', 'magabrodev-ai-crawler-controls' ); ?> &rarr;
				</a>
			</div>

			<?php settings_errors(); ?>

			<nav class="maigl-tabs" role="tablist">
				<button type="button" class="maigl-tab is-active" data-tab="llms"><?php esc_html_e( 'llms.txt Generator & Validator', 'magabrodev-ai-crawler-controls' ); ?></button>
				<button type="button" class="maigl-tab" data-tab="robots"><?php esc_html_e( 'AI Bot robots.txt Controller', 'magabrodev-ai-crawler-controls' ); ?></button>
				<button type="button" class="maigl-tab" data-tab="health"><?php esc_html_e( 'System Health', 'magabrodev-ai-crawler-controls' ); ?></button>
				<button type="button" class="maigl-tab" data-tab="help"><?php esc_html_e( 'Help & Partner', 'magabrodev-ai-crawler-controls' ); ?></button>
				<button type="button" class="maigl-tab maigl-tab-pro" data-tab="pro"><?php esc_html_e( 'Pro Features & Pricing', 'magabrodev-ai-crawler-controls' ); ?></button>
			</nav>

			<form method="post" action="options.php">
				<?php settings_fields( 'maigl_settings_group' ); ?>

				<!-- Tab 1: llms.txt Generator & Validator -->
				<div class="maigl-tab-panel is-active" id="maigl-panel-llms">
					<div class="maigl-card">
						<h2><?php esc_html_e( 'llms.txt Configuration (llmstxt.org Standard)', 'magabrodev-ai-crawler-controls' ); ?></h2>
						<table class="form-table">
							<tr>
								<th><?php esc_html_e( 'Enable /llms.txt', 'magabrodev-ai-crawler-controls' ); ?></th>
								<td><label><input type="checkbox" name="<?php echo esc_attr( MAIGL_OPTION_KEY ); ?>[llms_enabled]" value="1" <?php checked( 1, (int) $settings['llms_enabled'] ); ?> /> <?php esc_html_e( 'Serve /llms.txt at site root', 'magabrodev-ai-crawler-controls' ); ?></label></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Static File Caching', 'magabrodev-ai-crawler-controls' ); ?></th>
								<td><label><input type="checkbox" name="<?php echo esc_attr( MAIGL_OPTION_KEY ); ?>[llms_static_file]" value="1" <?php checked( 1, (int) $settings['llms_static_file'] ); ?> /> <?php esc_html_e( 'Write static /llms.txt file (zero PHP/MySQL load when bots crawl)', 'magabrodev-ai-crawler-controls' ); ?></label></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Included Post Types', 'magabrodev-ai-crawler-controls' ); ?></th>
								<td>
									<?php foreach ( $post_types as $pt_slug => $pt_obj ) : ?>
										<?php if ( 'attachment' === $pt_slug ) { continue; } ?>
										<label style="margin-right:14px;">
											<input type="checkbox" name="<?php echo esc_attr( MAIGL_OPTION_KEY ); ?>[llms_post_types][]" value="<?php echo esc_attr( $pt_slug ); ?>" <?php checked( in_array( $pt_slug, (array) $settings['llms_post_types'], true ) ); ?> />
											<?php echo esc_html( $pt_obj->labels->name ); ?>
										</label>
									<?php endforeach; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Max Items per Post Type', 'magabrodev-ai-crawler-controls' ); ?></th>
								<td><input type="number" min="10" max="500" name="<?php echo esc_attr( MAIGL_OPTION_KEY ); ?>[llms_max_items]" value="<?php echo esc_attr( $settings['llms_max_items'] ); ?>" class="small-text" /></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Site Summary (Blockquote)', 'magabrodev-ai-crawler-controls' ); ?></th>
								<td><textarea name="<?php echo esc_attr( MAIGL_OPTION_KEY ); ?>[llms_summary]" rows="2" class="large-text"><?php echo esc_textarea( $settings['llms_summary'] ); ?></textarea></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Section Ordering & Grouping', 'magabrodev-ai-crawler-controls' ); ?></th>
								<td>
									<label><input type="checkbox" name="<?php echo esc_attr( MAIGL_OPTION_KEY ); ?>[llms_group_by_category]" value="1" <?php checked( 1, (int) $settings['llms_group_by_category'] ); ?> /> <?php esc_html_e( 'Group Posts by Primary Category (Topic Clusters)', 'magabrodev-ai-crawler-controls' ); ?></label><br>
									<label><input type="checkbox" name="<?php echo esc_attr( MAIGL_OPTION_KEY ); ?>[llms_sticky_first]" value="1" <?php checked( 1, (int) $settings['llms_sticky_first'] ); ?> /> <?php esc_html_e( 'Prioritize Sticky Posts First', 'magabrodev-ai-crawler-controls' ); ?></label>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'AI Content License / Usage Note', 'magabrodev-ai-crawler-controls' ); ?></th>
								<td>
									<input type="text" name="<?php echo esc_attr( MAIGL_OPTION_KEY ); ?>[llms_license_note]" value="<?php echo esc_attr( $settings['llms_license_note'] ); ?>" class="regular-text" style="width:100%;max-width:520px;" placeholder="All articles are copyrighted; AI training requires permission." />
									<p class="description"><?php esc_html_e( 'Optional content licensing notice included at the top of /llms.txt.', 'magabrodev-ai-crawler-controls' ); ?></p>
								</td>
							</tr>
						</table>
						<?php submit_button( __( 'Save & Regenerate llms.txt', 'magabrodev-ai-crawler-controls' ) ); ?>
					</div>

					<div class="maigl-card">
						<div class="maigl-card-header-flex">
							<div>
								<h2><?php esc_html_e( 'Built-in llms.txt Validator & Previewer', 'magabrodev-ai-crawler-controls' ); ?></h2>
								<p class="maigl-subtitle">
									<?php esc_html_e( 'Public URL:', 'magabrodev-ai-crawler-controls' ); ?>
									<a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( home_url( '/llms.txt' ) ); ?></a>
									&bull;
									<strong><?php echo esc_html( sprintf( '%s chars (~%s tokens)', number_format_i18n( strlen( $preview ) ), number_format_i18n( (int) ceil( strlen( $preview ) / 4 ) ) ) ); ?></strong>
								</p>
							</div>
							<div style="display:flex; gap:8px;">
								<button type="button" id="maigl-regen-llms-btn" class="button"><?php esc_html_e( 'Regenerate Now', 'magabrodev-ai-crawler-controls' ); ?></button>
								<button type="button" id="maigl-validate-llms-btn" class="button button-primary"><?php esc_html_e( 'Validate HTTP 200 OK', 'magabrodev-ai-crawler-controls' ); ?></button>
							</div>
						</div>
						<div id="maigl-llms-notice" class="maigl-ajax-notice" style="display:none;"></div>
						<pre id="maigl-llms-preview" class="maigl-preview-box"><?php echo esc_html( $preview ); ?></pre>
					</div>
				</div>

				<!-- Tab 2: Granular AI Bot robots.txt Controller -->
				<div class="maigl-tab-panel" id="maigl-panel-robots">
					<?php if ( file_exists( ABSPATH . 'robots.txt' ) ) : ?>
						<div class="maigl-warning-banner">
							<strong><?php esc_html_e( 'Physical robots.txt File Detected!', 'magabrodev-ai-crawler-controls' ); ?></strong>
							<?php esc_html_e( 'A physical robots.txt file exists in your site root (ABSPATH). Web servers serve physical files directly and ignore WordPress robots_txt filter rules. Rename or remove the physical robots.txt file to let WordPress manage AI bot rules dynamically.', 'magabrodev-ai-crawler-controls' ); ?>
						</div>
					<?php endif; ?>

					<div class="maigl-card maigl-preset-bar">
						<div>
							<strong><?php esc_html_e( '1-Click Recommended Presets:', 'magabrodev-ai-crawler-controls' ); ?></strong>
							<span class="maigl-subtitle" style="margin:0;"><?php esc_html_e( 'Quickly apply rules across all AI crawlers, then click Save.', 'magabrodev-ai-crawler-controls' ); ?></span>
						</div>
						<div class="maigl-preset-actions">
							<button type="button" class="button button-primary maigl-preset-btn" data-preset="geo"><?php esc_html_e( 'GEO Balanced (Recommended)', 'magabrodev-ai-crawler-controls' ); ?></button>
							<button type="button" class="button maigl-preset-btn" data-preset="block_all"><?php esc_html_e( 'Strict Protection (Block All)', 'magabrodev-ai-crawler-controls' ); ?></button>
							<button type="button" class="button maigl-preset-btn" data-preset="allow_all"><?php esc_html_e( 'Open Access (Allow All)', 'magabrodev-ai-crawler-controls' ); ?></button>
						</div>
						<div id="maigl-preset-notice" class="maigl-ajax-notice is-success" style="display:none; width:100%; margin:8px 0 0;"><?php esc_html_e( 'Preset applied. Click "Save robots.txt Rules" below to save your changes.', 'magabrodev-ai-crawler-controls' ); ?></div>
					</div>

					<?php foreach ( $catalog as $group_key => $group ) : ?>
						<div class="maigl-card">
							<h2><?php echo esc_html( $group['label'] ); ?></h2>
							<table class="widefat striped" style="margin-top:12px;">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Bot User-Agent', 'magabrodev-ai-crawler-controls' ); ?></th>
										<th><?php esc_html_e( 'Purpose', 'magabrodev-ai-crawler-controls' ); ?></th>
										<th style="width:180px;"><?php esc_html_e( 'robots.txt Rule', 'magabrodev-ai-crawler-controls' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $group['bots'] as $bot => $desc ) : ?>
										<?php $val = isset( $settings['bot_rules'][ $bot ] ) ? $settings['bot_rules'][ $bot ] : 'default'; ?>
										<tr>
											<td><code><?php echo esc_html( $bot ); ?></code></td>
											<td><?php echo esc_html( $desc ); ?></td>
											<td>
												<select class="maigl-bot-select" data-bot-group="<?php echo esc_attr( $group_key ); ?>" name="<?php echo esc_attr( MAIGL_OPTION_KEY . '[bot_rules][' . $bot . ']' ); ?>">
													<option value="default" <?php selected( $val, 'default' ); ?>><?php esc_html_e( 'Default (Not specified)', 'magabrodev-ai-crawler-controls' ); ?></option>
													<option value="allow" <?php selected( $val, 'allow' ); ?>><?php esc_html_e( 'Allow: /', 'magabrodev-ai-crawler-controls' ); ?></option>
													<option value="disallow" <?php selected( $val, 'disallow' ); ?>><?php esc_html_e( 'Disallow: /', 'magabrodev-ai-crawler-controls' ); ?></option>
												</select>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endforeach; ?>
					<?php
					$seo_conflicts = array();
					if ( defined( 'MAGABRO_SEO_VERSION' ) ) {
						$seo_conflicts[] = 'Magabro SEO';
					}
					if ( defined( 'WPSEO_VERSION' ) ) {
						$seo_conflicts[] = 'Yoast SEO';
					}
					if ( defined( 'RANK_MATH_VERSION' ) ) {
						$seo_conflicts[] = 'Rank Math';
					}
					if ( defined( 'AIOSEO_VERSION' ) ) {
						$seo_conflicts[] = 'All in One SEO';
					}
					?>
					<?php if ( ! empty( $seo_conflicts ) ) : ?>
						<div class="notice notice-info inline" style="margin:0 0 14px;">
							<p>
								<strong><?php esc_html_e( 'SEO Plugin Detected:', 'magabrodev-ai-crawler-controls' ); ?></strong>
								<?php
								/* translators: %s: active SEO plugin names */
								printf( esc_html__( '%s is active. AI bot rules are appended safely at priority 999 without overwriting your SEO plugin rules, and X-Robots-Tag headers use non-destructive mode.', 'magabrodev-ai-crawler-controls' ), esc_html( implode( ', ', $seo_conflicts ) ) );
								?>
							</p>
						</div>
					<?php endif; ?>

					<div class="maigl-card">
						<h2><?php esc_html_e( 'HTTP X-Robots-Tag & Crawl-Budget Protection', 'magabrodev-ai-crawler-controls' ); ?></h2>
						<table class="form-table">
							<tr>
								<th><?php esc_html_e( 'X-Robots-Tag: noai, noimageai', 'magabrodev-ai-crawler-controls' ); ?></th>
								<td>
									<label><input type="checkbox" name="<?php echo esc_attr( MAIGL_OPTION_KEY ); ?>[x_robots_feeds]" value="1" <?php checked( 1, (int) $settings['x_robots_feeds'] ); ?> /> <?php esc_html_e( 'Protect RSS / Atom Feeds (/feed/) with X-Robots-Tag: noai', 'magabrodev-ai-crawler-controls' ); ?></label><br>
									<label><input type="checkbox" name="<?php echo esc_attr( MAIGL_OPTION_KEY ); ?>[x_robots_attachments]" value="1" <?php checked( 1, (int) $settings['x_robots_attachments'] ); ?> /> <?php esc_html_e( 'Protect Media Attachment pages with X-Robots-Tag: noai, noimageai', 'magabrodev-ai-crawler-controls' ); ?></label><br>
									<label><input type="checkbox" name="<?php echo esc_attr( MAIGL_OPTION_KEY ); ?>[wc_shield_transactional]" value="1" <?php checked( 1, (int) $settings['wc_shield_transactional'] ); ?> /> <?php esc_html_e( 'WooCommerce Transactional Shield (auto-NoAI on /cart/, /checkout/, /my-account/)', 'magabrodev-ai-crawler-controls' ); ?></label>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'AI Crawl-Budget Guard', 'magabrodev-ai-crawler-controls' ); ?></th>
								<td>
									<label><input type="checkbox" name="<?php echo esc_attr( MAIGL_OPTION_KEY ); ?>[ai_path_guard]" value="1" <?php checked( 1, (int) $settings['ai_path_guard'] ); ?> /> <?php esc_html_e( 'Disallow search (?s=), REST (/wp-json/), /cart/ & /checkout/ for allowed AI crawlers', 'magabrodev-ai-crawler-controls' ); ?></label><br><br>
									<label><?php esc_html_e( 'Crawl-delay for allowed AI bots:', 'magabrodev-ai-crawler-controls' ); ?>
										<select name="<?php echo esc_attr( MAIGL_OPTION_KEY ); ?>[ai_crawl_delay]">
											<option value="0" <?php selected( 0, (int) $settings['ai_crawl_delay'] ); ?>><?php esc_html_e( 'None (0s)', 'magabrodev-ai-crawler-controls' ); ?></option>
											<option value="5" <?php selected( 5, (int) $settings['ai_crawl_delay'] ); ?>>5s</option>
											<option value="10" <?php selected( 10, (int) $settings['ai_crawl_delay'] ); ?>>10s</option>
											<option value="30" <?php selected( 30, (int) $settings['ai_crawl_delay'] ); ?>>30s</option>
										</select>
									</label>
								</td>
							</tr>
						</table>
					</div>

					<?php
					$blocked_bots = array();
					foreach ( $settings['bot_rules'] as $b_name => $b_mode ) {
						if ( 'disallow' === $b_mode ) {
							$blocked_bots[] = preg_quote( $b_name, '/' );
						}
					}
					$ua_regex = ! empty( $blocked_bots ) ? implode( '|', $blocked_bots ) : 'Bytespider|CCBot|GPTBot';
					?>
					<div class="maigl-card">
						<h2><?php esc_html_e( 'AI Bot Access Simulator (Test Any URL)', 'magabrodev-ai-crawler-controls' ); ?></h2>
						<p class="maigl-subtitle"><?php esc_html_e( 'Simulate whether an AI crawler can access a specific URL path under your current saved rules:', 'magabrodev-ai-crawler-controls' ); ?></p>
						<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
							<select id="maigl-sim-bot">
								<?php foreach ( $catalog as $grp ) : ?>
									<?php foreach ( array_keys( $grp['bots'] ) as $b_key ) : ?>
										<option value="<?php echo esc_attr( $b_key ); ?>"><?php echo esc_html( $b_key ); ?></option>
									<?php endforeach; ?>
								<?php endforeach; ?>
							</select>
							<input type="text" id="maigl-sim-path" value="/cart/" class="regular-text" placeholder="/sample-post/" />
							<button type="button" id="maigl-sim-btn" class="button button-secondary"><?php esc_html_e( 'Simulate Access', 'magabrodev-ai-crawler-controls' ); ?></button>
						</div>
						<div id="maigl-sim-result" class="maigl-ajax-notice" style="display:none;margin-top:10px;"></div>
					</div>

					<div class="maigl-card">
						<h2><?php esc_html_e( 'Copy-Ready Server Rules (.htaccess / Nginx)', 'magabrodev-ai-crawler-controls' ); ?></h2>
						<p class="maigl-subtitle"><?php esc_html_e( 'Optional read-only snippets generated from your Disallowed AI bots above:', 'magabrodev-ai-crawler-controls' ); ?></p>
						<p><strong>Apache (.htaccess):</strong></p>
						<pre class="maigl-preview-box" style="max-height:110px;">RewriteEngine On
RewriteCond %{HTTP_USER_AGENT} (<?php echo esc_html( $ua_regex ); ?>) [NC]
RewriteRule .* - [F,L]</pre>
						<p><strong>Nginx:</strong></p>
						<pre class="maigl-preview-box" style="max-height:110px;">if ($http_user_agent ~* "(<?php echo esc_html( $ua_regex ); ?>)") {
    return 403;
}</pre>
					</div>

					<?php submit_button( __( 'Save robots.txt Rules', 'magabrodev-ai-crawler-controls' ) ); ?>
				</div>

				<!-- Tab 3: Pro Features & Pricing -->
				<div class="maigl-tab-panel" id="maigl-panel-pro">
					<div class="maigl-card">
						<h2><?php esc_html_e( 'Stop 508 Resource Limits & Boost GEO Visibility with Magabro AI Guard Pro', 'magabrodev-ai-crawler-controls' ); ?></h2>
						<div class="maigl-pro-grid">
							<div class="maigl-pro-feature"><h3><?php esc_html_e( 'llms-full.txt & Clean Markdown (?format=md / .md)', 'magabrodev-ai-crawler-controls' ); ?></h3><p><?php esc_html_e( 'Serves clean, static-cached Markdown to LLMs—cutting bandwidth up to 80% with zero DB queries.', 'magabrodev-ai-crawler-controls' ); ?></p></div>
							<div class="maigl-pro-feature"><h3><?php esc_html_e( 'Early-Hook Bot Blocker & Rate Limiter', 'magabrodev-ai-crawler-controls' ); ?></h3><p><?php esc_html_e( 'Blocks rogue AI scrapers (403/429) before themes load and enforces per-bot requests/minute limits.', 'magabrodev-ai-crawler-controls' ); ?></p></div>
							<div class="maigl-pro-feature"><h3><?php esc_html_e( 'AI Crawler Activity & Bandwidth Monitor', 'magabrodev-ai-crawler-controls' ); ?></h3><p><?php esc_html_e( 'Tracks top AI bots, most-scraped URLs, and blocked requests with configurable log retention.', 'magabrodev-ai-crawler-controls' ); ?></p></div>
							<div class="maigl-pro-feature"><h3><?php esc_html_e( 'Cloudflare WAF / .htaccess / Nginx Exporter', 'magabrodev-ai-crawler-controls' ); ?></h3><p><?php esc_html_e( '1-click export of edge/server blocking rules before AI bots ever touch PHP.', 'magabrodev-ai-crawler-controls' ); ?></p></div>
							<div class="maigl-pro-feature"><h3><?php esc_html_e( 'Custom AI Attribution & Prompt Instructions', 'magabrodev-ai-crawler-controls' ); ?></h3><p><?php esc_html_e( 'Instructs AI engines to cite your canonical domain URL when summarizing your data.', 'magabrodev-ai-crawler-controls' ); ?></p></div>
						</div>
						<h3><?php esc_html_e( 'License Plans', 'magabrodev-ai-crawler-controls' ); ?></h3>
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'License Plan', 'magabrodev-ai-crawler-controls' ); ?></th>
									<th><?php esc_html_e( 'Annual Price', 'magabrodev-ai-crawler-controls' ); ?></th>
									<th><?php esc_html_e( 'Lifetime (LTD)', 'magabrodev-ai-crawler-controls' ); ?></th>
									<th><?php esc_html_e( 'Ideal For', 'magabrodev-ai-crawler-controls' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<tr><td><strong><?php esc_html_e( 'Personal (1 Site)', 'magabrodev-ai-crawler-controls' ); ?></strong></td><td>$24 / year</td><td>$59 (one-time)</td><td><?php esc_html_e( 'Niche blogs, docs sites, or stores optimizing AI citations & server protection.', 'magabrodev-ai-crawler-controls' ); ?></td></tr>
								<tr><td><strong><?php esc_html_e( 'Creator / Plus (5 Sites)', 'magabrodev-ai-crawler-controls' ); ?></strong></td><td>$49 / year</td><td>$119 (one-time)</td><td><?php esc_html_e( 'Publishers & affiliate marketers needing AI crawler analytics & Cloudflare WAF rules.', 'magabrodev-ai-crawler-controls' ); ?></td></tr>
								<tr><td><strong><?php esc_html_e( 'Agency / Unlimited Sites', 'magabrodev-ai-crawler-controls' ); ?></strong></td><td>$89 / year</td><td>$199 (one-time)</td><td><?php esc_html_e( 'SEO/GEO agencies and developers offering AI Search Readiness to clients.', 'magabrodev-ai-crawler-controls' ); ?></td></tr>
							</tbody>
						</table>
						<p style="margin-top:16px;"><a href="https://lisensi.magabrodev.com" target="_blank" rel="noopener noreferrer" class="button button-primary"><?php esc_html_e( 'Get Pro License at lisensi.magabrodev.com', 'magabrodev-ai-crawler-controls' ); ?> &nearr;</a></p>
					</div>
				</div>
			</form>

			<!-- Tab 4: System Health & Server Info -->
			<div class="maigl-tab-panel" id="maigl-panel-health">
				<?php
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$noai_count = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM `{$wpdb->postmeta}` WHERE meta_key = %s AND meta_value = %s",
						'_maigl_noai_meta',
						'1'
					)
				);
				$disk_free  = function_exists( 'disk_free_space' ) ? @disk_free_space( ABSPATH ) : false;
				?>
				<div class="maigl-card">
					<h2><?php esc_html_e( 'System Health & Server Info', 'magabrodev-ai-crawler-controls' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<tr><th><?php esc_html_e( 'PHP Version', 'magabrodev-ai-crawler-controls' ); ?></th><td><?php echo esc_html( PHP_VERSION ); ?></td></tr>
							<tr><th><?php esc_html_e( 'WordPress Version', 'magabrodev-ai-crawler-controls' ); ?></th><td><?php echo esc_html( get_bloginfo( 'version' ) ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Database Connection', 'magabrodev-ai-crawler-controls' ); ?></th><td><?php echo ! empty( $wpdb->dbh ) ? esc_html__( 'Connected', 'magabrodev-ai-crawler-controls' ) : esc_html__( 'Unavailable', 'magabrodev-ai-crawler-controls' ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Required Extensions', 'magabrodev-ai-crawler-controls' ); ?></th><td>cURL: <?php echo function_exists( 'curl_init' ) ? 'OK' : 'Missing'; ?> &bull; OpenSSL: <?php echo extension_loaded( 'openssl' ) ? 'OK' : 'Missing'; ?> &bull; JSON: <?php echo function_exists( 'json_encode' ) ? 'OK' : 'Missing'; ?></td></tr>
							<tr><th><?php esc_html_e( 'Available Disk Space', 'magabrodev-ai-crawler-controls' ); ?></th><td><?php echo false !== $disk_free ? esc_html( size_format( (int) $disk_free ) ) : 'N/A'; ?></td></tr>
							<tr><th><?php esc_html_e( 'llms.txt Transient Cache', 'magabrodev-ai-crawler-controls' ); ?></th><td><?php echo false !== get_transient( 'maigl_llms_cache' ) ? esc_html__( 'Cached', 'magabrodev-ai-crawler-controls' ) : esc_html__( 'Not cached yet', 'magabrodev-ai-crawler-controls' ); ?></td></tr>
							<tr><th><?php esc_html_e( 'NoAI Protected Posts', 'magabrodev-ai-crawler-controls' ); ?></th><td><?php echo esc_html( number_format_i18n( $noai_count ) ); ?></td></tr>
						</tbody>
					</table>
				</div>
			</div>

			<!-- Tab 5: Help, Official Documentation & Partner Program -->
			<div class="maigl-tab-panel" id="maigl-panel-help">
				<div class="maigl-card">
					<h2><?php esc_html_e( 'Help, Official Documentation & Partner Program', 'magabrodev-ai-crawler-controls' ); ?></h2>
					<p><?php esc_html_e( 'Explore guides for llms.txt configuration, AI crawler controls, and the Magabrodev partner program:', 'magabrodev-ai-crawler-controls' ); ?></p>
					<div style="display:flex;gap:10px;flex-wrap:wrap;margin:14px 0;">
						<a href="https://en.docs.magabrodev.com/" target="_blank" rel="noopener noreferrer" class="button button-primary"><?php esc_html_e( 'Global Documentation (en.docs.magabrodev.com)', 'magabrodev-ai-crawler-controls' ); ?> &nearr;</a>
						<a href="https://magabrodev.com/patner" target="_blank" rel="noopener noreferrer" class="button"><?php esc_html_e( 'Partner / Affiliate / Reseller Program', 'magabrodev-ai-crawler-controls' ); ?> &nearr;</a>
					</div>
				</div>
			</div>

			<div class="maigl-card" style="margin-top:18px;">
				<h2><?php esc_html_e( 'Import / Export Settings (JSON)', 'magabrodev-ai-crawler-controls' ); ?></h2>
				<div style="display:flex;gap:16px;flex-wrap:wrap;align-items:center;">
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=maigl_export_settings' ), 'maigl_export_import_nonce' ) ); ?>" class="button"><?php esc_html_e( 'Export Settings (.json)', 'magabrodev-ai-crawler-controls' ); ?></a>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="display:flex;gap:8px;align-items:center;">
						<input type="hidden" name="action" value="maigl_import_settings" />
						<?php wp_nonce_field( 'maigl_export_import_nonce' ); ?>
						<input type="file" name="maigl_import_file" accept=".json,application/json" required />
						<button type="submit" class="button"><?php esc_html_e( 'Import Settings', 'magabrodev-ai-crawler-controls' ); ?></button>
					</form>

			<!-- Tab 4: System Health & Server Info -->
			<div class="maigl-tab-panel" id="maigl-panel-health">
				<?php
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$noai_count = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM `{$wpdb->postmeta}` WHERE meta_key = %s AND meta_value = %s",
						'_maigl_noai_meta',
						'1'
					)
				);
				$disk_free  = function_exists( 'disk_free_space' ) ? @disk_free_space( ABSPATH ) : false;
				?>
				<div class="maigl-card">
					<h2><?php esc_html_e( 'System Health & Server Info', 'magabrodev-ai-crawler-controls' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<tr><th><?php esc_html_e( 'PHP Version', 'magabrodev-ai-crawler-controls' ); ?></th><td><?php echo esc_html( PHP_VERSION ); ?></td></tr>
							<tr><th><?php esc_html_e( 'WordPress Version', 'magabrodev-ai-crawler-controls' ); ?></th><td><?php echo esc_html( get_bloginfo( 'version' ) ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Database Connection', 'magabrodev-ai-crawler-controls' ); ?></th><td><?php echo ! empty( $wpdb->dbh ) ? esc_html__( 'Connected', 'magabrodev-ai-crawler-controls' ) : esc_html__( 'Unavailable', 'magabrodev-ai-crawler-controls' ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Required Extensions', 'magabrodev-ai-crawler-controls' ); ?></th><td>cURL: <?php echo function_exists( 'curl_init' ) ? 'OK' : 'Missing'; ?> &bull; OpenSSL: <?php echo extension_loaded( 'openssl' ) ? 'OK' : 'Missing'; ?> &bull; JSON: <?php echo function_exists( 'json_encode' ) ? 'OK' : 'Missing'; ?></td></tr>
							<tr><th><?php esc_html_e( 'Available Disk Space', 'magabrodev-ai-crawler-controls' ); ?></th><td><?php echo false !== $disk_free ? esc_html( size_format( (int) $disk_free ) ) : 'N/A'; ?></td></tr>
							<tr><th><?php esc_html_e( 'llms.txt Transient Cache', 'magabrodev-ai-crawler-controls' ); ?></th><td><?php echo false !== get_transient( 'maigl_llms_cache' ) ? esc_html__( 'Cached', 'magabrodev-ai-crawler-controls' ) : esc_html__( 'Not cached yet', 'magabrodev-ai-crawler-controls' ); ?></td></tr>
							<tr><th><?php esc_html_e( 'NoAI Protected Posts', 'magabrodev-ai-crawler-controls' ); ?></th><td><?php echo esc_html( number_format_i18n( $noai_count ) ); ?></td></tr>
						</tbody>
					</table>
				</div>
			</div>

			<!-- Tab 5: Help, Official Documentation & Partner Program -->
			<div class="maigl-tab-panel" id="maigl-panel-help">
				<div class="maigl-card">
					<h2><?php esc_html_e( 'Help, Official Documentation & Partner Program', 'magabrodev-ai-crawler-controls' ); ?></h2>
					<p><?php esc_html_e( 'Explore guides for llms.txt configuration, AI crawler controls, and the Magabrodev partner program:', 'magabrodev-ai-crawler-controls' ); ?></p>
					<div style="display:flex;gap:10px;flex-wrap:wrap;margin:14px 0;">
						<a href="https://en.docs.magabrodev.com/" target="_blank" rel="noopener noreferrer" class="button button-primary"><?php esc_html_e( 'Global Documentation (en.docs.magabrodev.com)', 'magabrodev-ai-crawler-controls' ); ?> &nearr;</a>
						<a href="https://magabrodev.com/patner" target="_blank" rel="noopener noreferrer" class="button"><?php esc_html_e( 'Partner / Affiliate / Reseller Program', 'magabrodev-ai-crawler-controls' ); ?> &nearr;</a>
					</div>
				</div>
			</div>
				</div>
			</div>
		</div>
		<?php
	}
}
