<?php
/**
 * Whisper model catalog shared between PHP (validation) and JS (runtime).
 *
 * @package TranscribePress
 */

defined( 'ABSPATH' ) || exit;

class TP_Models {

	/**
	 * Available Whisper models. Keys are stored in the database; hf_id is the
	 * ONNX model the browser downloads (cached locally after first use).
	 *
	 * @return array
	 */
	public static function all() {
		return array(
			'tiny'           => array(
				'hf_id'    => 'onnx-community/whisper-tiny',
				'label'    => __( 'Tiny — fastest, lower accuracy (~50 MB)', 'transcribepress' ),
				'download' => '50 MB',
			),
			'base'           => array(
				'hf_id'    => 'onnx-community/whisper-base',
				'label'    => __( 'Base — fast, good accuracy (~80 MB)', 'transcribepress' ),
				'download' => '80 MB',
			),
			'small'          => array(
				'hf_id'    => 'onnx-community/whisper-small',
				'label'    => __( 'Small — balanced (~250 MB)', 'transcribepress' ),
				'download' => '250 MB',
			),
			'large-v3-turbo' => array(
				'hf_id'    => 'onnx-community/whisper-large-v3-turbo',
				'label'    => __( 'Large v3 Turbo — best accuracy (~600 MB, GPU recommended)', 'transcribepress' ),
				'download' => '600 MB',
			),
		);
	}

	/**
	 * Whether a model key is valid.
	 *
	 * @param string $key Model key.
	 * @return bool
	 */
	public static function is_valid( $key ) {
		return array_key_exists( $key, self::all() );
	}

	/**
	 * Languages offered in the UI. Empty key = auto-detect.
	 *
	 * @return array
	 */
	public static function languages() {
		return array(
			''   => __( 'Auto-detect', 'transcribepress' ),
			'en' => __( 'English', 'transcribepress' ),
			'de' => __( 'German', 'transcribepress' ),
			'fr' => __( 'French', 'transcribepress' ),
			'es' => __( 'Spanish', 'transcribepress' ),
			'it' => __( 'Italian', 'transcribepress' ),
			'pt' => __( 'Portuguese', 'transcribepress' ),
			'nl' => __( 'Dutch', 'transcribepress' ),
			'pl' => __( 'Polish', 'transcribepress' ),
			'tr' => __( 'Turkish', 'transcribepress' ),
			'ru' => __( 'Russian', 'transcribepress' ),
			'uk' => __( 'Ukrainian', 'transcribepress' ),
			'ar' => __( 'Arabic', 'transcribepress' ),
			'fa' => __( 'Persian', 'transcribepress' ),
			'hi' => __( 'Hindi', 'transcribepress' ),
			'zh' => __( 'Chinese', 'transcribepress' ),
			'ja' => __( 'Japanese', 'transcribepress' ),
			'ko' => __( 'Korean', 'transcribepress' ),
		);
	}

	/**
	 * Whether a language code is valid (empty = auto).
	 *
	 * @param string $code Language code.
	 * @return bool
	 */
	public static function is_valid_language( $code ) {
		return array_key_exists( $code, self::languages() );
	}
}
