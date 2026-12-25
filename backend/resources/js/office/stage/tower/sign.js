/** The mark of the product in metal, and the name of the office beneath it as the page writes it: never cut off, in one line or in up to four. */
import { CanvasTexture, LinearFilter, LinearMipmapLinearFilter, Mesh, NoColorSpace, PlaneGeometry, ShaderMaterial } from 'three';
import { KIND, PART } from './shapes.js';

const ARABIC = /[\u0590-\u08ff\ufb1d-\ufefc]/;
export const readsLeft = (text) => ARABIC.test(text);

/** The words in lines, as large as the wall allows. `wide(text)`: how wide a text is at a size of 1. */
export function linesOf(text, wide, { width, height, most, leading = 1.22, lines = 4 }) {
    const words = text.trim().split(/\s+/).filter(Boolean);
    if (!words.length) return { lines: [], size: 0 };
    let best = null;
    const split = (from, left) => {
        if (left === 1) return [[words.slice(from).join(' ')]];
        const out = [];
        for (let to = from + 1; to <= words.length - left + 1; to++) for (const rest of split(to, left - 1)) out.push([words.slice(from, to).join(' '), ...rest]);
        return out;
    };
    for (let n = 1; n <= Math.min(lines, words.length); n++) {
        const ways = words.length > 14 ? [even(words, n)] : split(0, n);
        const row = ways.map((way) => ({ way, wide: Math.max(...way.map(wide)) })).reduce((a, b) => (b.wide < a.wide ? b : a));
        const size = Math.min(most, width / row.wide, height / (n * leading));
        if (!best || size > best.size * 1.12) best = { lines: row.way, size };
    }
    return best;
}
const even = (words, n) => Array.from({ length: n }, (_, k) => words.slice(Math.round((k * words.length) / n), Math.round(((k + 1) * words.length) / n)).join(' '));

/** The letter of the app's icon, `high` metres, its left foot at (0, 0): a stem and a ring. */
export const MARK = { stem: 18 / 88, ring: { x: 28.5 / 88, y: 60.5 / 88, out: 27.5 / 88, in: 12.5 / 88 }, wide: 56 / 88 };

/** Adds the mark to the body of the house: `at(x, y, o)` from the wall. */
export function addMark(b, high, at) {
    const how = { part: PART.blade, kind: KIND.trim };
    const [o1, o2] = [0.07, 0.07 + high * 0.09];
    b.box([0, 0, o1], [MARK.stem * high, high * 0.985, o2], { ...how, bare: ['back'] }, at);
    const { x, y, out, in: hole } = MARK.ring;
    const n = 48;
    for (let k = 0; k < n; k++) {
        const [a, e] = [(k / n) * Math.PI * 2, ((k + 1) / n) * Math.PI * 2];
        const p = (r, t, o) => at((x + Math.cos(t) * r) * high, (y + Math.sin(t) * r) * high, o);
        const look = (t, s) => { const [m, c] = [at(Math.cos(t) * s, Math.sin(t) * s, 0), at(0, 0, 0)]; return m.map((q, i) => q - c[i]); };
        const front = at(0, 0, 1).map((q, i) => q - at(0, 0, 0)[i]);
        b.quad([p(hole, a, o2 + 0.002), p(out, a, o2 + 0.002), p(out, e, o2 + 0.002), p(hole, e, o2 + 0.002)], [front], how);
        b.quad([p(out, a, o1), p(out, e, o1), p(out, e, o2), p(out, a, o2)], [look(a, 1), look(e, 1), look(e, 1), look(a, 1)], how);
        b.quad([p(hole, e, o1), p(hole, a, o1), p(hole, a, o2), p(hole, e, o2)], [look(e, -1), look(a, -1), look(a, -1), look(e, -1)], how);
    }
}

/** Where the mark and the name lie on the wall, in metres from the middle of the foot of the area. */
export function layOut(sign, left) {
    if (sign.flat) {
        const mark = { x: left ? sign.w - MARK.wide * sign.mark : 0, y: 0 };
        const beside = MARK.wide * sign.mark + 0.55;
        return { mark, name: { x: left ? 0 : beside, y: -0.05, w: sign.w - beside, h: sign.mark + 0.1, align: left ? 'right' : 'left' }, area: { x: -0.5, y: -0.75, w: sign.w + 1, h: sign.mark + 1.5 } };
    }
    const h = Math.min(3.4, sign.mark * 1.55);
    return { mark: { x: (sign.w - MARK.wide * sign.mark) / 2, y: 0 }, name: { x: 0, y: -0.42 - h, w: sign.w, h, align: 'center' }, area: { x: -0.5, y: -0.42 - h - 0.6, w: sign.w + 1, h: h + sign.mark + 1.5 } };
}

