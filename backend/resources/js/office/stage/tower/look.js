/**
 * How the house looks: its stone, metal, wood, glass and leaves, the street, and the sky with a town that is nowhere. All of it is
 * reckoned from where a point lies; no picture is loaded. Colours go through a curve of their own here, so that the
 * outside stays as it is whatever is done to the light of the rooms.
 */
import { BufferAttribute, BufferGeometry, Color, DoubleSide, InstancedBufferAttribute, InstancedMesh, Matrix4, Mesh, PlaneGeometry, Quaternion, ShaderMaterial, SphereGeometry, Vector3, Vector4 } from 'three';
import { GROUND, MOST, OUT, roundOf } from './house.js';
import { STOREY } from '../../plan.js';
import { sunAt } from '../light.js';

const FROM = [-0.62, 1.25, 0.5]; // where the light comes from while no hour is told
const tone = (code) => new Color(code);
export const STONE = { warm: '#d6c1a8', grey: '#aeaba6', white: '#ded9cf' };
export const WOOD = { walnut: '#86604a', oak: '#bd9263' };
/** The band of the slabs, and the metal of posts and frames. */
export const METAL = { brass: ['#241e1a', '#7d6340'], teal: ['#17282b', '#2f4d4b'], navy: ['#141d2e', '#3c485f'] };

/** Day and evening outside. `top`, `mid`, `edge`: the sky from above to the horizon. */
export const HOURS = {
    light: { top: '#6fb2d6', mid: '#b3dae6', edge: '#eaf4f3', town: '#a9c4cc', sun: '#fff1dc', strong: 1.34, ambient: '#c4d6e0', bounce: '#8d8a80', lamp: '#ffd9a4', lamps: 0.6, street: '#a9aca6', night: 0 },
    dark: { top: '#04141d', mid: '#0c3140', edge: '#2f6470', town: '#0b2129', sun: '#8fc0cc', strong: 0.1, ambient: '#2b4b57', bounce: '#1b1d1f', lamp: '#ffc27a', lamps: 1.6, street: '#1b272c', night: 1 },
};
/** What the ends of the day are: the low sun of the morning and of the late afternoon, the last light of the evening and the deep night. */
const ENDS = {
    morning: { top: '#84b6d2', mid: '#cfe0e1', edge: '#ffeed8', town: '#c3c6c2', sun: '#ffe0b4', ambient: '#c3cfd8' },
    late: { top: '#7ba6c6', mid: '#dccfc4', edge: '#ffd9b2', town: '#c5b0a4', sun: '#ffc98c', ambient: '#bdc4cf' },
    dusk: { top: '#0b2434', mid: '#1d4a58', edge: '#c98a62', town: '#16303a', ambient: '#37535f' },
    night: { top: '#020d14', mid: '#07222d', edge: '#1d4550', town: '#08191f', ambient: '#213d48' },
};
const between = (n, from, to) => Math.min(1, Math.max(0, (n - from) / (to - from)));

/** The sky, the sun and the lamps at an hour of the office within the light that was chosen; without an hour it is the middle of the day, or the evening. */
export function skyAt(name, hour = null) {
    const base = HOURS[name] ?? HOURS.light;
    if (hour === null) return base;
    // by day the hours of the night count as the nearer end of the day; in the evening the last light lasts until nine
    const [end, part] = base.night ? (hour >= 12 && hour < 21 ? ['dusk', 1 - between(hour, 18.5, 21)] : ['night', hour >= 21 ? between(hour, 21, 23) : 1 - between(hour, 4, 6.5)])
        : hour < 12 ? ['morning', 1 - between(hour, 6.5, 10)] : ['late', between(hour, 14.5, 17.5)];
    const other = ENDS[end];
    return { ...base, ...Object.fromEntries(Object.keys(other).map((key) => [key, `#${new Color(base[key]).lerp(new Color(other[key]), part).getHexString()}`])) };
}

