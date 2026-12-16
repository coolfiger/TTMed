{{-- Webcam / upload helper for patient photos. Used as x-data="photoCapture({ save: 'savePhoto' })".
     Uploads into the component's `photoUpload` property; when `save` is given, that method is then called. --}}
<script>
window.photoCapture = function (opts = {}) {
    return {
        open: false, stream: null, camError: '', captured: null, busy: false,
        async startCam() {
            this.camError = ''; this.captured = null;
            if (!window.isSecureContext || !navigator.mediaDevices) { this.camError = 'The camera only works over a secure (https) connection. Upload a photo instead.'; return; }
            try {
                this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
                this.$refs.video.srcObject = this.stream; await this.$refs.video.play();
            } catch (e) {
                this.stopCam();
                this.camError = e && e.name === 'NotAllowedError'
                    ? 'Camera access was blocked. Allow the camera for this site in the browser address bar, or upload a photo instead.'
                    : 'No camera was found on this computer. Upload a photo instead.';
            }
        },
        stopCam() { if (this.stream) { this.stream.getTracks().forEach(t => t.stop()); this.stream = null; } },
        capture() {
            const v = this.$refs.video, side = Math.min(v.videoWidth, v.videoHeight), c = document.createElement('canvas');
            c.width = c.height = Math.min(side, 1024);
            c.getContext('2d').drawImage(v, (v.videoWidth - side) / 2, (v.videoHeight - side) / 2, side, side, 0, 0, c.width, c.height);
            this.captured = c.toDataURL('image/jpeg', 0.9); this.stopCam();
        },
        usePhoto() {
            this.busy = true; this.camError = '';
            const fail = () => { this.busy = false; this.camError = 'The photo could not be uploaded. Please try again.'; };
            fetch(this.captured).then(r => r.blob()).then(b => {
                this.$wire.upload('photoUpload', new File([b], 'webcam.jpg', { type: 'image/jpeg' }), () => {
                    if (opts.save) { this.$wire[opts.save]().finally(() => this.busy = false); }
                    else { this.busy = false; this.captured = null; }
                }, fail);
            }).catch(fail);
        },
        close() { this.stopCam(); this.open = false; this.captured = null; this.camError = ''; this.busy = false; },
        destroy() { this.stopCam(); },
    };
};
</script>
