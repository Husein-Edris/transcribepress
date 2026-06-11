<?php
/**
 * Activation and schema management.
 *
 * @package TranscribePress
 */

defined( 'ABSPATH' ) || exit;

class TP_Install {

	const DB_VERSION_OPTION = 'transcribepress_db_version';

	/**
	 * Name of the transcriptions table (with prefix).
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'transcribepress_items';
	}

	/**
	 * Activation hook: create the table and defaults.
	 */
	public static function activate() {
		self::create_table();
		add_option( 'transcribepress_settings', self::default_settings() );
		update_option( self::DB_VERSION_OPTION, TRANSCRIBEPRESS_VERSION );
	}

	/**
	 * Run schema upgrade when the plugin was updated without re-activation.
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== TRANSCRIBEPRESS_VERSION ) {
			self::create_table();
			update_option( self::DB_VERSION_OPTION, TRANSCRIBEPRESS_VERSION );
		}
	}

	/**
	 * Default plugin settings.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'default_model'    => 'base',
			'default_language' => '', // Empty string = auto-detect.
			'save_history'     => true,
		);
	}

	/**
	 * Create or update the transcriptions table via dbDelta.
	 */
	private static function create_table() {
		global $wpdb;

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL,
			filename VARCHAR(255) NOT NULL,
			source_type VARCHAR(10) NOT NULL DEFAULT 'audio',
			file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
			duration FLOAT NOT NULL DEFAULT 0,
			language VARCHAR(16) NOT NULL DEFAULT '',
			model_used VARCHAR(32) NOT NULL DEFAULT '',
			processing_time FLOAT NOT NULL DEFAULT 0,
			content LONGTEXT NOT NULL,
			segments LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