const COMMON = /* glsl */`
uniform vec3 uTop, uMid, uEdge, uTown, uSun, uAmbient, uBounce, uLampTone, uStreet;
uniform vec3 uFrom;
uniform vec4 uBox; // width, depth, radius, floors
uniform vec4 uPlans[${MOST}];
uniform sampler2D uRooms;
uniform float uNight, uLamps, uHover;
uniform vec3 uPlace; // where this house stands; only on the table of the group is it not the origin
uniform float uModel, uChosen;
uniform vec3 uStone; uniform vec4 uCore; // x1, x2, front, top
float hash(vec2 p) { vec3 q = fract(vec3(p.xyx) * 0.1031); q += dot(q, q.yzx + 33.33); return fract((q.x + q.y) * q.z); }
float noise(vec2 p) { vec2 i = floor(p), f = fract(p); f = f * f * (3.0 - 2.0 * f); return mix(mix(hash(i), hash(i + vec2(1, 0)), f.x), mix(hash(i + vec2(0, 1)), hash(i + vec2(1, 1)), f.x), f.y); }
float fbm(vec2 p) { float a = 0.0, w = 0.5; for (int i = 0; i < 4; i++) { a += w * noise(p); p = p * 2.03 + 17.1; w *= 0.5; } return a; }
float beyond(vec2 p) { vec2 d = abs(p - uBox.xy * 0.5) - uBox.xy * 0.5 + uBox.z; return length(max(d, 0.0)) + min(max(d.x, d.y), 0.0) - uBox.z; }
/** How brightly a room is lit, 0 to 1, by the floor and the place. */
float litAt(float k, vec2 p) { vec4 q = uPlans[int(clamp(k, 0.0, uBox.w - 1.0) + 0.5)]; return texture2D(uRooms, (clamp(p, vec2(0.2), uBox.xy - 0.2) - q.xy) * q.zw).r; }
vec3 skyOf(vec3 d) {
    float h = max(d.y, 0.0);
    vec3 c = mix(uEdge, uMid, smoothstep(0.0, 0.2, h));
    c = mix(c, uTop, smoothstep(0.12, 0.75, h));
    // the last light lies on one side of the evening, the sun on one side of the day
    float side = max(0.0, dot(normalize(d.xz + 1e-5), normalize(vec2(-0.8, -0.6))));
    c += mix(vec3(0.05, 0.035, 0.01), vec3(0.17, 0.085, 0.035), uNight) * pow(side, 3.0) * exp(-h * 9.0);
    float sun_ = max(0.0, dot(d, uFrom));
    c += uSun * (1.0 - uNight) * (0.10 * pow(sun_, 6.0) + 0.22 * pow(sun_, 60.0));
    return c;
}
/** Where the street ends and the town begins: the light of its lamps lies in the haze. */
vec3 farOff(float up) { return mix(uEdge, uTown, 0.72) + vec3(0.075, 0.042, 0.018) * uNight * exp(-max(0.0, up) * 26.0); }
/** One side of the house as a mirror in the street shows it, its lit floors between dark bands. goes: the way along it, along: how much of it is met there. */
vec4 sideIn(vec3 at, float t, vec2 goes, float along) {
    if (along < 0.005) return vec4(0.0);
    float storey_ = (at.y + 0.42) / ${STOREY.toFixed(2)};
    float k = floor(storey_);
    float in_ = fract(storey_) * ${STOREY.toFixed(2)};
    float soft = 0.16 + t * 0.03;
    float band = smoothstep(0.42 - soft, 0.42 + soft, in_) * smoothstep(${STOREY.toFixed(2)} + soft * 0.5, ${STOREY.toFixed(2)} - soft, in_);
    band *= 1.0 - 0.5 * smoothstep(0.62, 0.95, abs(fract(dot(at.xz, goes) / 1.55) - 0.5) * 2.0) * exp(-t * 0.03);
    float fade = 0.04 + t * 0.012; // no edge of it is sharp on a stone that is not quite even
    float body = smoothstep(-0.12, 0.0, storey_) * smoothstep(uBox.w + fade, uBox.w - fade * 2.0, storey_);
    float wide_ = 0.6 + t * 0.09;
    vec2 q_ = vec2(at.x, at.z) - goes.yx * 1.8;
    float light_ = 0.0; for (int i = -2; i <= 2; i++) light_ += litAt(k, clamp(q_ + goes * float(i) * wide_, vec2(1.2), uBox.xy - 1.2)) * 0.2;
    return vec4(mix(uTop * 0.3, uLampTone * light_ * 0.5, band), along * body);
}
/** What the house shows to a mirror in the street: the stone, the front, and beside it the right side, one going over into the next. rgb and how much of it. */
vec4 houseIn(vec3 p, vec3 r) {
    vec4 stone = vec4(0.0), front = vec4(0.0), side = vec4(0.0);
    if (r.z < -1e-3) { // the blade of stone stands before the front
        float t = (uCore.z - p.z) / r.z; vec3 at = p + r * t;
        float s = 0.15 + t * 0.03;
        float a = t > 0.0 ? smoothstep(uCore.x - s, uCore.x + s, at.x) * smoothstep(uCore.y + s, uCore.y - s, at.x) * smoothstep(uCore.w + s, uCore.w - s, at.y) : 0.0;
        float up = max(0.0, at.y + 1.0);
        stone = vec4(uStone * (uAmbient * 0.6 + uLampTone * uLamps * (0.8 * exp(-up / 1.8) + 0.55 * exp(-up / 6.5))), a);
        t = (uBox.y + 0.6 - p.z) / r.z; at = p + r * t; s = 0.5 + t * 0.09; // the further away, the softer it ends
        front = sideIn(at, t, vec2(1.0, 0.0), t > 0.0 ? smoothstep(-s, s, at.x) * smoothstep(uBox.x + s, uBox.x - s - (r.x > 0.0 ? 2.4 : 0.0), at.x) : 0.0);
    }
    if (r.x < -1e-3) { float t = (uBox.x + 0.6 - p.x) / r.x; vec3 at = p + r * t; float s = 0.5 + t * 0.09; side = sideIn(at, t, vec2(0.0, 1.0), t > 0.0 ? smoothstep(-s, s + 3.0, at.z) * smoothstep(uBox.y + s, uBox.y - s, at.z) : 0.0); }
    vec4 all = vec4(side.rgb * side.a, side.a);
    for (int i = 0; i < 2; i++) { vec4 over = i == 0 ? front : stone; all = vec4(over.rgb * over.a, over.a) + all * (1.0 - over.a); }
    return vec4(all.rgb / max(all.a, 1e-3), all.a);
}
vec3 toned(vec3 c) { float p = max(c.r, max(c.g, c.b)); if (p > 0.7) { float n = 1.0 - 0.09 / (p - 0.4); c *= n / p; c = mix(c, vec3(n), 1.0 - 1.0 / (0.12 * (p - n) + 1.0)); } return c; }
`;

/** What moves on the way in: the front of the chosen floor, the floors above it, the garden. */
const MOVES = /* glsl */`
uniform float uInto, uFront, uRise, uGone, uCut;
attribute float _part; attribute vec3 _goes;
vec3 moved(vec3 p) {
    if (_part > uInto + 0.5) p.y += uRise;
    else if (_part > uInto - 0.5) p += _goes * uFront;
    else if (_part < -0.5 && _part > -1.5) p.y = min(p.y, uCut);
    else if (_part < -1.5 && _part > -2.5) p += _goes * uGone;
    return p;
}`;

