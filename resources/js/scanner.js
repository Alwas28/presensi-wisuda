import { Html5Qrcode, Html5QrcodeSupportedFormats } from 'html5-qrcode';

const REQUEST_TIMEOUT_MS = 8000;
const RETRY_INTERVAL_MS = 5000;
const SAME_CODE_COOLDOWN_MS = 4000;

function uuid() {
    if (window.crypto?.randomUUID) {
        return window.crypto.randomUUID();
    }

    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0;
        return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
    });
}

let audioContext = null;

/**
 * Mobile browsers only allow sound after a user gesture, so the audio context
 * is created/resumed on the first tap and reused for every scan afterwards.
 */
function unlockAudio() {
    try {
        audioContext ??= new (window.AudioContext || window.webkitAudioContext)();

        if (audioContext.state === 'suspended') {
            audioContext.resume();
        }
    } catch {
        audioContext = null;
    }
}

function playTone(frequency, startOffset, duration, type = 'sine', volume = 0.35) {
    const start = audioContext.currentTime + startOffset;
    const osc = audioContext.createOscillator();
    const gain = audioContext.createGain();

    osc.type = type;
    osc.frequency.setValueAtTime(frequency, start);
    gain.gain.setValueAtTime(0.0001, start);
    gain.gain.exponentialRampToValueAtTime(volume, start + 0.02);
    gain.gain.exponentialRampToValueAtTime(0.0001, start + duration);

    osc.connect(gain);
    gain.connect(audioContext.destination);
    osc.start(start);
    osc.stop(start + duration + 0.05);
}

/**
 * @param {'success'|'warning'|'error'} kind
 */
function playSound(kind) {
    unlockAudio();

    if (audioContext) {
        try {
            if (kind === 'success') {
                // Rising three-note chime: clearly "OK" even in a noisy hall.
                playTone(784, 0, 0.18);
                playTone(1047, 0.14, 0.18);
                playTone(1319, 0.28, 0.35);
            } else if (kind === 'warning') {
                playTone(660, 0, 0.2, 'triangle');
                playTone(660, 0.28, 0.2, 'triangle');
            } else {
                playTone(220, 0, 0.25, 'square', 0.25);
                playTone(165, 0.3, 0.45, 'square', 0.25);
            }
        } catch {
            // Sound is optional.
        }
    }

    if (navigator.vibrate) {
        navigator.vibrate(kind === 'success' ? 120 : [150, 80, 150]);
    }
}

document.addEventListener('pointerdown', unlockAudio, { passive: true });

const RESULT_AUTO_CLOSE_SECONDS = 10;

class NetworkError extends Error {}

