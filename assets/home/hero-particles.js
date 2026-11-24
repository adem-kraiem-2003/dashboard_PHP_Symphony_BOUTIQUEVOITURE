/*
 * Optional Three.js layer over the hero video: fine dust drifting up through the light beams,
 * with a slight parallax that follows the pointer.
 *
 * Loaded with a dynamic import() only on desktop, with a fine pointer, WebGL available and no
 * reduced-motion or data-saver preference (see canRenderParticles() in hero.js). The hero is
 * complete without it.
 */
import {
    AdditiveBlending,
    BufferAttribute,
    BufferGeometry,
    CanvasTexture,
    Color,
    PerspectiveCamera,
    Points,
    PointsMaterial,
    Scene,
    SRGBColorSpace,
    Timer,
    WebGLRenderer,
} from 'three';

const COUNT = 360;
const BOUNDS = { x: 11, y: 6.5, z: 5 };
const RED_SHARE = 0.14;

export function mountParticles(host) {
    const renderer = new WebGLRenderer({ alpha: true, antialias: false, powerPreference: 'low-power' });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 1.5));
    renderer.setClearColor(0x000000, 0);

    const canvas = renderer.domElement;
    canvas.className = 'hero__particles';
    canvas.setAttribute('aria-hidden', 'true');
    host.appendChild(canvas);

    const scene = new Scene();
    const camera = new PerspectiveCamera(45, 1, 0.1, 40);
    camera.position.z = 14;

    const positions = new Float32Array(COUNT * 3);
    const colors = new Float32Array(COUNT * 3);
    const speeds = new Float32Array(COUNT);
    const white = new Color(0xf1f1ee);
    const red = new Color(0xd4232f);

    for (let i = 0; i < COUNT; i++) {
        positions[i * 3] = (Math.random() * 2 - 1) * BOUNDS.x;
        positions[i * 3 + 1] = (Math.random() * 2 - 1) * BOUNDS.y;
        positions[i * 3 + 2] = (Math.random() * 2 - 1) * BOUNDS.z;
        speeds[i] = 0.12 + Math.random() * 0.35;

        const tint = Math.random() < RED_SHARE ? red : white;
        const brightness = 0.35 + Math.random() * 0.65;
        colors[i * 3] = tint.r * brightness;
        colors[i * 3 + 1] = tint.g * brightness;
        colors[i * 3 + 2] = tint.b * brightness;
    }

    const geometry = new BufferGeometry();
    geometry.setAttribute('position', new BufferAttribute(positions, 3));
    geometry.setAttribute('color', new BufferAttribute(colors, 3));
    const positionAttribute = geometry.getAttribute('position');

    const material = new PointsMaterial({
        size: 0.11,
        map: createDotTexture(),
        vertexColors: true,
        transparent: true,
        opacity: 0.85,
        depthWrite: false,
        blending: AdditiveBlending,
        sizeAttenuation: true,
    });
    scene.add(new Points(geometry, material));

    const pointer = { x: 0, y: 0 };
    const onPointerMove = (event) => {
        const rect = host.getBoundingClientRect();
        pointer.x = ((event.clientX - rect.left) / rect.width) * 2 - 1;
        pointer.y = ((event.clientY - rect.top) / rect.height) * 2 - 1;
    };
    // The canvas ignores pointer events: listen on the hero section itself.
    const pointerTarget = host.parentElement ?? host;
    pointerTarget.addEventListener('pointermove', onPointerMove, { passive: true });

    const resize = () => {
        const { width, height } = host.getBoundingClientRect();
        if (width === 0 || height === 0) {
            return;
        }
        renderer.setSize(width, height, false);
        camera.aspect = width / height;
        camera.updateProjectionMatrix();
    };
    const resizeObserver = new ResizeObserver(resize);
    resizeObserver.observe(host);
    resize();

    const timer = new Timer();
    timer.connect(document);

    function renderFrame() {
        timer.update();
        const delta = Math.min(timer.getDelta(), 0.05);
        const elapsed = timer.getElapsed();

        for (let i = 0; i < COUNT; i++) {
            const y = i * 3 + 1;
            positions[y] += speeds[i] * delta;
            positions[i * 3] += Math.sin(elapsed * 0.3 + i) * 0.02 * delta;
            if (positions[y] > BOUNDS.y) {
                positions[y] = -BOUNDS.y;
            }
        }
        positionAttribute.needsUpdate = true;

        camera.position.x += (pointer.x * 0.9 - camera.position.x) * 0.04;
        camera.position.y += (-pointer.y * 0.5 - camera.position.y) * 0.04;
        camera.lookAt(0, 0, 0);

        renderer.render(scene, camera);
    }

    let running = false;

    return {
        canvas,
        start() {
            if (!running) {
                running = true;
                renderer.setAnimationLoop(renderFrame);
            }
        },
        stop() {
            running = false;
            renderer.setAnimationLoop(null);
        },
        destroy() {
            this.stop();
            resizeObserver.disconnect();
            pointerTarget.removeEventListener('pointermove', onPointerMove);
            timer.dispose();
            geometry.dispose();
            material.map?.dispose();
            material.dispose();
            renderer.dispose();
            canvas.remove();
        },
    };
}

function createDotTexture() {
    const size = 64;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d');
    const gradient = context.createRadialGradient(size / 2, size / 2, 0, size / 2, size / 2, size / 2);
    gradient.addColorStop(0, 'rgba(255, 255, 255, 1)');
    gradient.addColorStop(0.35, 'rgba(255, 255, 255, 0.45)');
    gradient.addColorStop(1, 'rgba(255, 255, 255, 0)');
    context.fillStyle = gradient;
    context.fillRect(0, 0, size, size);

    const texture = new CanvasTexture(canvas);
    texture.colorSpace = SRGBColorSpace;

    return texture;
}