const BODY = /* glsl */`
uniform vec3 uWood, uBand, uTrim;
uniform sampler2D uMapAll;
uniform vec4 uBoards[${MOST}];
varying vec3 vAt, vN; varying vec2 vUv; varying float vKind, vPart;
void main() {
    int kind = int(vKind + 0.5);
    vec3 n = normalize(vN);
    vec3 look = normalize(vAt + uPlace - cameraPosition);
    float grazing = pow(1.0 - max(0.0, dot(n, -look)), 4.0);
    float out_ = beyond(vAt.xz);
    vec3 lamp = uLampTone * uLamps;
    vec3 soft = mix(lamp, vec3(dot(lamp, vec3(0.4))), 0.34); // on wood the light is less yellow than the lamp
    vec3 base = vec3(0.5), glow = vec3(0.0), shine = vec3(0.0);
    float open_ = 1.0; // how much of the sky it sees
    float sunny = 1.0;
    float c_ = 0.0;
    float hovered = 1.0 - min(1.0, abs(vPart - uHover) * 4.0);
    if (kind == 0) { // travertine in large plates, cut along its bed
        vec2 p = abs(n.y) > 0.5 ? vAt.xz : vec2(abs(n.x) > 0.5 ? vAt.z : vAt.x, vAt.y);
        vec2 plate = vec2(p.x / 2.58, p.y / 1.18); plate.x += step(1.0, mod(floor(plate.y), 2.0)) * 0.5;
        vec2 cell = floor(plate), in_ = fract(plate) * vec2(2.58, 1.18);
        float one = hash(cell);
        float bed = fbm(vec2(p.x * 0.55 + one * 40.0, p.y * 7.0 + one * 9.0));
        float pore = smoothstep(0.62, 0.8, noise(vec2(p.x * 9.0, p.y * 60.0)) * (0.5 + bed));
        base = uStone * (0.74 + 0.46 * bed + (one - 0.5) * 0.09) * (1.0 - 0.14 * pore);
        float joint = min(min(in_.x, 2.58 - in_.x), min(in_.y, 1.18 - in_.y));
        float fine = max(fwidth(p.x), fwidth(p.y));
        base *= mix(1.0, 0.7, (1.0 - smoothstep(0.007, 0.007 + fine * 1.4, joint)) * clamp(0.02 / fine, 0.0, 1.0));
        if (vPart < -0.5) {
            // washed from below by lamps in the ground, and by a line of light under its cap
            float up = vAt.y - ${GROUND.toFixed(2)};
            float beam = 0.5 + 0.5 * cos((p.x - uCore.x) * 6.2831853 / 1.29);
            float foot = (1.5 * exp(-up / 1.3) + 0.8 * exp(-up / 6.0)) * mix(0.55 + 0.9 * beam * beam, 1.0, smoothstep(0.6, 6.0, up)) * smoothstep(-0.05, 0.3, up);
            float head = exp(-(uCore.w - vAt.y) / 1.6) * 0.42;
            glow = base * lamp * (foot * 0.95 + head) * mix(0.35, 1.0, step(0.5, abs(n.z) + step(0.5, n.x)) );
        } else glow = base * lamp * (0.62 + 0.3 * exp(-abs(vAt.y - 2.8) * 0.8));
        shine = skyOf(reflect(look, n)) * grazing * 0.12;
    } else if (kind == 1 || kind == 2) {
        base = kind == 1 ? uBand : vPart < -0.5 ? mix(vec3(0.33, 0.20, 0.08), vec3(0.66, 0.49, 0.28), uNight) : uTrim;
        vec3 r = reflect(look, n);
        vec3 seen_ = skyOf(vec3(r.x, abs(r.y) * 0.6 + 0.05, r.z));
        float brushed = 0.92 + 0.16 * noise(vec2(vUv.x * 0.6, vUv.y * 40.0));
        shine = seen_ * base * (kind == 1 ? 1.1 : 1.25) * brushed + seen_ * grazing * 0.4;
        // warm from the rooms behind it
        float k = clamp(vPart, 0.0, uBox.w - 1.0);
        if (vPart > -0.5) glow = base * lamp * litAt(k, vAt.xz - n.xz * 1.6) * (kind == 2 ? 0.5 : 0.08);
        if (kind == 2 && vPart < -0.5) glow = base * uLampTone * mix(0.06, 1.75, uNight) * (abs(n.z) > 0.5 ? 0.82 + 0.3 * noise(vec2(vAt.x * 1.3, vAt.y * 38.0)) : 0.5);
        if (kind == 1) glow += uLampTone * hovered * 0.1;
        base *= 0.35;
    } else if (kind == 3) {
        base = vec3(0.0);
        glow = uLampTone * mix(1.05, 1.5, uNight) * (vPart < -0.5 ? 0.62 : 0.9 + hovered * 0.9);
    } else if (kind == 4 || kind == 6) { // the soffit of wood, which goes on inside; within, plaster with its lamps
        float in_ = -out_;
        bool inside_ = kind == 6;
        float k = vPart - 1.0;
        float level = inside_ || out_ < 0.9 ? litAt(k, vAt.xz) : 0.6;
        if (out_ > 0.0 && !inside_) level = mix(litAt(k, vAt.xz), 0.65, smoothstep(0.3, 1.6, out_));
        float wooden = inside_ ? smoothstep(1.3, 1.28, in_) : 1.0;
        vec2 p = abs(vAt.x - uBox.x * 0.5) / uBox.x > abs(vAt.z - uBox.y * 0.5) / uBox.y ? vAt.xz : vAt.zx; // slats run along the front
        float slat = p.x / 0.115;
        float gap = smoothstep(0.0, 0.1, abs(fract(slat) - 0.5) - 0.08);
        float far_ = clamp(0.05 / max(1e-4, fwidth(p.x)), 0.0, 1.0);
        vec3 wood = uWood * (0.72 + 0.5 * fbm(vec2(p.y * 0.7, floor(slat) * 3.7)) + 0.12 * (hash(vec2(floor(slat), 3.0)) - 0.5)) * mix(0.78, mix(0.28, 1.0, gap), far_);
        base = mix(vec3(0.82, 0.79, 0.74), wood, wooden);
        float cove = inside_ ? smoothstep(0.035, 0.0, abs(in_ - 1.36)) : 0.0;
        float coveGlow = inside_ ? exp(-abs(in_ - 1.4) * 1.7) * step(1.3, in_) + 0.35 * exp(-abs(in_ - 1.3) * 1.6) * step(in_, 1.3) : 0.0;
        vec2 cell = vec2(3.3, 2.9);
        vec2 spot = (fract(vAt.xz / cell) - 0.5) * cell;
        float disc = inside_ ? smoothstep(0.1, 0.08, length(spot)) * smoothstep(1.7, 2.0, in_) : 0.0;
        float discGlow = inside_ ? exp(-length(spot) * 2.6) * smoothstep(1.4, 2.0, in_) : 0.0;
        vec4 q = uPlans[int(clamp(k, 0.0, uBox.w - 1.0) + 0.5)];
        float pools = texture2D(uMapAll, (vAt.xz - q.xy) * q.zw).r;
        glow = base * soft * level * (0.3 + 0.5 * pools + 0.7 * coveGlow + 0.35 * discGlow) * mix(0.8, 1.0, uNight);
        glow += uLampTone * level * (cove * 1.5 + disc * 1.5);
        if (!inside_) {
            float edge_ = vPart > uBox.w - 0.5 ? ${(OUT.roof - 0.1).toFixed(2)} : ${(OUT.slab - 0.05).toFixed(2)};
            glow += base * soft * (0.85 * exp(-(edge_ - out_) * 1.5) + 0.5 * exp(-(out_ - 0.3) * 1.4) * level);
            if (vPart > uBox.w - 0.5) { float s = abs(fract(vUv.x / 2.3) - 0.5) * 2.3; float o = abs(out_ - 1.45); float l = length(vec2(s, o)); glow += uLampTone * smoothstep(0.075, 0.06, l) * 1.6 + base * lamp * exp(-l * 2.8) * 1.1; }
        }
        open_ = inside_ ? 0.0 : 0.35; sunny = 0.0;
    } else if (kind == 5) { // granite of the steps
        vec2 cell = floor(vAt.xz / vec2(1.2, 0.6));
        base = uStone * (0.66 + 0.1 * hash(cell) + 0.1 * noise(vAt.xz * 24.0));
        float spill = exp(-max(0.0, out_ - 0.3) * 0.62);
        glow = base * lamp * litAt(0.0, vAt.xz) * spill * (n.y > 0.5 ? 0.62 : 0.4);
        if (n.y > 0.5) { vec3 r = reflect(look, n); vec4 h = houseIn(vAt, r); shine = mix(skyOf(r), h.rgb, h.a) * (0.05 + grazing * 0.32); }
        open_ = n.y > 0.5 ? smoothstep(0.0, 3.0, out_) * 0.75 + 0.15 : 0.5;
    } else if (kind == 7) {
        base = vec3(0.30, 0.235, 0.18) * (0.75 + 0.5 * noise(vAt.xy * vec2(14.0, 3.0)));
        glow = base * lamp * exp(-(vAt.y - ${GROUND.toFixed(2)}) / 2.6) * 1.25;
    } else if (kind == 8) {
        base = vec3(0.045, 0.06, 0.035);
    } else if (kind == 9) { // sheer curtains
        base = vec3(0.86, 0.82, 0.75);
        float fold = 0.5 + 0.5 * sin(vUv.x * 42.0 + sin(vUv.y * 3.0) * 0.5); base *= 0.76 + 0.24 * fold;
        glow = base * lamp * litAt(vPart, vAt.xz) * mix(0.42, 0.62, smoothstep(0.0, 1.0, vUv.y)) ; open_ = 0.4;
    } else if (kind == 10) {
        vec2 w = vAt.xz * 1.1;
        vec3 m = normalize(vec3((noise(w * 1.7 + 3.0) - 0.5) * 0.02, 1.0, (noise(w * vec2(1.0, 3.2)) - 0.5) * 0.045));
        vec3 r = reflect(look, m); r.y = abs(r.y);
        vec4 h = houseIn(vAt, r);
        float f = 0.06 + 0.94 * pow(1.0 - max(0.0, dot(m, -look)), 3.2);
        base = mix(vec3(0.13, 0.17, 0.17), vec3(0.012, 0.02, 0.03), uNight);
        shine = mix(skyOf(r), h.rgb, h.a) * f * mix(1.0, 0.8, uNight);
        open_ = 0.5; sunny = 0.3;
    } else if (kind == 11) { // the street
        vec2 slab_ = vec2(1.8, 0.9);
        vec2 p = vAt.xz / slab_; p.x += step(1.0, mod(floor(p.y), 2.0)) * 0.5;
        float away = length(vAt.xz - uBox.xy * 0.5);
        float fine = 1.0 - smoothstep(25.0, 70.0, away);
        vec2 e = min(fract(p), 1.0 - fract(p)) * slab_;
        float line_ = (1.0 - smoothstep(0.012, 0.03 + fwidth(vAt.z), min(e.x, e.y))) * fine;
        base = uStreet * (0.92 + fine * (0.13 * (hash(floor(p)) - 0.5) + 0.12 * (noise(vAt.xz * 18.0) - 0.5))) * (1.0 - 0.3 * line_);
        float level = litAt(0.0, vAt.xz);
        glow = base * lamp * (0.55 * exp(-max(0.0, out_ - 4.4) * 0.42) * level + 0.75 * exp(-length(vec2(max(0.0, max(uCore.x - vAt.x, vAt.x - uCore.y)), vAt.z - uCore.z - 0.3)) * 0.8) * step(uCore.z, vAt.z));
        vec3 m = normalize(vec3((noise(vAt.xz * 2.3) - 0.5) * 0.008, 1.0, (noise(vAt.xz * 1.9 + 7.0) - 0.5) * 0.014));
        vec3 r = reflect(look, m); r.y = abs(r.y);
        vec4 h = houseIn(vAt, r);
        float f = 0.03 + 0.55 * pow(1.0 - max(0.0, -look.y), 5.0);
        shine = mix(skyOf(r) * mix(0.35, 0.8, uNight), h.rgb, h.a) * f * mix(0.55, 1.0, uNight) * (1.0 - 0.5 * line_);
        // the house keeps the light of the sky off the ground beside it, and the sun behind it
        open_ = 0.42 + 0.58 * smoothstep(0.0, 9.0, out_ - 3.0);
        vec2 off = vec2(-uFrom.x, -uFrom.z) / uFrom.y * min(14.0, uBox.w * 3.2);
        float shade_ = beyond(vAt.xz - off * 0.5) - length(off) * 0.5;
        sunny = smoothstep(0.0, 2.5, shade_);
        glow += base * lamp * 1.1 * uModel * uNight; // on the table the lamp above it lights the models too
    } else if (kind == 13) { // the edge of the board a model stands on
        base = mix(vec3(0.07, 0.055, 0.045), vec3(0.5, 0.34, 0.17), uChosen);
        glow = uLampTone * uChosen * 0.35;
        shine = skyOf(reflect(look, n)) * grazing * 0.2;
    } else if (kind == 14) { // the table: walnut in wide boards, light from above that ends before its edge, and the shade under each model
        float board = floor(vAt.z / 9.0);
        float figure_ = fbm(vec2(vAt.x * 0.045 + board * 13.0, vAt.z * 0.5 + 1.6 * fbm(vec2(vAt.x * 0.02 + board * 5.0, vAt.z * 0.12))));
        base = mix(vec3(0.20, 0.115, 0.07), vec3(0.42, 0.27, 0.17), figure_) * (0.9 + 0.16 * hash(vec2(board, 5.0))) * mix(0.62, 1.0, uNight);
        base *= 1.0 - 0.5 * (1.0 - smoothstep(0.03, 0.10 + fwidth(vAt.z), abs(fract(vAt.z / 9.0) - 0.5) * -9.0 + 4.5));
        float shade_ = 1.0;
        for (int i = 0; i < ${MOST}; i++) {
            vec4 b = uBoards[i];
            vec2 d = abs(vAt.xz - b.xy - vec2(3.0, -1.5)) - b.zw;
            shade_ *= mix(1.0, 0.42, 1.0 - smoothstep(0.0, 9.0, length(max(d, 0.0)) + 0.01));
            vec2 e = abs(vAt.xz - b.xy) - b.zw;
            glow += b.z > 0.0 ? base * lamp * (0.5 * exp(-length(max(e, 0.0)) * 0.12) + 0.2 * exp(-length(max(e, 0.0)) * 0.035)) * uNight : vec3(0.0);
        }
        glow *= 0.8;
        vec3 r = reflect(look, n);
        shine = skyOf(r) * (0.03 + 0.25 * grazing);
        base *= shade_;
        float away = length((vAt.xz - uBox.xy) / max(uBox.z, 1.0));
        c_ = smoothstep(0.75, 1.9, away);
    } else {
        // the roof: fine stone in fields, darker where rain has run
        vec2 field = abs(fract(vAt.xz / vec2(4.0, 3.0)) - 0.5) * vec2(4.0, 3.0);
        float seam = 1.0 - smoothstep(0.03, 0.05 + fwidth(vAt.x) + fwidth(vAt.z), min(2.0 - field.x, 1.5 - field.y));
        base = uStone * (0.5 + 0.09 * fbm(vAt.xz * 0.5) + 0.05 * hash(floor(vAt.xz / vec2(4.0, 3.0)))) * (1.0 - 0.22 * seam);
        glow = base * lamp * 0.3 * uModel * uNight;
    }
    vec3 around = mix(uBounce, uAmbient, n.y * 0.5 + 0.5) * open_;
    vec3 c = base * (around + uSun * max(0.0, dot(n, uFrom)) * sunny) + glow + shine;
    c = toned(c);
    if (kind == 11 && uModel < 0.5) { float away = length(vAt.xz - uBox.xy * 0.5); c = mix(c, toned(farOff(0.0)), smoothstep(35.0, 150.0, away)); }
    c = mix(c, toned(uEdge), c_);
    gl_FragColor = vec4(c, 1.0);
    #include <colorspace_fragment>
}`;

