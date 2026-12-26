// The web "My safety" page reads the browser's location for "I am safe", so the server can check the person is
// out of the building, and sends it every half minute while the alarm runs.
export const readPosition = () => new Promise((resolve) => {
    if (!('geolocation' in navigator)) {
        resolve(null);
        return;
    }
    navigator.geolocation.getCurrentPosition(
        (position) => resolve(position.coords),
        () => resolve(null),
        { enableHighAccuracy: true, timeout: 8000, maximumAge: 15000 },
    );
});

export function initializeMySafetyLocation(Alpine) {
    Alpine.data('mySafetyLocation', ($wire, active) => ({
        busy: false,
        timer: null,
        init() {
            if (active) {
                this.report();
                this.timer = setInterval(() => this.report(), 30000);
            }
        },
        destroy() {
            clearInterval(this.timer);
        },
        async report() {
            const coords = await readPosition();
            if (coords) {
                $wire.report(coords.latitude, coords.longitude, Math.round(coords.accuracy));
            }
        },
        async safe(demo) {
            this.busy = true;
            const coords = demo ? null : await readPosition();
            try {
                await $wire.safe(coords?.latitude ?? null, coords?.longitude ?? null, coords ? Math.round(coords.accuracy) : null, demo);
            } finally {
                this.busy = false;
            }
        },
    }));
}
