# TranscribePress — WordPress plugin

In-browser Whisper transcription (audio + video) for wp-admin. PHP backend is history/settings only — all ML runs client-side in `assets/js/worker.js` via the pinned `assets/vendor/transformers.min.js` (transformers.js v4.2.0; update by replacing that file from the npm dist — use `transformers.min.js`, NOT `transformers.web.min.js`, which has bare `onnxruntime-web` imports that fail outside a bundler).

- **Run/test locally:** symlinked into `~/Projects/cmsedrishuseincom/app/public/wp-content/plugins/transcribepress` — start the "cmsedrishuseincom" site in Local, open wp-admin → TranscribePress.
- **No build step.** Plain ES modules (`wp_enqueue_script_module`, WP 6.5+). PHP 7.4+.
- **Conventions:** classes `TP_*` in `includes/`, REST namespace `transcribepress/v1`, table `{prefix}transcribepress_items`, option `transcribepress_settings`. Validate every REST input against `TP_Models` whitelists; render JS output with `textContent` only (never innerHTML).
