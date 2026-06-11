/**
 * Audio extraction + worker communication.
 *
 * Decoding uses the Web Audio API, which reads the audio track out of both
 * audio files and video containers (MP4/WebM/MOV) — this is what enables
 * video-to-transcript without uploading or bundling ffmpeg.
 */

const WHISPER_SAMPLE_RATE = 16000;

const VIDEO_EXTENSIONS = ['mp4', 'webm', 'mov', 'mkv', 'm4v'];

export function sourceTypeOf(file) {
	if (file.type.startsWith('video/')) {
		return 'video';
	}
	if (file.type.startsWith('audio/')) {
		return 'audio';
	}
	const ext = file.name.split('.').pop().toLowerCase();
	return VIDEO_EXTENSIONS.includes(ext) ? 'video' : 'audio';
}

/**
 * Decode a media file to 16 kHz mono Float32Array samples.
 *
 * @param {File} file Audio or video file.
 * @return {Promise<{samples: Float32Array, duration: number}>}
 */
export async function decodeToMono16k(file) {
	const arrayBuffer = await file.arrayBuffer();
	const context = new AudioContext({ sampleRate: WHISPER_SAMPLE_RATE });

	try {
		const buffer = await context.decodeAudioData(arrayBuffer).catch((error) => {
			const failure = new Error(error && error.message ? error.message : 'decodeAudioData failed');
			failure.isDecodeError = true;
			throw failure;
		});
		let samples;

		if (buffer.numberOfChannels > 1) {
			const left = buffer.getChannelData(0);
			const right = buffer.getChannelData(1);
			const scale = Math.SQRT2 / 2;
			samples = new Float32Array(left.length);
			for (let i = 0; i < left.length; i++) {
				samples[i] = scale * (left[i] + right[i]);
			}
		} else {
			// Copy so the data survives the context being closed.
			samples = new Float32Array(buffer.getChannelData(0));
		}

		return { samples, duration: buffer.duration };
	} finally {
		context.close();
	}
}

/**
 * Thin promise wrapper around the transcription worker. One worker instance
 * is reused for all files so the model stays warm between jobs.
 */
export class Transcriber {
	constructor(workerUrl, handlers = {}) {
		this.worker = new Worker(workerUrl, { type: 'module' });
		this.handlers = handlers;
		this.pending = new Map();
		this.nextId = 1;

		this.worker.addEventListener('message', (event) => this.onMessage(event.data));
		this.worker.addEventListener('error', (event) => {
			const message = event.message || 'Worker failed to start';
			for (const [, job] of this.pending) {
				job.reject(new Error(message));
			}
			this.pending.clear();
		});
	}

	onMessage(data) {
		if (data.type === 'ready') {
			return;
		}
		if (data.type === 'download' && this.handlers.onDownload) {
			this.handlers.onDownload(data);
			return;
		}
		if (data.type === 'device' && this.handlers.onDevice) {
			this.handlers.onDevice(data.device);
			return;
		}
		if (data.type === 'status' && this.handlers.onStatus) {
			this.handlers.onStatus(data);
			return;
		}

		const job = this.pending.get(data.id);
		if (!job) {
			return;
		}
		if (data.type === 'done') {
			this.pending.delete(data.id);
			job.resolve(data.result);
		} else if (data.type === 'error') {
			this.pending.delete(data.id);
			job.reject(new Error(data.message));
		}
	}

	/**
	 * @param {Float32Array} samples 16 kHz mono audio.
	 * @param {Object} options { modelId, language, isEnglishModel }
	 * @return {Promise<{text: string, segments: Array, processingTime: number, device: string}>}
	 */
	transcribe(samples, options) {
		const id = this.nextId++;
		return new Promise((resolve, reject) => {
			this.pending.set(id, { resolve, reject });
			this.worker.postMessage(
				{ type: 'transcribe', id, audio: samples, ...options },
				[samples.buffer]
			);
		});
	}
}