const PANES = /* glsl */`
varying vec3 vAt, vN; varying vec2 vUv; varying float vKind, vPart;
uniform float uShaft[${MOST + 1}];
uniform float uFront, uInto;
varying vec3 vRoom;
void main() {
    vec3 n = normalize(vN);
    vec3 look = normalize(vAt + uPlace - cameraPosition);
    if (dot(n, look) > 0.0) n = -n;
    float bare = max(0.0, dot(n, -look));
    float edge_ = pow(1.0 - bare, 3.0);
    if (vKind > 2.5) {
        // a window of a model: behind it a small room, reckoned from where one looks through the pane. Lit when it is said to be.
        vec3 t = vec3(n.z, 0.0, -n.x);
        vec3 d = vec3(dot(look, t), look.y, max(0.05, -dot(look, n)));
        vec3 room = vec3(vRoom.x, 2.7, 4.6);
        vec3 o = vec3(vUv.x, vUv.y, 0.0);
        vec3 far_ = (step(0.0, d) * room - o) / (d + sign(d) * 1e-4 + 1e-6);
        float hit = min(far_.x, min(far_.y, far_.z));
        vec3 q = o + d * hit;
        float seed = hash(vec2(vRoom.z, vPart * 3.7));
        vec3 c;
        if (hit == far_.y) c = d.y > 0.0 ? vec3(0.95, 0.9, 0.82) * (0.8 + 0.5 * exp(-length(q.xz - room.xz * 0.5) * 1.2)) : mix(vec3(0.34, 0.2, 0.12), vec3(0.45, 0.4, 0.34), step(0.5, seed));
        else { c = hit == far_.z ? mix(vec3(0.78, 0.66, 0.52), vec3(0.42, 0.26, 0.17), step(0.62, seed)) : vec3(0.74, 0.68, 0.6); c *= 0.62 + 0.38 * q.y / 2.7; if (hit == far_.z) c *= 1.0 - 0.55 * step(q.y, 1.9) * step(0.35, fract(q.x / 1.9 + seed)) * step(fract(q.y / 0.42), 0.82) * step(0.45, fract(seed * 7.0)); }
        // a table where the people of this room would be, in shadow against the wall
        float at_ = 2.1 / d.z; vec3 m = o + d * at_;
        if (at_ < hit && m.y < 0.76 && m.x > room.x * 0.18 && m.x < room.x * 0.82) c = vec3(0.2, 0.125, 0.085) * (m.y > 0.7 ? 2.2 : 1.0);
        float on = vRoom.y;
        vec3 lit = c * uLampTone * mix(0.95, 1.3, uNight) * (1.05 - 0.1 * q.z);
        vec3 dim = c * mix(uAmbient * 0.42, uAmbient * 0.22 + uLampTone * 0.025, uNight);
        vec3 r = reflect(look, n);
        vec3 seen_ = skyOf(vec3(r.x, abs(r.y) + 0.06, r.z));
        c = mix(dim, lit, on) * (1.0 - edge_ * 0.5) + seen_ * (0.07 + edge_ * 0.5) * mix(1.0, 0.7, on);
        float frame_ = min(min(vUv.x, room.x - vUv.x), vUv.y);
        c *= 0.3 + 0.7 * smoothstep(0.05, 0.05 + fwidth(vUv.x), frame_);
        gl_FragColor = vec4(toned(c), 1.0);
    } else if (vKind < 0.5) {
        // each pane stands a hair differently, so the sky breaks from one to the next
        float pane = floor(vUv.x / 1.95);
        vec3 m = normalize(n + vec3((hash(vec2(pane, vPart)) - 0.5) * 0.035, (hash(vec2(vPart, pane + 9.0)) - 0.5) * 0.02, 0.0));
        vec3 r = reflect(look, m);
        vec3 seen_ = skyOf(vec3(r.x, abs(r.y) + 0.06, r.z));
        float streak = smoothstep(0.25, 0.75, fbm(vec2(vUv.x * 0.10 + vUv.y * 0.35 + vPart * 3.0, vPart)));
        float a = mix(0.05, 0.035, uNight) + edge_ * 0.5 + streak * mix(0.085, 0.05, uNight) * (0.4 + 0.6 * vUv.y);
        a *= vPart > uInto - 0.5 && vPart < uInto + 0.5 ? 1.0 - uFront : 1.0;
        gl_FragColor = vec4(toned(seen_ * mix(1.05, 1.5, uNight)), a);
    } else {
        // the shaft: quiet glass; full of light while people meet in it
        float on = uShaft[int(vPart + 0.5)];
        float rise = vUv.y;
        float side = abs(vUv.x - 0.5) * 2.0;
        vec3 warm = uLampTone * mix(1.35, 1.7, uNight);
        float full = on * (0.16 + 0.34 * pow(rise, 2.0) + 0.2 * edge_ + 0.14 * pow(side, 6.0));
        if (vKind > 1.5) full = on * (0.42 + 0.3 * (1.0 - rise) + 0.2 * edge_);
        float still_ = (vKind > 1.5 ? 0.16 : 0.03) + edge_ * 0.25;
        float a = max(full, still_ * (1.0 - on));
        a *= vPart > uInto - 0.5 ? 1.0 - uFront : 1.0;
        gl_FragColor = vec4(toned(mix(skyOf(reflect(look, n)), warm, clamp(on * 1.2, 0.0, 1.0))), a);
    }
    #include <colorspace_fragment>
}`;

