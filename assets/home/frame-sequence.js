/*
 * Draws a numbered image sequence on a canvas, one frame at a time, scaled to cover the canvas
 * (like CSS object-fit: cover). Used by the scroll-driven hero.
 *
 * Frames load coarse to fine (every 24th, then every 8th, 4th, 2nd, then all), so the whole film
 * can be scrubbed early at low temporal resolution; until a frame is ready, the nearest loaded
 * frame is shown instead.
 */
export function createFrameSequence(canvas, { count, urlFor, concurrency = 6 }) {
    const context = canvas.getContext('2d');
    const images = new Array(count).fill(null);
    const ready = new Uint8Array(count);
    let wanted = 0;
    let drawnIndex = -1;
    let started = false;

    function nearestReady(index) {
        if (ready[index]) {
            return index;
        }
        for (let distance = 1; distance < count; distance++) {
            if (index - distance >= 0 && ready[index - distance]) {
                return index - distance;
            }
            if (index + distance < count && ready[index + distance]) {
                return index + distance;
            }
        }

        return -1;
    }

    function draw() {
        const index = nearestReady(wanted);
        if (index < 0 || index === drawnIndex || canvas.width === 0) {
            return;
        }
        const image = images[index];
        const scale = Math.max(canvas.width / image.naturalWidth, canvas.height / image.naturalHeight);
        const width = image.naturalWidth * scale;
        const height = image.naturalHeight * scale;
        context.drawImage(image, (canvas.width - width) / 2, (canvas.height - height) / 2, width, height);
        drawnIndex = index;
    }

    function load(index) {
        const image = new Image();
        image.decoding = 'async';
        image.src = urlFor(index);
        images[index] = image;

        return image.decode().then(
            () => {
                ready[index] = 1;
                // A closer frame than the one on screen just arrived: show it.
                if (nearestReady(wanted) === index) {
                    draw();
                }
            },
            () => {
                images[index] = null;
            },
        );
    }

    function loadingOrder() {
        const order = [];
        const queued = new Uint8Array(count);
        for (const step of [24, 8, 4, 2, 1]) {
            for (let index = 0; index < count; index += step) {
                if (!queued[index]) {
                    queued[index] = 1;
                    order.push(index);
                }
            }
        }

        return order;
    }

    function resize() {
        const ratio = Math.min(window.devicePixelRatio || 1, 1.5);
        const width = Math.round(canvas.clientWidth * ratio);
        const height = Math.round(canvas.clientHeight * ratio);
        if (canvas.width !== width || canvas.height !== height) {
            canvas.width = width;
            canvas.height = height;
        }
        drawnIndex = -1;
        draw();
    }

    new ResizeObserver(resize).observe(canvas);

    return {
        /** Starts downloading the frames (idempotent). */
        start() {
            if (started) {
                return;
            }
            started = true;
            const queue = loadingOrder();
            const worker = async () => {
                while (queue.length > 0) {
                    await load(queue.shift());
                }
            };
            for (let i = 0; i < concurrency; i++) {
                worker();
            }
        },

        /** Shows frame `index` (0-based), or the nearest loaded one. */
        show(index) {
            wanted = Math.max(0, Math.min(count - 1, index));
            draw();
        },
    };
}
