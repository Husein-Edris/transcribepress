<?php
/**
 * Uninstall: remove the transcriptions table and plugin options.
 *
 * @package TranscribePress
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$tp_table = $wpdb->prefix . 'transcribepress_items';
$wpdb->query( "DROP TABLE IF EXISTS {$tp_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL

delete_option( 'transcribepress_settings' );
delete_option( 'transcribepress_db_version' );