const SKY = /* glsl */`
varying vec3 vDir;
float town(vec2 p, float seed, float wide, float high, out float id) {
    id = floor(p.x / wide);
    float h = high * (0.25 + 0.75 * pow(hash(vec2(id, seed)), 1.6)) * (0.55 + 0.45 * sin(p.x * 1.7 + seed * 2.0) * sin(p.x * 0.6 + seed));
    float in_ = fract(p.x / wide);
    return smoothstep(0.006, -0.008, p.y - h) * smoothstep(-0.02, 0.16, in_) * smoothstep(1.02, 0.84, in_);
}
void main() {
    vec3 d = normalize(vDir);
    vec3 c = skyOf(d);
    vec2 p = vec2(atan(d.x, -d.z), d.y);
    // thin clouds drawn out by the wind, lit on the side of the sun; by night a few stars above them
    float cloud = fbm(vec2(p.x * 2.6 + 0.6 * fbm(p * 5.0), p.y * 13.0));
    float veil_ = smoothstep(0.46, 0.80, cloud) * smoothstep(0.03, 0.16, p.y);
    c = mix(c, mix(mix(uEdge, vec3(1.0), 0.45), uMid * 1.5 + vec3(0.012, 0.016, 0.02), uNight), veil_ * mix(0.62, 0.30, uNight));
    if (uNight > 0.5) { vec2 q = vec2(p.x, p.y) * 95.0; vec2 cell = floor(q); float h_ = hash(cell + 91.0); float at_ = length(fract(q) - 0.5 - (vec2(hash(cell + 5.0), hash(cell + 8.0)) - 0.5) * 0.6); c += vec3(0.75, 0.9, 1.0) * step(0.975, h_) * smoothstep(0.13, 0.03, at_) * (0.12 + 0.5 * hash(cell + 2.0)) * smoothstep(0.10, 0.34, p.y) * (1.0 - veil_); }
    // a town far away and out of focus: two rows of houses, and lights that have become discs
    if (p.y < 0.2) {
        float id;
        float back = town(p, 3.0, 0.052, 0.105, id);
        c = mix(c, mix(uEdge, farOff(p.y), 0.62), back * 0.7);
        float front = town(p + vec2(0.4, 0.0), 8.0, 0.037, 0.062, id);
        c = mix(c, farOff(p.y), max(front * 0.85, smoothstep(0.02, 0.0, p.y)));
        if (uNight > 0.5 && p.y > 0.0) for (int k = 0; k < 2; k++) {
            float size = k == 0 ? 0.0125 : 0.0085;
            vec2 q = p / size + float(k) * 7.3; vec2 cell = floor(q);
            vec2 off = vec2(hash(cell), hash(cell + 31.0)) * 0.5 - 0.25;
            float on = step(k == 0 ? 0.86 : 0.78, hash(cell + 7.0 + float(k)));
            on *= step(0.55, (cell.y + 0.5 + off.y * 0.6 - float(k) * 7.3)); // a disc stands whole above the street, or not at all
            float low = smoothstep(k == 0 ? 0.045 : 0.075, 0.004, p.y);
            float disc = smoothstep(0.40, 0.27, length(fract(q) - 0.5 - off * 0.6));
            c += mix(vec3(1.0, 0.62, 0.3), vec3(0.85, 0.86, 0.9), step(0.72, hash(cell + 3.0))) * disc * on * low * (0.07 + 0.3 * hash(cell + 11.0));
        }
    }
    gl_FragColor = vec4(toned(c), 1.0);
    #include <colorspace_fragment>
}`;

