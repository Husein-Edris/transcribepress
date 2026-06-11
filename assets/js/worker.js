/**
 * Web worker: runs the Whisper pipeline via transformers.js.
 *
 * Receives 16 kHz mono Float32Array audio from the main thread, posts back
 * progress events and the final { text, chunks } result. The model is
 * downloaded once per browser (HTTP-cached afterwards) and kept in memory
 * across files until the model selection changes.
 */
import { pipeline, env } from '../vendor/transformers.min.js';

// Only load models from the Hugging Face Hub — never from the WP server.
env.allowLocalModels = false;

const CHUNK_LENGTH_S = 30;
const STRIDE_LENGTH_S = 5;

let transcriber = null;
let loadedKey = '';

async function hasWebGPU() {
	if (!('gpu' in navigator)) {
		return false;
	}
	try {
		return !!(await navigator.gpu.requestAdapter());
	} catch {
		return false;
	}
}

function buildOptions(modelId, device) {
	if (device === 'webgpu') {
		return {
			device: 'webgpu',
			// fp32 encoder for broad GPU compatibility on small models; the
			// turbo model only ships an fp16-friendly encoder at usable sizes.
			dtype: {
				encoder_model: modelId.includes('large-v3-turbo') ? 'fp16' : 'fp32',
				decoder_model_merged: 'q4',
			},
		};
	}
	// q4: the q8 ONNX exports of these models fail to load in current
	// onnxruntime-web WASM sessions (missing DequantizeLinear scales).
	return { device: 'wasm', dtype: 'q4' };
}

async function loadModel(modelId) {
	const preferGPU = await hasWebGPU();
	const devices = preferGPU ? ['webgpu', 'wasm'] : ['wasm'];
	let lastError = null;

	for (const device of devices) {
		const key = `${modelId}|${device}`;
		if (transcriber && loadedKey === key) {
			return device;
		}
		try {
			if (transcriber) {
				await transcriber.dispose();
				transcriber = null;
			}
			transcriber = await pipeline('automatic-speech-recognition', modelId, {
				...buildOptions(modelId, device),
				progress_callback: (info) => {
					if (info.status === 'progress') {
						self.postMessage({
							type: 'download',
							file: info.file,
							progress: info.progress || 0,
							loaded: info.loaded || 0,
							total: info.total || 0,
						});
					}
				},
			});
			loadedKey = key;
			return device;
		} catch (error) {
			lastError = error;
			transcriber = null;
			loadedKey = '';
		}
	}

	throw lastError || new Error('Failed to load model');
}

function toSegments(chunks) {
	return (chunks || []).map((chunk) => ({
		start: chunk.timestamp ? chunk.timestamp[0] || 0 : 0,
		end: chunk.timestamp ? chunk.timestamp[1] || 0 : 0,
		text: (chunk.text || '').trim(),
	}));
}

self.addEventListener('message', async (event) => {
	const { type, id } = event.data;

	if (type !== 'transcribe') {
		return;
	}

	const { audio, modelId, language, isEnglishModel } = event.data;

	try {
		self.postMessage({ type: 'status', id, stage: 'loading' });
		const device = await loadModel(modelId);
		self.postMessage({ type: 'device', id, device });

		self.postMessage({ type: 'status', id, stage: 'transcribing' });
		const started = performance.now();

		const options = {
			chunk_length_s: CHUNK_LENGTH_S,
			stride_length_s: STRIDE_LENGTH_S,
			return_timestamps: true,
		};
		if (!isEnglishModel) {
			options.task = 'transcribe';
			if (language) {
				options.language = language;
			}
		}

		const result = await transcriber(audio, options);
		const processingTime = (performance.now() - started) / 1000;

		self.postMessage({
			type: 'done',
			id,
			result: {
				text: (result.text || '').trim(),
				segments: toSegments(result.chunks),
				processingTime,
				device,
			},
		});
	} catch (error) {
		self.postMessage({
			type: 'error',
			id,
			message: error && error.message ? error.message : String(error),
		});
	}
});

self.postMessage({ type: 'ready' });