/** The letters and the glow of both on the stone: one small picture, drawn by the browser with the typeface of the page. */
export function createSign(uniforms) {
    const canvas = document.createElement('canvas');
    const texture = new CanvasTexture(canvas);
    Object.assign(texture, { colorSpace: NoColorSpace, minFilter: LinearMipmapLinearFilter, magFilter: LinearFilter, anisotropy: 4 });
    const look = new ShaderMaterial({
        toneMapped: false, transparent: true, depthWrite: false, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2,
        uniforms: { uSheet: { value: texture }, uLampTone: uniforms.uLampTone, uLamps: uniforms.uLamps, uNight: uniforms.uNight, uCut: uniforms.uCut, uGone: uniforms.uGone },
        vertexShader: 'varying vec2 vUv; varying float vY; void main() { vUv = uv; vec4 at = modelMatrix * vec4(position, 1.0); vY = at.y; gl_Position = projectionMatrix * viewMatrix * at; }',
        fragmentShader: `uniform sampler2D uSheet; uniform vec3 uLampTone; uniform float uLamps, uNight, uCut, uGone; varying vec2 vUv; varying float vY;
void main() {
    if (vY > uCut) discard;
    vec2 s = texture2D(uSheet, vUv).rg;
    vec2 e = vec2(dFdx(vUv.x), dFdy(vUv.y)) * 1.2;
    float relief = texture2D(uSheet, vUv + vec2(-e.x, e.y)).r - texture2D(uSheet, vUv + vec2(e.x, -e.y)).r;
    vec3 metal = mix(vec3(0.075, 0.045, 0.022), vec3(1.0, 0.80, 0.52), uNight) * (1.0 + relief * 0.5);
    float halo = s.g * mix(0.0, 0.5, uNight) * (1.0 - s.r);
    float a = max(s.r, halo);
    vec3 c = mix(uLampTone, metal, s.r / max(a, 1e-3) > 0.5 ? 1.0 : s.r);
    gl_FragColor = vec4(c, a * (1.0 - uGone));
    #include <colorspace_fragment>
}`,
    });
    const mesh = new Mesh(new PlaneGeometry(1, 1), look);
    mesh.frustumCulled = false; mesh.renderOrder = 1;
    let closed = false;

    function draw(sign, { name = '', font = 'system-ui, sans-serif' } = {}) {
        const left = readsLeft(name);
        const lay = layOut(sign, left);
        const scale = Math.min(160, 1024 / lay.area.w, 1024 / lay.area.h);
        canvas.width = Math.round(lay.area.w * scale); canvas.height = Math.round(lay.area.h * scale);
        const c = canvas.getContext('2d');
        c.fillStyle = '#000'; c.fillRect(0, 0, canvas.width, canvas.height);
        c.setTransform(scale, 0, 0, scale, -lay.area.x * scale, (lay.area.y + lay.area.h) * scale); // metres, y down from the foot of the mark
        c.direction = left ? 'rtl' : 'ltr';
        const face = (size) => `600 ${size}px ${font}`;
        const wide = (text) => { c.font = face(100); const m = c.measureText(text); return Math.max(m.width, (m.actualBoundingBoxLeft ?? 0) + (m.actualBoundingBoxRight ?? 0)) / 100; };
        const fit = linesOf(name, wide, { width: lay.name.w * 0.97, height: lay.name.h, most: sign.flat ? sign.mark * 0.62 : Math.min(0.95, sign.mark * 0.5), leading: left ? 1.42 : 1.2, lines: sign.flat ? 3 : 4 });
        const step = fit.size * (left ? 1.42 : 1.2);
        const [x0, y0] = [lay.name.x, -(lay.name.y + lay.name.h)];
        const above = sign.flat ? (lay.name.h - step * fit.lines.length) / 2 : 0;
        const write = (colour, blur) => {
            c.fillStyle = colour; c.shadowColor = colour; c.shadowBlur = blur * scale;
            // a font is set in whole hundreds and brought down: small sizes are rounded by some browsers
            c.textAlign = lay.name.align; c.textBaseline = 'alphabetic';
            fit.lines.forEach((line, n) => {
                c.save();
                c.translate(x0 + { center: lay.name.w / 2, left: 0, right: lay.name.w }[lay.name.align], y0 + above + step * (n + 0.5) + fit.size * 0.34);
                c.scale(fit.size / 100, fit.size / 100); c.font = face(100); c.fillText(line, 0, 0);
                c.restore();
            });
        };
        c.globalCompositeOperation = 'lighter';
        c.filter = 'none';
        // green: the glow of mark and name; red: the letters
        const mark = () => { const { mark: m } = lay; const h = sign.mark; c.fillRect(m.x, -m.y - h, MARK.stem * h, h); c.beginPath(); c.arc(m.x + MARK.ring.x * h, -m.y - MARK.ring.y * h, MARK.ring.out * h, 0, 7); c.fill(); };
        for (const blur of [0.1, 0.32]) { write('rgb(0,150,0)', blur); mark(); }
        c.shadowBlur = 0;
        c.globalCompositeOperation = 'source-over';
        const glow = c.getImageData(0, 0, canvas.width, canvas.height);
        c.save(); c.setTransform(1, 0, 0, 1, 0, 0); c.fillStyle = '#000'; c.fillRect(0, 0, canvas.width, canvas.height); c.restore();
        write('rgb(255,0,0)', 0);
        const crisp = c.getImageData(0, 0, canvas.width, canvas.height);
        for (let i = 0; i < crisp.data.length; i += 4) crisp.data[i + 1] = glow.data[i + 1];
        c.putImageData(crisp, 0, 0);
        texture.dispose(); texture.needsUpdate = true;
        mesh.scale.set(lay.area.w, lay.area.h, 1);
        mesh.position.set(sign.x + (sign.flat ? 0 : -sign.w / 2) + lay.area.x + lay.area.w / 2, sign.y + lay.area.y + lay.area.h / 2, sign.z + 0.012);
        return fit;
    }
    return {
        mesh,
        /** Draws the name at once, and once more when the typeface of the page has come. */
        write(sign, said, tell) {
            const fit = draw(sign, said);
            if (said?.font && said.name) document.fonts?.load(`600 40px ${said.font}`, said.name).then(() => { if (!closed) { draw(sign, said); tell?.(); } }, () => {});
            return fit;
        },
        close() { closed = true; mesh.geometry.dispose(); texture.dispose(); look.dispose(); },
    };
}
