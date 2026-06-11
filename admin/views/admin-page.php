<?php
/**
 * Admin page markup. All dynamic rendering happens in assets/js/app.js.
 *
 * @package TranscribePress
 */

defined( 'ABSPATH' ) || exit;

$tp_config = TP_Admin::js_config();
?>
<div class="wrap tp-wrap">
	<h1 class="tp-title">
		<span class="dashicons dashicons-microphone"></span>
		<?php esc_html_e( 'TranscribePress', 'transcribepress' ); ?>
	</h1>
	<p class="tp-tagline">
		<?php esc_html_e( 'Audio & video to text — processed privately in your browser. Files are never uploaded.', 'transcribepress' ); ?>
	</p>

	<div id="tp-device-notice" class="tp-device-notice" hidden></div>

	<nav class="nav-tab-wrapper tp-tabs" aria-label="<?php esc_attr_e( 'TranscribePress sections', 'transcribepress' ); ?>">
		<button type="button" class="nav-tab nav-tab-active" data-tab="transcribe"><?php esc_html_e( 'Transcribe', 'transcribepress' ); ?></button>
		<button type="button" class="nav-tab" data-tab="history"><?php esc_html_e( 'History', 'transcribepress' ); ?></button>
		<?php if ( current_user_can( 'manage_options' ) ) : ?>
			<button type="button" class="nav-tab" data-tab="settings"><?php esc_html_e( 'Settings', 'transcribepress' ); ?></button>
		<?php endif; ?>
	</nav>

	<!-- Transcribe tab -->
	<section id="tp-tab-transcribe" class="tp-tab-panel">
		<div class="tp-toolbar">
			<label>
				<?php esc_html_e( 'Model', 'transcribepress' ); ?>
				<select id="tp-model"></select>
			</label>
			<label>
				<?php esc_html_e( 'Language', 'transcribepress' ); ?>
				<select id="tp-language"></select>
			</label>
			<label class="tp-check">
				<input type="checkbox" id="tp-save-history" checked />
				<?php esc_html_e( 'Save results to history', 'transcribepress' ); ?>
			</label>
		</div>

		<div id="tp-dropzone" class="tp-dropzone" tabindex="0" role="button"
			aria-label="<?php esc_attr_e( 'Upload audio or video files for transcription', 'transcribepress' ); ?>">
			<span class="dashicons dashicons-upload"></span>
			<p class="tp-drop-text"></p>
			<p class="tp-drop-sub"><?php esc_html_e( 'MP3 · WAV · M4A · OGG · OPUS · FLAC · MP4 · WebM · MOV', 'transcribepress' ); ?></p>
			<input type="file" id="tp-file-input" multiple hidden
				accept="audio/*,video/*,.opus,.m4a,.ogg,.mp3,.wav,.flac,.mp4,.webm,.mov,.mkv" />
		</div>

		<div id="tp-queue" class="tp-queue"></div>
		<div id="tp-results" class="tp-results"></div>
	</section>

	<!-- History tab -->
	<section id="tp-tab-history" class="tp-tab-panel" hidden>
		<div class="tp-toolbar tp-toolbar-history">
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<label class="tp-check">
					<input type="checkbox" id="tp-history-all" />
					<?php esc_html_e( 'Show all users', 'transcribepress' ); ?>
				</label>
			<?php endif; ?>
			<button type="button" class="button" id="tp-history-refresh"><?php esc_html_e( 'Refresh', 'transcribepress' ); ?></button>
			<button type="button" class="button tp-danger" id="tp-history-clear"><?php esc_html_e( 'Clear history', 'transcribepress' ); ?></button>
		</div>
		<div id="tp-history-list" class="tp-history-list"></div>
		<div class="tp-pagination">
			<button type="button" class="button" id="tp-history-prev">&larr;</button>
			<span id="tp-history-page"></span>
			<button type="button" class="button" id="tp-history-next">&rarr;</button>
		</div>
	</section>

	<?php if ( current_user_can( 'manage_options' ) ) : ?>
	<!-- Settings tab -->
	<section id="tp-tab-settings" class="tp-tab-panel" hidden>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="tp-setting-model"><?php esc_html_e( 'Default model', 'transcribepress' ); ?></label></th>
				<td>
					<select id="tp-setting-model"></select>
					<p class="description"><?php esc_html_e( 'Downloaded once by each browser on first use, then served from the local cache.', 'transcribepress' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tp-setting-language"><?php esc_html_e( 'Default language', 'transcribepress' ); ?></label></th>
				<td><select id="tp-setting-language"></select></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'History', 'transcribepress' ); ?></th>
				<td>
					<label class="tp-check">
						<input type="checkbox" id="tp-setting-save" />
						<?php esc_html_e( 'Save transcriptions to history by default', 'transcribepress' ); ?>
					</label>
				</td>
			</tr>
		</table>
		<p>
			<button type="button" class="button button-primary" id="tp-settings-save"><?php esc_html_e( 'Save settings', 'transcribepress' ); ?></button>
			<span id="tp-settings-status" role="status"></span>
		</p>
	</section>
	<?php endif; ?>
</div>

<script type="application/json" id="tp-config"><?php echo wp_json_encode( $tp_config, JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
