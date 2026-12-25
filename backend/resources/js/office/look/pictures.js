/** A picture of every piece of furniture for the catalogue, without a ground: `node tools/office/pictures.mjs`. Never part of the product. */
import { Color, Mesh, PerspectiveCamera, PlaneGeometry, ShaderMaterial, Vector3 } from 'three';
import { openOffice } from '../engine.js';
import { FURNITURE } from '../plan.js';

const LARGE = [320, 240]; // as they are kept
const HALL = { width: 14, depth: 12 };
const MIDDLE = { x: 7, z: 6 };
const canvas = document.getElementById('office');
const office = openOffice(canvas, { light: 'light', motion: 'still', quality: 'high', onReady() { window.isReady = true; }, onTrouble(what) { window.trouble = what; } });
window.office = office;
office.setFigures([]);
const hall = (kind) => ({ id: `hall-${kind}`, version: 1, floors: [{ id: 'one', label: 'one', ...HALL, rooms: [{ id: 'room', label: 'room', kind: 'shared', x: 0, z: 0, w: HALL.width, d: HALL.depth, walls: { n: 'glass', e: 'glass', s: 'glass', w: 'glass' }, pieces: kind ? [{ id: 'it', kind, ...MIDDLE }] : [] }], pieces: [{ id: 'in', kind: 'entrance', x: 7, z: 11.9, turn: 180 }] }] });
office.setLayout(hall(null));

const { scene, renderer } = office.stage;
const paint = renderer.render.bind(renderer);
renderer.render = () => {}; // the office itself is never looked at here
const camera = new PerspectiveCamera(16, 4 / 3, 0.5, 80);
/** The soft dark where something touches the floor. */
const under = new Mesh(new PlaneGeometry(1, 1).rotateX(-Math.PI / 2), new ShaderMaterial({
    transparent: true, depthWrite: false, toneMapped: false,
    vertexShader: 'varying vec2 vAt; void main() { vAt = uv - 0.5; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }',
    fragmentShader: 'varying vec2 vAt; void main() { float a = smoothstep(0.5, 0.2, abs(vAt.x)) * smoothstep(0.5, 0.2, abs(vAt.y)); gl_FragColor = vec4(0.1, 0.06, 0.03, a * a * 0.3); }',
}));

/** From where a kind is known best. */
function eye(kind) {
    const f = FURNITURE[kind];
    if (f.h < 0.05) return { turn: 24, tilt: 52 };
    if (f.seats.length > 5) return { turn: 22, tilt: 34 };
    if (f.wall) return { turn: 20, tilt: 8 };
    return { turn: f.d < 0.2 ? 24 : 30, tilt: f.h > 1.4 ? 15 : 25 };
}

window.picture = async (kind) => {
    office.setLayout(hall(kind));
    office.stage.meeting('room', true); office.stage.work('it:1', true); // screens and lamps are on
    for (let n = 0; n < 3; n++) { office.stage.invalidate(); await new Promise((r) => requestAnimationFrame(r)); }
    office.pause();
    const f = FURNITURE[kind];
    const hidden = [];
    for (const it of scene.children) if (it.visible && !it.isLight && !it.isBatchedMesh) { it.visible = false; hidden.push(it); }
    const { background } = scene;
    const level = 0; // the lowest floor
    scene.background = null;
    renderer.setClearColor(new Color('#000'), 0);
    if (!f.wall && f.h > 0.05) {
        under.position.set(MIDDLE.x, level + 0.004, MIDDLE.z);
        under.scale.set(f.w + (f.seats.length > 1 ? 1.5 : 0.36), 1, f.d + (f.seats.length > 1 ? 1.5 : 0.36));
        scene.add(under);
    }
    const { turn, tilt } = eye(kind);
    const [a, b] = [(turn * Math.PI) / 180, (tilt * Math.PI) / 180];
    const at = new Vector3(MIDDLE.x, level + (f.wall ? 1.5 : f.h / 2), MIDDLE.z);
    const far = Math.max(f.w, f.d, f.h, 0.7) * 5.4 + 3;
    camera.position.set(at.x + Math.sin(a) * Math.cos(b) * far, at.y + Math.sin(b) * far, at.z + Math.cos(a) * Math.cos(b) * far);
    camera.lookAt(at);
    camera.updateMatrixWorld();
    renderer.shadowMap.needsUpdate = true;
    const { toneMappingExposure } = renderer;
    renderer.toneMappingExposure = toneMappingExposure * 1.22; // there is no light room around it
    const taken = () => { paint(scene, camera); pen.clearRect(0, 0, wide.width, wide.height); pen.drawImage(canvas, 0, 0); };
    const wide = document.createElement('canvas');
    [wide.width, wide.height] = [canvas.width, canvas.height];
    const pen = wide.getContext('2d', { willReadFrequently: true });
    const edge = () => {
        const { data } = pen.getImageData(0, 0, wide.width, wide.height);
        let [x1, y1, x2, y2] = [wide.width, wide.height, 0, 0];
        for (let y = 0; y < wide.height; y++) for (let x = 0; x < wide.width; x++) if (data[(y * wide.width + x) * 4 + 3] > 24) { x1 = Math.min(x1, x); x2 = Math.max(x2, x); y1 = Math.min(y1, y); y2 = Math.max(y2, y); }
        return [x1, y1, x2, y2];
    };
    // once from afar to see how large it is, then as near as it fits, with a little air, and as wide as all others are
    camera.clearViewOffset();
    taken();
    const [x1, y1, x2, y2] = edge();
    const large = Math.max((x2 - x1) / 0.92, ((y2 - y1) / 0.9) * (LARGE[0] / LARGE[1]));
    const [w, h] = [large, (large * LARGE[1]) / LARGE[0]];
    camera.setViewOffset(wide.width, wide.height, (x1 + x2 - w) / 2, (y1 + y2 - h) / 2, w, h);
    taken();
    renderer.toneMappingExposure = toneMappingExposure;
    for (const it of hidden) it.visible = true;
    scene.remove(under);
    scene.background = background;
    office.resume();
    let from = wide;
    let box = [0, 0, wide.width, wide.height];
    for (let to = 2; to >= 1; to /= 2) { // by halves, so that thin lines stay
        const next = document.createElement('canvas');
        [next.width, next.height] = LARGE.map((n) => n * to);
        const p = next.getContext('2d');
        p.imageSmoothingQuality = 'high';
        p.drawImage(from, ...box, 0, 0, next.width, next.height);
        [from, box] = [next, [0, 0, next.width, next.height]];
    }
    return from.toDataURL('image/png');
};