window.scannerApp = function (config) {
    const queueKey = `scanner-queue-${config.eventId}`;
    const gateKey = `scanner-gate-${config.eventId}`;

    return {
        gateId: localStorage.getItem(gateKey) ?? (config.gates[0]?.id ? String(config.gates[0].id) : ''),
        direction: 'in',
        cameraOn: false,
        cameraError: null,
        busy: false,
        online: navigator.onLine,
        result: null,
        selection: null,
        selectedIds: [],
        queue: JSON.parse(localStorage.getItem(queueKey) ?? '[]'),
        needsAction: [],
        history: [],
        manualQuery: '',
        manualResults: [],
        manualOpen: false,
        lastCode: null,
        lastCodeAt: 0,
        scanner: null,
        retryTimer: null,
        flushing: false,
        autoCloseSeconds: 0,
        autoCloseTimer: null,

        init() {
            this.$watch('gateId', (value) => localStorage.setItem(gateKey, value));
            window.addEventListener('online', () => { this.online = true; this.flushQueue(); });
            window.addEventListener('offline', () => { this.online = false; });
            this.retryTimer = setInterval(() => this.flushQueue(), RETRY_INTERVAL_MS);
            this.flushQueue();
        },

        destroy() {
            clearInterval(this.retryTimer);
            this.stopAutoClose();
            this.stopCamera();
        },

        get gateName() {
            return config.gates.find((gate) => String(gate.id) === String(this.gateId))?.name ?? 'Tanpa gate';
        },

        async startCamera() {
            unlockAudio();
            this.cameraError = null;

            if (!window.isSecureContext) {
                this.cameraError = 'Kamera hanya bisa dipakai lewat HTTPS (atau localhost). Gunakan pencarian manual atau buka aplikasi via HTTPS.';
                return;
            }

            try {
                this.scanner ??= new Html5Qrcode('qr-reader', { formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE], verbose: false });
                await this.scanner.start(
                    { facingMode: 'environment' },
                    { fps: 10, qrbox: (width, height) => { const size = Math.floor(Math.min(width, height) * 0.7); return { width: size, height: size }; } },
                    (text) => this.onDecoded(text),
                    () => {},
                );
                this.cameraOn = true;
            } catch (error) {
                this.cameraError = 'Kamera tidak dapat dibuka: ' + (error?.message ?? error) + '. Pastikan izin kamera diberikan.';
                this.cameraOn = false;
            }
        },

        async stopCamera() {
            if (this.scanner && this.cameraOn) {
                try { await this.scanner.stop(); } catch { /* already stopped */ }
            }
            this.cameraOn = false;
        },

        onDecoded(text) {
            const now = Date.now();

            if (this.busy || this.selection) {
                return;
            }

            if (text === this.lastCode && now - this.lastCodeAt < SAME_CODE_COOLDOWN_MS) {
                return;
            }

            this.lastCode = text;
            this.lastCodeAt = now;
            this.submit(text);
        },

        async submit(token, attendeeIds = null) {
            const payload = {
                event_id: config.eventId,
                gate_id: this.gateId || null,
                token,
                direction: this.direction,
                idempotency_key: uuid(),
                scanned_at: new Date().toISOString(),
            };

            if (attendeeIds !== null) {
                payload.attendee_ids = attendeeIds;
            }

            this.busy = true;

            try {
                const data = await this.post(payload);
                this.online = true;
                this.handleResult(data, token);
            } catch (error) {
                if (error instanceof NetworkError) {
                    this.online = false;
                    this.enqueue(payload);
                } else {
                    this.showResult({ status: 'error', label: 'Gagal', message: error.message });
                }
            } finally {
                this.busy = false;
            }
        },

        async post(payload) {
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), REQUEST_TIMEOUT_MS);
            let response;

            try {
                response = await fetch(config.scanUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': config.csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify(payload),
                    signal: controller.signal,
                });
            } catch {
                throw new NetworkError('Koneksi terputus');
            } finally {
                clearTimeout(timer);
            }

            if (response.status === 419 || response.status === 401) {
                throw new Error('Sesi login habis. Muat ulang halaman dan login kembali.');
            }

            if (response.status === 403) {
                throw new Error('Anda tidak ditugaskan pada event ini.');
            }

            if (response.status === 429) {
                throw new Error('Terlalu banyak scan dalam waktu singkat. Tunggu sebentar.');
            }

            if (response.status === 422) {
                const body = await response.json();
                throw new Error(Object.values(body.errors ?? {}).flat()[0] ?? body.message);
            }

            if (response.status >= 500) {
                throw new NetworkError('Server bermasalah');
            }

            return response.json();
        },

        handleResult(data, token) {
            if (data.status === 'select_attendees') {
                this.selection = { token, data };
                this.selectedIds = [...(data.eligible_ids ?? [])];
                this.result = null;
                playSound('warning');
                return;
            }

            this.showResult(data);
        },

        showResult(data) {
            this.result = data;
            this.selection = null;
            playSound(data.status === 'valid' ? 'success' : (data.status === 'queued' ? 'warning' : 'error'));

            if (data.status === 'valid') {
                this.startAutoClose();
            } else {
                this.stopAutoClose();
            }

            this.history.unshift({
                time: new Date().toLocaleTimeString('id-ID'),
                status: data.status,
                label: data.label,
                name: data.guest?.name ?? '',
                count: data.attendee_count ?? 0,
                direction: data.direction ?? this.direction,
            });
            this.history = this.history.slice(0, 20);
        },

        confirmSelection() {
            if (!this.selection || this.selectedIds.length === 0) {
                return;
            }

            const token = this.selection.token;
            const ids = this.selectedIds.map(Number);
            this.selection = null;
            this.submit(token, ids);
        },

        cancelSelection() {
            this.selection = null;
            this.lastCode = null;
        },

        toggleAttendee(id) {
            this.selectedIds = this.selectedIds.includes(id)
                ? this.selectedIds.filter((item) => item !== id)
                : [...this.selectedIds, id];
        },

        isEligible(id) {
            return (this.selection?.data.eligible_ids ?? []).includes(id);
        },

        dismissResult() {
            this.stopAutoClose();
            this.result = null;
            this.lastCode = null;
        },

        startAutoClose() {
            this.stopAutoClose();
            this.autoCloseSeconds = RESULT_AUTO_CLOSE_SECONDS;
            this.autoCloseTimer = setInterval(() => {
                this.autoCloseSeconds -= 1;

                if (this.autoCloseSeconds <= 0) {
                    this.dismissResult();
                }
            }, 1000);
        },

        stopAutoClose() {
            clearInterval(this.autoCloseTimer);
            this.autoCloseTimer = null;
            this.autoCloseSeconds = 0;
        },

        enqueue(payload) {
            if (this.queue.some((item) => item.token === payload.token && item.direction === payload.direction && !item.attendee_ids)) {
                this.showResult({ status: 'queued', label: 'Sudah dalam antrean', message: 'QR ini sudah tersimpan dan akan dikirim saat koneksi pulih.' });
                return;
            }

            this.queue.push(payload);
            this.persistQueue();
            this.showResult({
                status: 'queued',
                label: 'Tertunda — belum terverifikasi',
                message: 'Koneksi ke server terputus. Scan disimpan dan akan dikirim otomatis. Tahan tamu bila perlu verifikasi.',
            });
        },

        persistQueue() {
            localStorage.setItem(queueKey, JSON.stringify(this.queue));
        },

        async flushQueue() {
            if (this.queue.length === 0 || this.flushing) {
                return;
            }

            this.flushing = true;

            try {
                while (this.queue.length > 0) {
                    const item = this.queue[0];
                    let data;

                    try {
                        data = await this.post(item);
                    } catch (error) {
                        if (error instanceof NetworkError) {
                            this.online = false;
                            return;
                        }
                        data = { status: 'error', label: 'Gagal', message: error.message };
                    }

                    this.online = true;
                    this.queue.shift();
                    this.persistQueue();

                    if (data.status === 'select_attendees') {
                        this.needsAction.push({ token: item.token, direction: item.direction, name: data.guest?.name, data });
                    } else {
                        this.history.unshift({
                            time: new Date(item.scanned_at).toLocaleTimeString('id-ID') + ' (antrean)',
                            status: data.status,
                            label: data.label,
                            name: data.guest?.name ?? '',
                            count: data.attendee_count ?? 0,
                            direction: item.direction,
                        });
                        this.history = this.history.slice(0, 20);
                    }
                }
            } finally {
                this.flushing = false;
            }
        },

        resolveNeedsAction(index) {
            const item = this.needsAction.splice(index, 1)[0];
            this.direction = item.direction;
            this.selection = { token: item.token, data: item.data };
            this.selectedIds = [...(item.data.eligible_ids ?? [])];
        },

        async searchManual() {
            if (this.manualQuery.trim().length < 2) {
                this.manualResults = [];
                return;
            }

            try {
                const response = await fetch(`${config.searchUrl}?q=${encodeURIComponent(this.manualQuery.trim())}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                this.manualResults = (await response.json()).data ?? [];
            } catch {
                this.manualResults = [];
            }
        },

        pickManual(code) {
            this.manualOpen = false;
            this.manualQuery = '';
            this.manualResults = [];
            this.submit(code);
        },

        resultClasses() {
            const status = this.result?.status;

            if (status === 'valid') return 'bg-emerald-600';
            if (status === 'queued') return 'bg-amber-500';
            if (status === 'already_inside' || status === 'not_inside' || status === 'quota_exceeded') return 'bg-orange-600';
            return 'bg-rose-600';
        },
    };
};
