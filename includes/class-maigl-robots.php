<?php
/**
 * Granular AI Bot robots.txt Controller for Magabrodev AI Crawler Controls.
 *
 * @package Magabro_AI_Guard_Lite
 */

defined( 'ABSPATH' ) || exit;

class MAIGL_Robots {

	/**
	 * Categorized list of popular AI crawlers.
	 *
	 * @return array
	 */
	public static function get_bots_catalog() {
		return array(
			'training' => array(
				'label' => __( 'AI Model Training Bots', 'magabrodev-ai-crawler-controls' ),
				'bots'  => array(
					'GPTBot'          => __( 'OpenAI GPT model training crawler', 'magabrodev-ai-crawler-controls' ),
					'Google-Extended' => __( 'Google Gemini / Vertex AI training crawler', 'magabrodev-ai-crawler-controls' ),
					'CCBot'           => __( 'Common Crawl dataset crawler', 'magabrodev-ai-crawler-controls' ),
					'Bytespider'      => __( 'ByteDance / TikTok aggressive AI scraper', 'magabrodev-ai-crawler-controls' ),
					'anthropic-ai'    => __( 'Anthropic legacy training crawler', 'magabrodev-ai-crawler-controls' ),
				),
			),
			'search'   => array(
				'label' => __( 'AI Search & Citation Bots (GEO Traffic)', 'magabrodev-ai-crawler-controls' ),
				'bots'  => array(
					'OAI-SearchBot'     => __( 'ChatGPT Search indexing & citation bot', 'magabrodev-ai-crawler-controls' ),
					'PerplexityBot'     => __( 'Perplexity AI search & citation bot', 'magabrodev-ai-crawler-controls' ),
					'ClaudeBot'         => __( 'Anthropic Claude search & retrieval bot', 'magabrodev-ai-crawler-controls' ),
					'Applebot-Extended' => __( 'Apple Intelligence & Siri search crawler', 'magabrodev-ai-crawler-controls' ),
				),
			),
		);
	}

	/**
	 * Option name for rolling 24-hour AI bot hit counter (autoload = no).
	 */
	const HITS_OPTION = 'maigl_bot_hits_24h';

	/**
	 * Initialize robots.txt filter and lightweight AI bot hit counter.
	 */
	public static function init() {
		add_filter( 'robots_txt', array( __CLASS__, 'filter_robots_txt' ), 999, 2 );
		add_action( 'init', array( __CLASS__, 'track_bot_hit' ), 1 );
	}

	/**
	 * Detect whether a User-Agent belongs to a known AI crawler.
	 *
	 * @param string $user_agent Sanitized User-Agent string.
	 * @return string Matched bot token or empty string.
	 */
	public static function detect_ai_bot( $user_agent ) {
		if ( '' === $user_agent ) {
			return '';
		}

		if ( preg_match( '/(GPTBot|OAI-SearchBot|Google-Extended|PerplexityBot|ClaudeBot|anthropic-ai|CCBot|Bytespider|Applebot-Extended|Meta-ExternalAgent|Amazonbot|DuckAssistBot)/i', $user_agent, $matches ) ) {
			return $matches[1];
		}

		return '';
	}

	/**
	 * Increment rolling 24-hour AI bot counter with zero impact on human visitors.
	 */
	public static function track_bot_hit() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 512 ) : '';
		if ( '' === self::detect_ai_bot( $user_agent ) ) {
			return;
		}

		$now     = time();
		$cutoff  = $now - DAY_IN_SECONDS;
		$bucket  = (int) ( floor( $now / HOUR_IN_SECONDS ) * HOUR_IN_SECONDS );
		$buckets = get_option( self::HITS_OPTION, array() );

		if ( ! is_array( $buckets ) ) {
			$buckets = array();
		}

		foreach ( $buckets as $ts => $count ) {
			if ( (int) $ts < $cutoff ) {
				unset( $buckets[ $ts ] );
			}
		}

		$buckets[ $bucket ] = isset( $buckets[ $bucket ] ) ? (int) $buckets[ $bucket ] + 1 : 1;
		update_option( self::HITS_OPTION, $buckets, false );
	}

	/**
	 * Get total AI bot requests detected in the last 24 hours.
	 *
	 * @return int
	 */
	public static function get_24h_hit_count() {
		$buckets = get_option( self::HITS_OPTION, array() );
		if ( ! is_array( $buckets ) || empty( $buckets ) ) {
			return 0;
		}

		$cutoff = time() - DAY_IN_SECONDS;
		$total  = 0;

		foreach ( $buckets as $ts => $count ) {
			if ( (int) $ts >= $cutoff ) {
				$total += (int) $count;
			}
		}

		return $total;
	}

	/**
	 * Append AI Bot Allow/Disallow directives to WordPress robots.txt output.
	 *
	 * @param string $output Existing robots.txt output.
	 * @param bool   $public Whether site is public.
	 * @return string
	 */
	public static function filter_robots_txt( $output, $public ) {
		if ( ! $public ) {
			return $output;
		}

		$settings    = maigl_get_settings();
		$rules       = isset( $settings['bot_rules'] ) && is_array( $settings['bot_rules'] ) ? $settings['bot_rules'] : array();
		$crawl_delay = isset( $settings['ai_crawl_delay'] ) ? absint( $settings['ai_crawl_delay'] ) : 0;
		$path_guard  = ! empty( $settings['ai_path_guard'] );
		$blocks      = array();

		foreach ( $rules as $bot => $mode ) {
			if ( 'allow' === $mode ) {
				$directives = array( "User-agent: {$bot}", 'Allow: /' );
				if ( $path_guard ) {
					$directives[] = 'Disallow: /*?s=';
					$directives[] = 'Disallow: /wp-json/';
					$directives[] = 'Disallow: /cart/';
					$directives[] = 'Disallow: /checkout/';
				}
				if ( $crawl_delay > 0 ) {
					$directives[] = 'Crawl-delay: ' . $crawl_delay;
				}
				$blocks[] = implode( "\n", $directives );
			} elseif ( 'disallow' === $mode ) {
				$blocks[] = "User-agent: {$bot}\nDisallow: /";
			}
		}

		if ( empty( $blocks ) ) {
			return $output;
		}

		return rtrim( $output ) . "\n\n# Magabrodev AI Crawler Controls\n" . implode( "\n\n", $blocks ) . "\n";
	}
}
