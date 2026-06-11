/**
 * TranscribePress admin app: tabs, file queue, results, history, settings.
 *
 * Security note: every piece of dynamic data is rendered with textContent /
 * createElement — never innerHTML — so stored transcripts can't inject markup.
 */
import { Transcriber, decodeToMono16k, sourceTypeOf } from './transcriber.js';
import { EXPORT_FORMATS, downloadExport } from './exports.js';

const config = JSON.parse(document.getElementById('tp-config').textContent);
const { restUrl, nonce, i18n } = config;

const el = (id) => document.getElementById(id);

/* ------------------------------------------------------------------ REST */

async function api(path, options = {}) {
	const response = await fetch(`${restUrl}${path}`, {
		...options,
		headers: {
			'Content-Type': 'application/json',
			'X-WP-Nonce': nonce,
			...(options.headers || {}),
		},
		credentials: 'same-origin',
	});
	const body = await response.json().catch(() => ({}));
	if (!response.ok) {
		throw new Error(body.message || `Request failed (${response.status})`);
	}
	return body;
}

/* ------------------------------------------------------------------ DOM helpers */

function node(tag, className, text) {
	const element = document.createElement(tag);
	if (className) {
		element.className = className;
	}
	if (text !== undefined) {
		element.textContent = text;
	}
	return element;
}

function button(label, className, onClick) {
	const btn = node('button', `button ${className || ''}`.trim(), label);
	btn.type = 'button';
	btn.addEventListener('click', onClick);
	return btn;
}

function formatDuration(seconds) {
	const total = Math.round(seconds || 0);
	const m = Math.floor(total / 60);
	const s = total % 60;
	return `${m}:${String(s).padStart(2, '0')}`;
}

function formatSize(bytes) {
	if (!bytes) {
		return '—';
	}
	const units = ['B', 'KB', 'MB', 'GB'];
	const index = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));
	return `${(bytes / 1024 ** index).toFixed(index ? 1 : 0)} ${units[index]}`;
}

/* ------------------------------------------------------------------ Tabs */

document.querySelectorAll('.tp-tabs .nav-tab').forEach((tab) => {
	tab.addEventListener('click', () => {
		document.querySelectorAll('.tp-tabs .nav-tab').forEach((t) => t.classList.remove('nav-tab-active'));
		tab.classList.add('nav-tab-active');
		document.querySelectorAll('.tp-tab-panel').forEach((panel) => {
			panel.hidden = panel.id !== `tp-tab-${tab.dataset.tab}`;
		});
		if (tab.dataset.tab === 'history') {
			history.load();
		}
	});
});

/* ------------------------------------------------------------------ Selectors */

function fillSelect(select, entries, selected) {
	if (!select) {
		return;
	}
	select.replaceChildren();
	for (const [value, label] of entries) {
		const option = node('option', '', label);
		option.value = value;
		option.selected = value === selected;
		select.appendChild(option);
	}
}

const modelEntries = Object.entries(config.models).map(([key, model]) => [key, model.label]);
const languageEntries = Object.entries(config.languages);

fillSelect(el('tp-model'), modelEntries, config.settings.default_model);
fillSelect(el('tp-language'), languageEntries, config.settings.default_language);
fillSelect(el('tp-setting-model'), modelEntries, config.settings.default_model);
fillSelect(el('tp-setting-language'), languageEntries, config.settings.default_language);

el('tp-save-history').checked = !!config.settings.save_history;
if (el('tp-setting-save')) {
	el('tp-setting-save').checked = !!config.settings.save_history;
}

/* ------------------------------------------------------------------ Transcription queue */

const deviceNotice = el('tp-device-notice');

const transcriber = new Transcriber(config.workerUrl, {
	onDownload(info) {
		queue.updateActiveProgress(info);
	},
	onDevice(device) {
		deviceNotice.hidden = false;
		deviceNotice.textContent = device === 'webgpu' ? i18n.webgpu : i18n.wasm;
		deviceNotice.classList.toggle('tp-device-gpu', device === 'webgpu');
	},
	onStatus(status) {
		queue.updateActiveStage(status.stage);
	},
});

