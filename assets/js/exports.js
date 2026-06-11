/**
 * Client-side export builders: TXT, JSON, SRT, VTT.
 * Files are generated in the browser from saved data — no server round-trip.
 */

function pad(num, size) {
	return String(num).padStart(size, '0');
}

function formatTimestamp(seconds, separator) {
	const total = Math.max(0, seconds || 0);
	const h = Math.floor(total / 3600);
	const m = Math.floor((total % 3600) / 60);
	const s = Math.floor(total % 60);
	const ms = Math.round((total - Math.floor(total)) * 1000);
	return `${pad(h, 2)}:${pad(m, 2)}:${pad(s, 2)}${separator}${pad(ms, 3)}`;
}

function segmentsOrFallback(item) {
	if (item.segments && item.segments.length) {
		return item.segments;
	}
	return [{ start: 0, end: item.duration || 0, text: item.content || item.text || '' }];
}

export function toTxt(item) {
	return item.content || item.text || '';
}

export function toJson(item) {
	return JSON.stringify(
		{
			filename: item.filename,
			language: item.language || 'auto',
			model: item.model_used || item.model,
			duration: item.duration,
			text: item.content || item.text || '',
			segments: item.segments || [],
		},
		null,
		2
	);
}

export function toSrt(item) {
	return segmentsOrFallback(item)
		.map(
			(seg, i) =>
				`${i + 1}\n${formatTimestamp(seg.start, ',')} --> ${formatTimestamp(seg.end, ',')}\n${seg.text.trim()}\n`
		)
		.join('\n');
}

export function toVtt(item) {
	const cues = segmentsOrFallback(item)
		.map(
			(seg) =>
				`${formatTimestamp(seg.start, '.')} --> ${formatTimestamp(seg.end, '.')}\n${seg.text.trim()}\n`
		)
		.join('\n');
	return `WEBVTT\n\n${cues}`;
}

export const EXPORT_FORMATS = {
	txt: { build: toTxt, mime: 'text/plain', ext: 'txt' },
	json: { build: toJson, mime: 'application/json', ext: 'json' },
	srt: { build: toSrt, mime: 'text/plain', ext: 'srt' },
	vtt: { build: toVtt, mime: 'text/vtt', ext: 'vtt' },
};

export function downloadExport(item, format) {
	const spec = EXPORT_FORMATS[format];
	if (!spec) {
		return;
	}
	const base = (item.filename || 'transcription').replace(/\.[^.]+$/, '');
	const blob = new Blob([spec.build(item)], { type: `${spec.mime};charset=utf-8` });
	const url = URL.createObjectURL(blob);
	const link = document.createElement('a');
	link.href = url;
	link.download = `${base}.${spec.ext}`;
	document.body.appendChild(link);
	link.click();
	link.remove();
	URL.revokeObjectURL(url);
}