const LEAF = /* glsl */`
varying vec3 vN; varying float vUp, vSeed; varying vec3 vAt;
void main() {
    vec3 n = normalize(vN); if (!gl_FrontFacing) n = -n;
    vec3 deep = mix(vec3(0.05, 0.11, 0.045), vec3(0.13, 0.20, 0.07), vSeed);
    vec3 look = normalize(vAt + uPlace - cameraPosition);
    float through = pow(max(0.0, dot(look, uFrom)), 2.0) * 0.6;
    vec3 c = deep * (mix(uBounce, uAmbient, n.y * 0.5 + 0.5) * (0.45 + 0.55 * vUp) + uSun * (max(0.0, dot(n, uFrom)) + through) * (0.35 + 0.65 * vUp));
    // lit from the ground: strongest below, and through the leaves
    c += (deep * 1.5 + vec3(0.02, 0.018, 0.0)) * uLampTone * uLamps * exp(-vUp * 2.3) * (0.55 + 0.75 * max(0.0, -n.y) + 0.35 * vSeed) * mix(0.5, 1.5, uNight);
    gl_FragColor = vec4(toned(c), 1.0);
    #include <colorspace_fragment>
}`;

function shape(parts) {
    const g = new BufferGeometry();
    for (const [name, size] of [['position', 3], ['normal', 3], ['uv', 2], ['_kind', 1], ['_part', 1], ['_goes', 3]]) g.setAttribute(name, new BufferAttribute(parts[name], size));
    g.setIndex(new BufferAttribute(parts.index, 1));
    return g;
}