const queue = {
	jobs: [],
	running: false,
	activeCard: null,

	add(files) {
		for (const file of files) {
			if (file.size > config.maxBytes) {
				continue;
			}
			const card = this.renderCard(file);
			this.jobs.push({ file, card });
		}
		this.run();
	},

	renderCard(file) {
		const card = node('div', 'tp-job');
		const head = node('div', 'tp-job-head');
		head.appendChild(node('span', 'tp-job-name', file.name));
		head.appendChild(node('span', 'tp-job-meta', `${sourceTypeOf(file)} · ${formatSize(file.size)}`));
		card.appendChild(head);

		const status = node('div', 'tp-job-status', 'Queued');
		card.appendChild(status);

		const bar = node('div', 'tp-progress');
		bar.appendChild(node('div', 'tp-progress-fill'));
		card.appendChild(bar);

		el('tp-queue').appendChild(card);
		return card;
	},

	setStatus(card, text, state) {
		card.querySelector('.tp-job-status').textContent = text;
		card.dataset.state = state || '';
	},

	setProgress(card, percent) {
		card.querySelector('.tp-progress-fill').style.width = `${Math.min(100, percent)}%`;
	},

	updateActiveProgress(info) {
		if (this.activeCard && info.total) {
			this.setStatus(this.activeCard, `${i18n.loadingModel} ${Math.round(info.progress)}%`, 'working');
			this.setProgress(this.activeCard, info.progress);
		}
	},

	updateActiveStage(stage) {
		if (!this.activeCard) {
			return;
		}
		if (stage === 'transcribing') {
			this.setStatus(this.activeCard, i18n.transcribing, 'working');
			this.setProgress(this.activeCard, 100);
			this.activeCard.querySelector('.tp-progress').classList.add('tp-progress-pulse');
		}
	},

	async run() {
		if (this.running) {
			return;
		}
		this.running = true;

		while (this.jobs.length) {
			const job = this.jobs.shift();
			this.activeCard = job.card;
			await this.process(job);
			this.activeCard = null;
		}

		this.running = false;
	},

	async process({ file, card }) {
		const modelKey = el('tp-model').value;
		const model = config.models[modelKey];
		const language = el('tp-language').value;

		try {
			this.setStatus(card, i18n.decoding, 'working');
			const { samples, duration } = await decodeToMono16k(file);

			this.setStatus(card, i18n.transcribing, 'working');
			const result = await transcriber.transcribe(samples, {
				modelId: model.hfId,
				language,
				isEnglishModel: model.hfId.endsWith('.en'),
			});

			card.remove();

			const item = {
				filename: file.name,
				source_type: sourceTypeOf(file),
				file_size: file.size,
				duration,
				language,
				model: modelKey,
				model_used: modelKey,
				processing_time: result.processingTime,
				content: result.text,
				segments: result.segments,
			};

			let savedNote = '';
			if (el('tp-save-history').checked) {
				try {
					const saved = await api('/items', { method: 'POST', body: JSON.stringify(item) });
					item.id = saved.id;
					savedNote = i18n.saved;
				} catch (error) {
					savedNote = `${i18n.saveFailed}: ${error.message}`;
				}
			}

			renderResult(item, savedNote);
		} catch (error) {
			this.setStatus(card, `${i18n.failed}: ${friendlyError(error)}`, 'error');
			this.setProgress(card, 0);
		}
	},
};

function friendlyError(error) {
	if (error && error.isDecodeError) {
		return i18n.unsupported;
	}
	return error && error.message ? error.message : String(error);
}

/* ------------------------------------------------------------------ Results */

function renderResult(item, savedNote) {
	const card = node('article', 'tp-result');

	const head = node('header', 'tp-result-head');
	head.appendChild(node('h3', 'tp-result-title', item.filename));
	const meta = [
		item.source_type,
		formatDuration(item.duration),
		item.model_used,
		`${(item.processing_time || 0).toFixed(1)}s`,
	].join(' · ');
	head.appendChild(node('span', 'tp-result-meta', meta));
	card.appendChild(head);

	const text = node('div', 'tp-result-text');
	text.textContent = item.content;
	card.appendChild(text);

	const actions = node('div', 'tp-result-actions');
	actions.appendChild(
		button('Copy', '', async (event) => {
			await navigator.clipboard.writeText(item.content);
			const target = event.currentTarget;
			const original = target.textContent;
			target.textContent = i18n.copied;
			setTimeout(() => {
				target.textContent = original;
			}, 1500);
		})
	);
	for (const format of Object.keys(EXPORT_FORMATS)) {
		actions.appendChild(button(format.toUpperCase(), '', () => downloadExport(item, format)));
	}
	if (savedNote) {
		actions.appendChild(node('span', 'tp-result-saved', savedNote));
	}
	card.appendChild(actions);

	el('tp-results').prepend(card);
}

/* ------------------------------------------------------------------ Dropzone */

const dropzone = el('tp-dropzone');
const fileInput = el('tp-file-input');
dropzone.querySelector('.tp-drop-text').textContent = i18n.dropHint;

