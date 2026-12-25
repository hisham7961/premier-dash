/** Turns (quaternions x, y, z, w) and places in flat lists of numbers: what a body is reckoned with, many times a second. */

export function turnTimes(out, o, a, i, b, j) {
    const ax = a[i], ay = a[i + 1], az = a[i + 2], aw = a[i + 3], bx = b[j], by = b[j + 1], bz = b[j + 2], bw = b[j + 3];
    out[o] = aw * bx + ax * bw + ay * bz - az * by;
    out[o + 1] = aw * by - ax * bz + ay * bw + az * bx;
    out[o + 2] = aw * bz + ax * by - ay * bx + az * bw;
    out[o + 3] = aw * bw - ax * bx - ay * by - az * bz;
}

/** The place `v` turned by `q`, added to what `p` holds. */
export function turnedOnto(out, o, p, k, q, i, v, j) {
    const x = v[j], y = v[j + 1], z = v[j + 2], qx = q[i], qy = q[i + 1], qz = q[i + 2], qw = q[i + 3];
    const tx = 2 * (qy * z - qz * y), ty = 2 * (qz * x - qx * z), tz = 2 * (qx * y - qy * x);
    out[o] = p[k] + x + qw * tx + qy * tz - qz * ty;
    out[o + 1] = p[k + 1] + y + qw * ty + qz * tx - qx * tz;
    out[o + 2] = p[k + 2] + z + qw * tz + qx * ty - qy * tx;
}

/** Part of the way from one turn to another, by the shorter side. */
export function between(out, o, a, i, b, j, part) {
    const side = a[i] * b[j] + a[i + 1] * b[j + 1] + a[i + 2] * b[j + 2] + a[i + 3] * b[j + 3] < 0 ? -part : part;
    const own = 1 - part;
    const x = a[i] * own + b[j] * side, y = a[i + 1] * own + b[j + 1] * side, z = a[i + 2] * own + b[j + 2] * side, w = a[i + 3] * own + b[j + 3] * side;
    const n = 1 / Math.sqrt(x * x + y * y + z * z + w * w);
    out[o] = x * n; out[o + 1] = y * n; out[o + 2] = z * n; out[o + 3] = w * n;
}

/** The turn that brings the way `a` onto the way `b`. */
export function fromTo(out, o, ax, ay, az, bx, by, bz) {
    const n = Math.sqrt((ax * ax + ay * ay + az * az) * (bx * bx + by * by + bz * bz));
    let x = ay * bz - az * by, y = az * bx - ax * bz, z = ax * by - ay * bx, w = n + ax * bx + ay * by + az * bz;
    if (w < n * 1e-6) { x = Math.abs(ax) > Math.abs(az) ? -ay : 0; y = Math.abs(ax) > Math.abs(az) ? ax : -az; z = Math.abs(ax) > Math.abs(az) ? 0 : ay; w = 0; }
    const m = 1 / Math.sqrt(x * x + y * y + z * z + w * w || 1);
    out[o] = x * m; out[o + 1] = y * m; out[o + 2] = z * m; out[o + 3] = w * m;
}

/** A turn about the upright axis and then about the one that lies to the left (radians; `up` lifts the look). */
export function aside(out, o, yaw, up) {
    const cy = Math.cos(yaw / 2), sy = Math.sin(yaw / 2), cx = Math.cos(-up / 2), sx = Math.sin(-up / 2);
    out[o] = cy * sx; out[o + 1] = sy * cx; out[o + 2] = -sy * sx; out[o + 3] = cy * cx;
}

export const clamp = (v, low, high) => (v < low ? low : v > high ? high : v);
export const eased = (t) => { const x = clamp(t, 0, 1); return x * x * x * (x * (x * 6 - 15) + 10); };
/** Comes nearer to a value in the same way whatever the time between two pictures. */
export const nearer = (now, goal, dt, seconds) => goal + (now - goal) * Math.exp(-dt / seconds);

/** Chance that is the same tomorrow: numbers from 0 to 1 out of a seed. */
export function chance(seed) {
    let h = 2166136261;
    for (const c of String(seed)) h = Math.imul(h ^ c.codePointAt(0), 16777619);
    return () => {
        h = (h + 0x6d2b79f5) | 0;
        let t = Math.imul(h ^ (h >>> 15), 1 | h);
        t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

/** The turn whose x and y axes point these two ways (the second is set square to the first). */
export function turnOf(x, y) {
    const unit = (v) => { const n = Math.hypot(...v); return v.map((c) => c / n); };
    const a = unit(x), along = a[0] * y[0] + a[1] * y[1] + a[2] * y[2];
    const b = unit([y[0] - a[0] * along, y[1] - a[1] * along, y[2] - a[2] * along]);
    const c = [a[1] * b[2] - a[2] * b[1], a[2] * b[0] - a[0] * b[2], a[0] * b[1] - a[1] * b[0]];
    const out = [1 + a[0] - b[1] - c[2], 1 - a[0] + b[1] - c[2], 1 - a[0] - b[1] + c[2], 1 + a[0] + b[1] + c[2]].map((v) => Math.sqrt(Math.max(v, 0)) / 2);
    out[0] *= Math.sign(b[2] - c[1]) || 1; out[1] *= Math.sign(c[0] - a[2]) || 1; out[2] *= Math.sign(a[1] - b[0]) || 1;
    return new Float32Array(out);
}
