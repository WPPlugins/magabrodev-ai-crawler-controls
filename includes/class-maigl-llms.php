<?php
/**
 * llms.txt Generator, Validator & Per-Post AI Visibility Meta Box for Magabrodev AI Crawler Controls.
 *
 * @package Magabro_AI_Guard_Lite
 */

defined( 'ABSPATH' ) || exit;

class MAIGL_LLMS {

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_var' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_dynamic_llms' ), 1 );
		add_action( 'send_headers', array( __CLASS__, 'maybe_send_x_robots_headers' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'maybe_output_noai_meta' ), 1 );
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 2 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition_post_status' ), 20, 3 );
		add_action( 'delete_post', array( __CLASS__, 'on_post_removed' ), 20, 1 );
		add_action( 'trashed_post', array( __CLASS__, 'on_post_removed' ), 20, 1 );
		add_action( 'untrashed_post', array( __CLASS__, 'on_post_removed' ), 20, 1 );

		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_box' ) );
			add_action( 'wp_ajax_maigl_regenerate_llms', array( __CLASS__, 'ajax_regenerate_llms' ) );
			add_action( 'wp_ajax_maigl_validate_llms', array( __CLASS__, 'ajax_validate_llms' ) );
		}
	}

	/**
	 * Register /llms.txt rewrite rule for dynamic fallback.
	 */
	public static function register_rewrite() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?maigl_llms=1', 'top' );
	}

	/**
	 * Register query var.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function register_query_var( $vars ) {
		$vars[] = 'maigl_llms';
		return $vars;
	}

	/**
	 * Serve /llms.txt if requested (from static cache in uploads when available, or dynamic fallback).
	 */
	public static function maybe_serve_dynamic_llms() {
		if ( ! get_query_var( 'maigl_llms' ) ) {
			return;
		}
		$settings = maigl_get_settings();
		if ( empty( $settings['llms_enabled'] ) ) {
			status_header( 404 );
			exit;
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );

		if ( ! empty( $settings['llms_static_file'] ) ) {
			$cached = get_transient( 'maigl_llms_cache' );
			if ( false !== $cached && is_string( $cached ) ) {
				echo $cached; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				exit;
			}
			$content = self::generate_content();
			set_transient( 'maigl_llms_cache', $content, DAY_IN_SECONDS );
			echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		echo self::generate_content(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Get the static cache file path inside wp_upload_dir().
	 *
	 * @return string
	 */
	public static function get_static_file_path() {
		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['error'] ) || empty( $upload_dir['basedir'] ) ) {
			return '';
		}
		return trailingslashit( $upload_dir['basedir'] ) . 'magabro-ai-guard/llms.txt';
	}

	/**
	 * Build llms.txt content according to llmstxt.org specification.
	 *
	 * @return string
	 */
	public static function generate_content() {
		$settings   = maigl_get_settings();
		$site_title = get_bloginfo( 'name' );
		$summary    = trim( (string) $settings['llms_summary'] );
		if ( '' === $summary ) {
			$summary = get_bloginfo( 'description' );
		}

		$lines   = array();
		$lines[] = '# ' . $site_title;
		if ( '' !== $summary ) {
			$lines[] = '';
			$lines[] = '> ' . $summary;
		}
		$license_note = isset( $settings['llms_license_note'] ) ? trim( (string) $settings['llms_license_note'] ) : '';
		if ( '' !== $license_note ) {
			$lines[] = '';
			$lines[] = 'Content Policy: ' . $license_note;
		}

		$post_types = ! empty( $settings['llms_post_types'] ) && is_array( $settings['llms_post_types'] )
			? $settings['llms_post_types']
			: array( 'post', 'page' );
		$max_items  = max( 10, min( 500, absint( $settings['llms_max_items'] ) ) );

		foreach ( $post_types as $pt ) {
			$pt_obj = get_post_type_object( $pt );
			if ( ! $pt_obj || ! $pt_obj->public ) {
				continue;
			}

			$posts = get_posts(
				array(
					'post_type'      => $pt,
					'post_status'    => 'publish',
					'has_password'   => false,
					'posts_per_page' => $max_items,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'no_found_rows'  => true,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'meta_query'     => array(
						'relation' => 'OR',
						array(
							'key'     => '_maigl_exclude_llms',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_maigl_exclude_llms',
							'value'   => '1',
							'compare' => '!=',
						),
					),
				)
			);

			if ( empty( $posts ) ) {
				continue;
			}

			$lines[] = '';
			if ( 'post' === $pt && ! empty( $settings['llms_group_by_category'] ) ) {
				$grouped = array();
				foreach ( $posts as $post ) {
					$cats  = get_the_category( $post->ID );
					$cname = ( ! empty( $cats ) && isset( $cats[0]->name ) ) ? $cats[0]->name : __( 'Uncategorized', 'magabrodev-ai-crawler-controls' );
					$grouped[ $cname ][] = $post;
				}
				foreach ( $grouped as $cat_name => $cat_posts ) {
					$lines[] = '## ' . $cat_name;
					foreach ( $cat_posts as $post ) {
						$excerpt = has_excerpt( $post->ID ) ? get_the_excerpt( $post->ID ) : wp_trim_words( wp_strip_all_tags( $post->post_content ), 24, '...' );
						$excerpt = trim( preg_replace( '/\s+/', ' ', $excerpt ) );
						$entry   = sprintf( '- [%s](%s)', get_the_title( $post->ID ), get_permalink( $post->ID ) );
						if ( '' !== $excerpt ) {
							$entry .= ': ' . $excerpt;
						}
						$lines[] = $entry;
					}
					$lines[] = '';
				}
			} else {
				if ( 'post' === $pt && ! empty( $settings['llms_sticky_first'] ) ) {
					$sticky = get_option( 'sticky_posts', array() );
					if ( is_array( $sticky ) && ! empty( $sticky ) ) {
						usort(
							$posts,
							static function ( $a, $b ) use ( $sticky ) {
								$a_s = in_array( (int) $a->ID, $sticky, true ) ? 1 : 0;
								$b_s = in_array( (int) $b->ID, $sticky, true ) ? 1 : 0;
								return $b_s <=> $a_s;
							}
						);
					}
				}
				$lines[] = '## ' . $pt_obj->labels->name;
				foreach ( $posts as $post ) {
					$excerpt = has_excerpt( $post->ID ) ? get_the_excerpt( $post->ID ) : wp_trim_words( wp_strip_all_tags( $post->post_content ), 24, '...' );
					$excerpt = trim( preg_replace( '/\s+/', ' ', $excerpt ) );
					$entry   = sprintf( '- [%s](%s)', get_the_title( $post->ID ), get_permalink( $post->ID ) );
					if ( '' !== $excerpt ) {
						$entry .= ': ' . $excerpt;
					}
					$lines[] = $entry;
				}
			}
		}

		$content = implode( "\n", $lines ) . "\n";
		return (string) apply_filters( 'maigl_llms_content', $content, $settings );
	}

	/**
	 * Cache llms.txt content in WordPress transient (and remove any legacy static file).
	 *
	 * @return bool
	 */
	public static function write_static_file() {
		$settings = maigl_get_settings();
		$legacy   = self::get_static_file_path();
		if ( '' !== $legacy && file_exists( $legacy ) && wp_is_writable( $legacy ) ) {
			wp_delete_file( $legacy );
		}

		if ( empty( $settings['llms_enabled'] ) || empty( $settings['llms_static_file'] ) ) {
			delete_transient( 'maigl_llms_cache' );
			return false;
		}

		return set_transient( 'maigl_llms_cache', self::generate_content(), DAY_IN_SECONDS );
	}

	/**
	 * Invalidate/regenerate llms.txt cache when a post changes visibility or status.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Old post status.
	 * @param WP_Post $post       Post object.
	 */
	public static function on_transition_post_status( $new_status, $old_status, $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		if ( 'publish' === $new_status || 'publish' === $old_status ) {
			delete_transient( 'maigl_llms_cache' );
			self::write_static_file();
		}
	}

	/**
	 * Invalidate/regenerate llms.txt cache when a post is trashed, untrashed, or deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_post_removed( $post_id ) {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		delete_transient( 'maigl_llms_cache' );
		self::write_static_file();
	}

	/**
	 * Save meta box values and regenerate llms.txt cache on post save.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function on_save_post( $post_id, $post ) {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( isset( $_POST['maigl_meta_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['maigl_meta_nonce'] ) ), 'maigl_save_post_meta' ) ) {
			if ( current_user_can( 'edit_post', $post_id ) ) {
				update_post_meta( $post_id, '_maigl_exclude_llms', ! empty( $_POST['maigl_exclude_llms'] ) ? '1' : '0' );
				update_post_meta( $post_id, '_maigl_noai_meta', ! empty( $_POST['maigl_noai_meta'] ) ? '1' : '0' );
			}
		}

		$settings = maigl_get_settings();
		$pts      = ! empty( $settings['llms_post_types'] ) && is_array( $settings['llms_post_types'] ) ? $settings['llms_post_types'] : array( 'post', 'page' );
		if ( in_array( $post->post_type, $pts, true ) ) {
			delete_transient( 'maigl_llms_cache' );
			self::write_static_file();
		}
	}

	/**
	 * Check whether the current request is a WooCommerce transactional page (cart/checkout/account).
	 *
	 * @return bool
	 */
	public static function is_wc_transactional_page() {
		return ( function_exists( 'is_cart' ) && is_cart() )
			|| ( function_exists( 'is_checkout' ) && is_checkout() )
			|| ( function_exists( 'is_account_page' ) && is_account_page() );
	}

	/**
	 * Send non-destructive HTTP X-Robots-Tag: noai, noimageai header when enabled.
	 * Uses replace=false so existing SEO plugin headers (e.g. Magabro SEO) are preserved.
	 */
	public static function maybe_send_x_robots_headers() {
		if ( headers_sent() ) {
			return;
		}
		$settings = maigl_get_settings();
		$send     = false;
		if ( is_feed() && ! empty( $settings['x_robots_feeds'] ) ) {
			$send = true;
		} elseif ( is_attachment() && ! empty( $settings['x_robots_attachments'] ) ) {
			$send = true;
		} elseif ( ! empty( $settings['wc_shield_transactional'] ) && self::is_wc_transactional_page() ) {
			$send = true;
		} elseif ( is_singular() && '1' === get_post_meta( get_queried_object_id(), '_maigl_noai_meta', true ) ) {
			$send = true;
		}
		if ( $send ) {
			header( 'X-Robots-Tag: noai, noimageai', false );
		}
	}

	/**
	 * Output <meta name="robots" content="noai, noimageai"> on excluded singular posts or WC transactional pages.
	 */
	public static function maybe_output_noai_meta() {
		$settings = maigl_get_settings();
		if ( ! empty( $settings['wc_shield_transactional'] ) && self::is_wc_transactional_page() ) {
			echo '<meta name="robots" content="noai, noimageai" />' . "\n";
			return;
		}
		if ( ! is_singular() ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( '1' === get_post_meta( $post_id, '_maigl_noai_meta', true ) ) {
			echo '<meta name="robots" content="noai, noimageai" />' . "\n";
		}
	}

	/**
	 * Register Per-Post AI Visibility Meta Box.
	 */
	public static function register_meta_box() {
		$post_types = get_post_types( array( 'public' => true ), 'names' );
		foreach ( $post_types as $pt ) {
			add_meta_box(
				'maigl_ai_visibility_box',
				__( 'Magabro AI Guard — Visibility', 'magabrodev-ai-crawler-controls' ),
				array( __CLASS__, 'render_meta_box' ),
				$pt,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render Meta Box.
	 *
	 * @param WP_Post $post Post object.
	 */
	public static function render_meta_box( $post ) {
		wp_nonce_field( 'maigl_save_post_meta', 'maigl_meta_nonce' );
		$exclude_llms = '1' === get_post_meta( $post->ID, '_maigl_exclude_llms', true );
		$noai_meta    = '1' === get_post_meta( $post->ID, '_maigl_noai_meta', true );
		?>
		<p>
			<label>
				<input type="checkbox" name="maigl_exclude_llms" value="1" <?php checked( $exclude_llms ); ?> />
				<?php esc_html_e( 'Exclude from /llms.txt', 'magabrodev-ai-crawler-controls' ); ?>
			</label>
		</p>
		<p>
			<label>
				<input type="checkbox" name="maigl_noai_meta" value="1" <?php checked( $noai_meta ); ?> />
				<?php esc_html_e( 'Add noai, noimageai meta tag', 'magabrodev-ai-crawler-controls' ); ?>
			</label>
		</p>
		<?php
	}

	/**
	 * AJAX handler: Regenerate static llms.txt.
	 */
	public static function ajax_regenerate_llms() {
		check_ajax_referer( 'maigl_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'magabrodev-ai-crawler-controls' ) ), 403 );
		}

		$ok = self::write_static_file();
		wp_send_json_success(
			array(
				'content' => self::generate_content(),
				'message' => $ok
					? __( 'Static /llms.txt regenerated successfully.', 'magabrodev-ai-crawler-controls' )
					: __( 'Preview updated (dynamic /llms.txt active; root directory not writable for static file).', 'magabrodev-ai-crawler-controls' ),
			)
		);
	}

	/**
	 * AJAX handler: Validate public HTTP 200 OK access to /llms.txt.
	 */
	public static function ajax_validate_llms() {
		check_ajax_referer( 'maigl_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'magabrodev-ai-crawler-controls' ) ), 403 );
		}

		$url      = home_url( '/llms.txt' );
		$response = wp_remote_get( $url, array( 'timeout' => 10 ) );

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ) );
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$len  = strlen( $body );

		if ( 200 === $code && '' !== trim( $body ) ) {
			wp_send_json_success(
				array(
					'message' => sprintf(
						/* translators: 1: URL, 2: byte size */
						__( 'Valid! %1$s returned HTTP 200 OK (%2$d bytes).', 'magabrodev-ai-crawler-controls' ),
						$url,
						$len
					),
				)
			);
		}

		wp_send_json_error(
			array(
				'message' => sprintf(
					/* translators: 1: URL, 2: HTTP status code */
					__( 'Validation failed: %1$s returned HTTP %2$d.', 'magabrodev-ai-crawler-controls' ),
					$url,
					$code
				),
			)
		);
	}
}
