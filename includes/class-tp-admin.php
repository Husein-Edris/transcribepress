<?php
/**
 * Admin page and asset loading.
 *
 * @package TranscribePress
 */

defined( 'ABSPATH' ) || exit;

class TP_Admin {

	const PAGE_SLUG = 'transcribepress';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	public static function register_menu() {
		add_menu_page(
			__( 'TranscribePress', 'transcribepress' ),
			__( 'TranscribePress', 'transcribepress' ),
			transcribepress_capability(),
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-microphone',
			76
		);
	}

	/**
	 * Load assets only on the plugin page.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'transcribepress-admin',
			TRANSCRIBEPRESS_URL . 'assets/css/admin.css',
			array(),
			TRANSCRIBEPRESS_VERSION
		);

		wp_enqueue_script_module(
			'transcribepress-app',
			TRANSCRIBEPRESS_URL . 'assets/js/app.js',
			array(),
			TRANSCRIBEPRESS_VERSION
		);
	}

	/**
	 * Configuration passed to the JS app via a JSON script tag.
	 *
	 * @return array
	 */
	public static function js_config() {
		$models = array();
		foreach ( TP_Models::all() as $key => $model ) {
			$models[ $key ] = array(
				'hfId'     => $model['hf_id'],
				'label'    => $model['label'],
				'download' => $model['download'],
			);
		}

		$settings = wp_parse_args( get_option( 'transcribepress_settings', array() ), TP_Install::default_settings() );

		return array(
			'restUrl'    => esc_url_raw( rest_url( TP_Rest::NS ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'workerUrl'  => esc_url_raw( TRANSCRIBEPRESS_URL . 'assets/js/worker.js' ),
			'models'     => $models,
			'languages'  => TP_Models::languages(),
			'settings'   => $settings,
			'canManage'  => current_user_can( 'manage_options' ),
			'maxBytes'   => 2 * 1024 * 1024 * 1024, // 2 GB soft client-side cap; files are processed locally, never uploaded.
			'i18n'       => array(
				'dropHint'      => __( 'Drop audio or video files here, or click to browse', 'transcribepress' ),
				'unsupported'   => __( 'This file could not be decoded. Supported: common audio (MP3, WAV, M4A, OGG, OPUS, FLAC) and video (MP4, WebM, MOV) formats.', 'transcribepress' ),
				'loadingModel'  => __( 'Downloading model (first use only, cached afterwards)…', 'transcribepress' ),
				'transcribing'  => __( 'Transcribing…', 'transcribepress' ),
				'decoding'      => __( 'Extracting audio…', 'transcribepress' ),
				'done'          => __( 'Done', 'transcribepress' ),
				'failed'        => __( 'Failed', 'transcribepress' ),
				'saved'         => __( 'Saved to history', 'transcribepress' ),
				'saveFailed'    => __( 'Could not save to history', 'transcribepress' ),
				'copied'        => __( 'Copied!', 'transcribepress' ),
				'confirmDelete' => __( 'Delete this transcription?', 'transcribepress' ),
				'confirmClear'  => __( 'Delete ALL transcriptions in your history? This cannot be undone.', 'transcribepress' ),
				'emptyHistory'  => __( 'No transcriptions yet.', 'transcribepress' ),
				'webgpu'        => __( 'WebGPU acceleration active', 'transcribepress' ),
				'wasm'          => __( 'Running on CPU (WASM). For faster transcription use a WebGPU-capable browser such as Chrome or Edge.', 'transcribepress' ),
			),
		);
	}

	public static function render_page() {
		if ( ! current_user_can( transcribepress_capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'transcribepress' ) );
		}

		require TRANSCRIBEPRESS_PATH . 'admin/views/admin-page.php';
	}
}