export function createLook() {
    const u = {
        uTop: { value: new Color() }, uMid: { value: new Color() }, uEdge: { value: new Color() }, uTown: { value: new Color() }, uSun: { value: new Color() }, uAmbient: { value: new Color() },
        uBounce: { value: new Color() }, uLampTone: { value: new Color() }, uStreet: { value: new Color() }, uFrom: { value: new Vector3(...FROM).normalize() },
        uBox: { value: new Vector4() }, uPlans: { value: Array.from({ length: MOST }, () => new Vector4(0, 0, 1, 1)) }, uRooms: { value: null }, uMapAll: { value: null },
        uNight: { value: 0 }, uLamps: { value: 1 }, uHover: { value: -9 }, uPlace: { value: new Vector3() }, uModel: { value: 0 }, uChosen: { value: 0 }, uBoards: { value: Array.from({ length: MOST }, () => new Vector4(0, 0, -99, -99)) },
        uInto: { value: -9 }, uFront: { value: 0 }, uRise: { value: 0 }, uGone: { value: 0 }, uCut: { value: 1e3 },
        uStone: { value: new Color() }, uWood: { value: new Color() }, uBand: { value: new Color() }, uTrim: { value: new Color() }, uCore: { value: new Vector4() },
        uShaft: { value: new Array(MOST + 1).fill(0) },
    };
    const vertex = `${MOVES}
uniform vec3 uPlace; attribute float _kind; varying vec3 vAt, vN; varying vec2 vUv; varying float vKind, vPart; varying vec3 vRoom;
void main() { vRoom = _goes; vN = normal; vUv = uv; vKind = _kind; vPart = _part; vAt = position; vec3 p = moved(position); vAt.y = p.y > position.y + 0.001 ? position.y : p.y; gl_Position = projectionMatrix * viewMatrix * vec4(p + uPlace, 1.0); }`;
    const body = new ShaderMaterial({ toneMapped: false, uniforms: u, vertexShader: vertex, fragmentShader: COMMON + BODY });
    const panes = new ShaderMaterial({ toneMapped: false, transparent: true, depthWrite: false, side: DoubleSide, uniforms: u, vertexShader: vertex, fragmentShader: COMMON + PANES });
    const sky = new ShaderMaterial({ toneMapped: false, depthWrite: false, depthTest: false, side: DoubleSide, uniforms: u, vertexShader: 'varying vec3 vDir; void main() { vDir = position; vec4 p = projectionMatrix * vec4(mat3(viewMatrix) * position, 1.0); gl_Position = p.xyww; }', fragmentShader: COMMON + SKY });
    const leaf = new ShaderMaterial({
        toneMapped: false, side: DoubleSide, uniforms: u,
        vertexShader: `uniform float uGone; uniform vec3 uPlace; attribute vec4 _root; attribute float _seed; varying vec3 vN; varying vec3 vAt; varying float vUp, vSeed;
void main() { vec4 at = instanceMatrix * vec4(position, 1.0); at.xyz = mix(at.xyz, _root.xyz, uGone); vAt = at.xyz; vN = mat3(instanceMatrix) * normal; vUp = _root.w; vSeed = _seed; gl_Position = projectionMatrix * viewMatrix * vec4(at.xyz + uPlace, 1.0); }`,
        fragmentShader: COMMON + LEAF,
    });
    const street = new Mesh(new PlaneGeometry(1200, 1200).rotateX(-Math.PI / 2), body);
    const count = street.geometry.attributes.position.count;
    for (const [name, size, value] of [['_kind', 1, 11], ['_part', 1, -3], ['_goes', 3, 0]]) street.geometry.setAttribute(name, new BufferAttribute(new Float32Array(count * size).fill(value), size));
    const at = street.geometry.attributes.position;
    for (let i = 0; i < count; i++) at.setY(i, GROUND);
    const dome = new Mesh(new SphereGeometry(1, 24, 16), sky);
    dome.renderOrder = -20;
    for (const m of [street, dome]) m.frustumCulled = false;

    return {
        u, street, dome, materials: { body, panes },
        solid(parts) { const m = new Mesh(shape(parts), body); m.frustumCulled = false; return m; },
        glass(parts) { const m = new Mesh(shape(parts), panes); m.frustumCulled = false; m.renderOrder = 6; return m; },
        leaves(list) {
            const g = new BufferGeometry(); // a leaf: two halves folded along its middle
            g.setAttribute('position', new BufferAttribute(new Float32Array([0, 0, -0.5, 0.26, 0.07, 0, 0, 0, 0.5, -0.26, 0.07, 0]), 3));
            g.setAttribute('normal', new BufferAttribute(new Float32Array([0, 1, 0, 0.35, 0.94, 0, 0, 1, 0, -0.35, 0.94, 0]), 3));
            g.setIndex([0, 2, 1, 0, 3, 2]);
            const root = new Float32Array(list.length * 4);
            const seed = new Float32Array(list.length);
            const m = new InstancedMesh(g, leaf, list.length);
            const [matrix, turn, lean, spot, wide, face, up] = [new Matrix4(), new Quaternion(), new Quaternion(), new Vector3(), new Vector3(), new Vector3(), new Vector3(0, 1, 0)];
            list.forEach((l, n) => {
                turn.setFromUnitVectors(up, face.set(l.nx, l.ny + 0.35, l.nz).normalize());
                lean.setFromAxisAngle(up, l.turn);
                turn.multiply(lean).multiply(lean.setFromAxisAngle(face.set(1, 0, 0), l.lean));
                m.setMatrixAt(n, matrix.compose(spot.set(l.x, l.y, l.z), turn, wide.setScalar(l.size)));
                root.set([...l.root, Math.min(1, Math.max(0, l.up))], n * 4);
                seed[n] = (Math.sin(n * 12.9898) * 43758.5453) % 1; seed[n] = Math.abs(seed[n]);
            });
            g.setAttribute('_root', new InstancedBufferAttribute(root, 4));
            g.setAttribute('_seed', new InstancedBufferAttribute(seed, 1));
            m.frustumCulled = false;
            return m;
        },
        wear(house) {
            const { stone, wood, accent } = house.character;
            u.uStone.value.copy(tone(STONE[stone])); u.uWood.value.copy(tone(WOOD[wood]));
            u.uBand.value.copy(tone(METAL[accent][0])); u.uTrim.value.copy(tone(METAL[accent][1]));
            u.uBox.value.set(house.width, house.depth, roundOf(house.cut), house.floors);
            u.uCore.value.set(house.core.x1, house.core.x2, house.core.z2, house.core.top);
        },
        hour(name, hour = null) {
            const h = skyAt(name, hour);
            u.uFrom.value.set(...(h.night || hour === null ? FROM : sunAt(hour))).normalize();
            u.uTop.value.set(h.top); u.uMid.value.set(h.mid); u.uEdge.value.set(h.edge); u.uTown.value.set(h.town); u.uStreet.value.set(h.street);
            u.uSun.value.set(h.sun).multiplyScalar(h.strong); u.uAmbient.value.set(h.ambient); u.uBounce.value.set(h.bounce); u.uLampTone.value.set(h.lamp);
            u.uLamps.value = h.lamps; u.uNight.value = h.night;
        },
        close() { for (const m of [body, panes, sky, leaf]) m.dispose(); street.geometry.dispose(); dome.geometry.dispose(); },
    };
}

