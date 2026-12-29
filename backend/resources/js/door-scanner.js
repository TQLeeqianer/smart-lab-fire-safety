// Reads a lab door's QR code inside the app. The live camera needs https; without it (or when the person says no) a
// photo of the code works too. Frames stay on the phone: only the text in the code is sent.
import { readPosition } from './my-safety-location.js';

const LONGEST_SIDE = 800;

export function fitWithin(width, height, longest = LONGEST_SIDE) {
    const scale = Math.min(1, longest / Math.max(width, height, 1));
    return [Math.max(1, Math.round(width * scale)), Math.max(1, Math.round(height * scale))];
}

const readCode = (jsQR, canvas, source, width, height, longest) => {
    const [w, h] = fitWithin(width, height, longest);
    canvas.width = w;
    canvas.height = h;
    const context = canvas.getContext('2d', { willReadFrequently: true });
    context.drawImage(source, 0, 0, w, h);
    return jsQR(context.getImageData(0, 0, w, h).data, w, h)?.data || null;
};

// [share of the photo around its middle, longest side in pixels]. The middle comes first: the person aims at one door,
// and with the next door's code also in the picture the reader mixes the corners of the two.
export const PHOTO_ATTEMPTS = [0.35, 0.6, 0.22, 1].flatMap((share) => [500, 700, 350, 1000].map((side) => [share, side]));

/** The middle of the photo, halved step by step: averaging removes the stripes a photo of a screen has. */
const middleOf = (canvas, image, share, side) => {
    let source = image;
    let width = image.naturalWidth * share;
    let height = image.naturalHeight * share;
    let [left, top] = [(image.naturalWidth - width) / 2, (image.naturalHeight - height) / 2];
    const [endWidth, endHeight] = fitWithin(width, height, side);
    while (width > endWidth * 2) {
        const half = document.createElement('canvas');
        half.width = Math.round(width / 2);
        half.height = Math.round(height / 2);
        half.getContext('2d').drawImage(source, left, top, width, height, 0, 0, half.width, half.height);
        [source, width, height, left, top] = [half, half.width, half.height, 0, 0];
    }
    canvas.width = endWidth;
    canvas.height = endHeight;
    const context = canvas.getContext('2d', { willReadFrequently: true });
    context.drawImage(source, left, top, width, height, 0, 0, endWidth, endHeight);
    return context.getImageData(0, 0, endWidth, endHeight);
};

/** The text of the code in a photo, or null. */
export const readPhoto = (jsQR, canvas, image) => {
    for (const [share, side] of PHOTO_ATTEMPTS) {
        const pixels = middleOf(canvas, image, share, side);
        const text = jsQR(pixels.data, pixels.width, pixels.height)?.data;
        if (text) return text;
    }
    return null;
};

export function initializeDoorScanner(Alpine) {
    Alpine.data('doorScanner', ($wire) => {
        // Kept out of Alpine's reactive state: a proxied MediaStream does not work as a video source.
        let stream = null;
        let timer = null;
        let position = null;
        let run = 0;
        const canvas = document.createElement('canvas');

        return {
            open: false,
            camera: false,
            blocked: false,
            unreadable: false,
            busy: false,
            async start() {
                const mine = ++run;
                Object.assign(this, { open: true, camera: false, blocked: false, unreadable: false });
                // A plain http address has no live camera: go straight to the photo, while this tap still allows it.
                if (! navigator.mediaDevices?.getUserMedia) {
                    this.blocked = true;
                    this.$refs.photo.click();
                    return;
                }
                try {
                    const found = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
                    if (mine !== run) {
                        found.getTracks().forEach((track) => track.stop());
                        return;
                    }
                    stream = found;
                    this.camera = true;
                    this.$refs.video.srcObject = stream;
                    await this.$refs.video.play();
                    // Asked for while the person lines up the code, so signing in does not wait for it.
                    position = readPosition();
                    const { default: jsQR } = await import('jsqr');
                    if (mine === run) this.look(jsQR, mine);
                } catch {
                    if (mine !== run) return;
                    this.release();
                    this.camera = false;
                    this.blocked = true;
                }
            },
            look(jsQR, mine) {
                if (mine !== run) return;
                const video = this.$refs.video;
                const text = video.videoWidth ? readCode(jsQR, canvas, video, video.videoWidth, video.videoHeight) : null;
                if (text) {
                    this.send(text);
                    return;
                }
                timer = setTimeout(() => this.look(jsQR, mine), 150);
            },
            async photo(event) {
                const file = event.target.files?.[0];
                event.target.value = '';
                if (!file) return;
                this.unreadable = false;
                const url = URL.createObjectURL(file);
                try {
                    const image = new Image();
                    image.src = url;
                    await image.decode();
                    const { default: jsQR } = await import('jsqr');
                    const text = readPhoto(jsQR, canvas, image);
                    if (text) await this.send(text);
                    else this.unreadable = true;
                } catch {
                    this.unreadable = true;
                } finally {
                    URL.revokeObjectURL(url);
                }
            },
            async send(text) {
                const where = position ?? readPosition();
                this.stop();
                this.busy = true;
                try {
                    const coords = await where;
                    await $wire.scan(text, coords?.latitude ?? null, coords?.longitude ?? null, coords ? Math.round(coords.accuracy) : null);
                } finally {
                    this.busy = false;
                }
            },
            release() {
                clearTimeout(timer);
                stream?.getTracks().forEach((track) => track.stop());
                stream = null;
                position = null;
            },
            stop() {
                run++;
                this.release();
                this.open = false;
                this.camera = false;
            },
            destroy() {
                this.stop();
            },
        };
    });
}
