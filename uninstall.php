<?php
/**
 * Uninstall routine for Magabrodev AI Crawler Controls.
 *
 * @package Magabro_AI_Guard_Lite
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'magabro_ai_guard_lite_settings' );
delete_option( 'maigl_bot_hits_24h' );

$maigl_upload_dir  = wp_upload_dir();
$maigl_static_file = ! empty( $maigl_upload_dir['basedir'] ) ? trailingslashit( $maigl_upload_dir['basedir'] ) . 'magabro-ai-guard/llms.txt' : '';
if ( '' !== $maigl_static_file && file_exists( $maigl_static_file ) && wp_is_writable( $maigl_static_file ) ) {
	wp_delete_file( $maigl_static_file );
}
