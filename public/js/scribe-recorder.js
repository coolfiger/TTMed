/* AI scribe: in-browser recording for the consultation assistant (Alpine component). */
window.scribeRecorder = function (maxMinutes) {
    let rec = null, stream = null, chunks = [], timer = null, file = null;
    return {
        state: 'idle', paused: false, seconds: 0, progress: 0, micError: '',
        clock() { const m = Math.floor(this.seconds / 60), s = this.seconds % 60; return m + ':' + String(s).padStart(2, '0'); },
        async start() {
            if (this.state !== 'idle') return;
            this.micError = '';
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.MediaRecorder) {
                this.micError = 'This browser cannot record audio. Cancel and use "Type or paste" instead.';
                return;
            }
            this.state = 'starting';
            try {
                stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
            } catch (e) {
                this.state = 'idle';
                this.micError = 'Microphone access was blocked. Allow it in the browser and try again.';
                return;
            }
            const type = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'].find(t => MediaRecorder.isTypeSupported(t)) || '';
            rec = new MediaRecorder(stream, type ? { mimeType: type, audioBitsPerSecond: 32000 } : { audioBitsPerSecond: 32000 });
            chunks = [];
            rec.ondataavailable = e => { if (e.data.size) chunks.push(e.data); };
            rec.start(5000);
            this.state = 'recording';
            timer = setInterval(() => {
                if (!this.paused) { this.seconds++; if (this.seconds >= maxMinutes * 60) this.stop(); }
            }, 1000);
        },
        togglePause() { if (!rec) return; this.paused ? rec.resume() : rec.pause(); this.paused = !this.paused; },
        release() { clearInterval(timer); if (stream) stream.getTracks().forEach(t => t.stop()); stream = null; },
        cancel() {
            if (rec && rec.state !== 'inactive') { rec.onstop = null; rec.stop(); }
            this.release(); chunks = []; file = null;
            this.$wire.discard();
        },
        stop() {
            if (!rec || rec.state === 'inactive') return;
            rec.onstop = () => {
                this.release();
                const blob = new Blob(chunks, { type: rec.mimeType || 'audio/webm' });
                chunks = [];
                const ext = blob.type.includes('mp4') ? 'm4a' : (blob.type.includes('ogg') ? 'ogg' : 'webm');
                file = new File([blob], 'consultation.' + ext, { type: blob.type });
                this.upload();
            };
            rec.stop();
        },
        upload() {
            if (!file) return;
            this.state = 'uploading'; this.progress = 0; this.micError = '';
            this.$wire.upload('audio', file,
                () => { file = null; this.$wire.submitAudio(this.seconds); },
                () => { this.state = 'upload-failed'; this.micError = 'Upload failed. Check your connection and retry.'; },
                e => { this.progress = e.detail.progress; });
        },
        destroy() { this.release(); },
    };
};
