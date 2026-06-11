=== TranscribePress ===
Contributors: edrishusein
Tags: transcription, whisper, audio, video, speech-to-text
Requires at least: 6.5
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Private, on-device audio & video transcription. Whisper AI runs in your browser — media files never leave your machine.

== Description ==

TranscribePress turns audio and video files into text directly inside wp-admin, using OpenAI's Whisper models running **in your browser** via transformers.js (WebGPU-accelerated where available, WASM otherwise).

Because everything runs client-side:

* **Private** — media files are never uploaded; only the resulting text is stored in WordPress (and even that is optional).
* **Fast** — no upload of multi-hundred-MB videos, no server CPU usage, GPU acceleration when the browser supports WebGPU.
* **No limits** — no PHP upload size limits, no server-side ffmpeg or Python required, works on any host.

= Features =

* Drag & drop multiple audio files (MP3, WAV, M4A, OGG, OPUS, FLAC)
* **Video to transcript** — the audio track of MP4 / WebM / MOV files is extracted in the browser
* Four Whisper models, from Tiny (fast) to Large v3 Turbo (best accuracy)
* Language auto-detection or manual selection
* Export as TXT, JSON, SRT or VTT — generated client-side
* Per-user transcription history with pagination (admins can view all users)
* Models download once per browser and are cached locally

= Privacy =

The plugin loads the Whisper model files from the Hugging Face Hub (huggingface.co) and the ONNX runtime from jsDelivr (cdn.jsdelivr.net) on first use; both are cached by the browser afterwards. Your media files and transcripts are never sent to either service.

== Installation ==

1. Upload the `transcribepress` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins menu.
3. Open **TranscribePress** in the admin menu and drop a file.

== Frequently Asked Questions ==

= Which browsers are supported? =

Any modern browser works (WASM mode). For GPU-accelerated transcription use a WebGPU-capable browser such as Chrome or Edge.

= Does this work for long recordings? =

Yes — audio is processed in 30-second chunks with overlap, so length is limited only by your machine's memory.

= Who can use it? =

Users with the `edit_posts` capability by default. Change it with the `transcribepress_capability` filter.

== Changelog ==

= 1.0.0 =
* Initial release: in-browser Whisper transcription, video support, history, exports.