dropzone.addEventListener('click', () => fileInput.click());
dropzone.addEventListener('keydown', (event) => {
	if (event.key === 'Enter' || event.key === ' ') {
		event.preventDefault();
		fileInput.click();
	}
});
fileInput.addEventListener('change', () => {
	queue.add([...fileInput.files]);
	fileInput.value = '';
});

['dragenter', 'dragover'].forEach((type) =>
	dropzone.addEventListener(type, (event) => {
		event.preventDefault();
		dropzone.classList.add('tp-dragover');
	})
);
['dragleave', 'drop'].forEach((type) =>
	dropzone.addEventListener(type, (event) => {
		event.preventDefault();
		dropzone.classList.remove('tp-dragover');
	})
);
dropzone.addEventListener('drop', (event) => {
	queue.add([...event.dataTransfer.files]);
});

/* ------------------------------------------------------------------ History */

const history = {
	page: 1,
	pages: 1,

	scope() {
		return el('tp-history-all') && el('tp-history-all').checked ? 'all' : 'mine';
	},

	async load() {
		const list = el('tp-history-list');
		list.replaceChildren(node('p', 'tp-muted', '…'));
		try {
			const data = await api(`/items?page=${this.page}&per_page=10&scope=${this.scope()}`);
			this.pages = Math.max(1, data.pages);
			el('tp-history-page').textContent = `${this.page} / ${this.pages}`;
			list.replaceChildren();
			if (!data.items.length) {
				list.appendChild(node('p', 'tp-muted', i18n.emptyHistory));
				return;
			}
			data.items.forEach((item) => list.appendChild(this.renderRow(item)));
		} catch (error) {
			list.replaceChildren(node('p', 'tp-error', error.message));
		}
	},

	renderRow(item) {
		const row = node('div', 'tp-history-item');

		const head = node('div', 'tp-history-head');
		head.appendChild(node('strong', '', item.filename));
		head.appendChild(
			node(
				'span',
				'tp-job-meta',
				`${item.source_type} · ${formatDuration(item.duration)} · ${item.model_used} · ${item.created_at}`
			)
		);
		row.appendChild(head);

		const excerpt = node('p', 'tp-history-excerpt');
		excerpt.textContent = item.content.length > 220 ? `${item.content.slice(0, 220)}…` : item.content;
		row.appendChild(excerpt);

		const actions = node('div', 'tp-result-actions');
		actions.appendChild(
			button('Copy', '', () => navigator.clipboard.writeText(item.content))
		);
		for (const format of Object.keys(EXPORT_FORMATS)) {
			actions.appendChild(
				button(format.toUpperCase(), '', async () => {
					// Fetch the full record (with segments) for timed formats.
					const full = format === 'srt' || format === 'vtt' ? await api(`/items/${item.id}`) : item;
					downloadExport(full, format);
				})
			);
		}
		actions.appendChild(
			button('Delete', 'tp-danger', async () => {
				if (!window.confirm(i18n.confirmDelete)) {
					return;
				}
				await api(`/items/${item.id}`, { method: 'DELETE' });
				this.load();
			})
		);
		row.appendChild(actions);

		return row;
	},
};

el('tp-history-refresh').addEventListener('click', () => history.load());
el('tp-history-prev').addEventListener('click', () => {
	if (history.page > 1) {
		history.page--;
		history.load();
	}
});
el('tp-history-next').addEventListener('click', () => {
	if (history.page < history.pages) {
		history.page++;
		history.load();
	}
});
el('tp-history-clear').addEventListener('click', async () => {
	if (!window.confirm(i18n.confirmClear)) {
		return;
	}
	const scope = history.scope();
	await api(`/items?scope=${scope}`, { method: 'DELETE' });
	history.page = 1;
	history.load();
});
if (el('tp-history-all')) {
	el('tp-history-all').addEventListener('change', () => {
		history.page = 1;
		history.load();
	});
}

/* ------------------------------------------------------------------ Settings */

if (el('tp-settings-save')) {
	el('tp-settings-save').addEventListener('click', async () => {
		const status = el('tp-settings-status');
		status.textContent = '…';
		try {
			const saved = await api('/settings', {
				method: 'POST',
				body: JSON.stringify({
					default_model: el('tp-setting-model').value,
					default_language: el('tp-setting-language').value,
					save_history: el('tp-setting-save').checked,
				}),
			});
			config.settings = saved;
			fillSelect(el('tp-model'), modelEntries, saved.default_model);
			fillSelect(el('tp-language'), languageEntries, saved.default_language);
			status.textContent = '✓';
			setTimeout(() => {
				status.textContent = '';
			}, 2000);
		} catch (error) {
			status.textContent = error.message;
		}
	});
}
