/**
 * One person from near on a quiet ground: the same body, cloth and walk as in the office, in the light of a fitting room.
 * It is turned by hand, turns once by itself so that all of it was seen, takes a few steps when asked, and looks at whoever chooses.
 */
import { ACESFilmicToneMapping, AmbientLight, CircleGeometry, Color, DirectionalLight, Group, HemisphereLight, Mesh, PCFShadowMap, PerspectiveCamera, PlaneGeometry, Scene, ShaderMaterial, ShadowMaterial, Vector2, Vector3, WebGLRenderer } from 'three';
import { createCast } from '../cast/index.js';

/** `ground` around, `floor` under the feet, `line` the joints of the stone. */
const ROOMS = {
    light: { ground: '#ece6de', floor: '#f6f1ea', line: '#d9cfc2', shade: 0.2, sun: ['#fff1e0', 2.35], sky: ['#f7f3ee', '#b9a48e', 1.35], low: 0.3, rim: ['#ffe3c4', 0.9], exposure: 0.98 },
    dark: { ground: '#1a2836', floor: '#33465a', line: '#4a6077', shade: 0.42, sun: ['#ffd9ab', 2.0], sky: ['#7f97b8', '#4a3a2c', 1.2], low: 0.34, rim: ['#a9c4ff', 2.6], exposure: 1.02 },
};
const FOV = 24;
const FRONT = -14; // degrees: hardly anybody stands quite straight before a mirror
const HEAD = 5; // that bone
const ROUND = 7; // seconds for the one turn by itself
const STEPS = 4.2; // seconds
const ease = (t) => (t < 0.5 ? 2 * t * t : 1 - (2 - 2 * t) ** 2 / 2);
const near = (a, b, dt, slow) => a + (b - a) * (1 - Math.exp(-dt / slow));

const GROUND = {
    vertexShader: 'varying vec3 vWorld; varying vec2 vOwn; void main() { vOwn = position.xz; vec4 w = modelMatrix * vec4(position, 1.0); vWorld = w.xyz; gl_Position = projectionMatrix * viewMatrix * w; }',
    fragmentShader: `uniform vec3 uGround; uniform vec3 uFloor; uniform vec3 uLine; uniform vec2 uFeet; uniform float uShade; varying vec3 vWorld; varying vec2 vOwn;
float joint(float v) { float d = abs(fract(v / 0.9 + 0.5) - 0.5) * 0.9; float w = fwidth(v); return smoothstep(0.006 + w, 0.004, d); }
void main() {
    float far = length(vWorld.xz);
    float lit = exp(-far * far * 0.42);
    vec3 c = mix(uGround, uFloor, lit);
    c = mix(c, uLine, max(joint(vOwn.x), joint(vOwn.y)) * lit * 0.8);
    float under = length((vOwn - uFeet) * vec2(1.0, 1.15));
    c *= 1.0 - uShade * exp(-under * under * 16.0);
    gl_FragColor = vec4(c, 1.0);
    #include <colorspace_fragment>
}`,
};

/**
 * @param {HTMLCanvasElement} canvas  as large as the page makes it
 * @param {import('../contract.js').WardrobeOptions} options
 * @returns {import('../contract.js').Wardrobe}
 */
export function openWardrobe(canvas, options = {}) {
    let renderer;
    try { renderer = new WebGLRenderer({ canvas, antialias: true, powerPreference: 'high-performance' }); } catch {
        options.onTrouble?.('no_graphics');
        const nothing = () => {};
        return { wear: async () => {}, setLight: nothing, setMotion: nothing, view: nothing, turnBy: nothing, turn: nothing, steps: nothing, pause: nothing, resume: nothing, stats: () => ({ draws: 0, triangles: 0, geometries: 0, textures: 0 }), close: nothing };
    }
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = PCFShadowMap;
    renderer.toneMapping = ACESFilmicToneMapping;
    const scene = new Scene();
    const camera = new PerspectiveCamera(FOV, 1, 0.1, 60);
    const sun = new DirectionalLight();
    sun.position.set(-2.4, 5.2, 4.6);
    sun.castShadow = true;
    sun.shadow.mapSize.set(1024, 1024);
    sun.shadow.normalBias = 0.02;
    sun.shadow.radius = 5;
    Object.assign(sun.shadow.camera, { left: -1.6, right: 1.6, top: 2.2, bottom: -1.2, near: 0.5, far: 14 });
    const sky = new HemisphereLight();
    const low = new AmbientLight('#ffffff');
    const rim = new DirectionalLight();
    rim.position.set(2.6, 2.8, -3.6);
    const table = new Group(); // what is turned: the ground and whoever stands on it; the light and the eye stay
    const walked = new Group(); // and so much has gone by under the feet
    const uniforms = { uGround: { value: new Color() }, uFloor: { value: new Color() }, uLine: { value: new Color() }, uFeet: { value: new Vector2() }, uShade: { value: 0.2 } };
    const ground = new Mesh(new PlaneGeometry(80, 80).rotateX(-Math.PI / 2), new ShaderMaterial({ ...GROUND, uniforms, toneMapped: false }));
    const shade = new Mesh(new CircleGeometry(4, 40).rotateX(-Math.PI / 2), new ShadowMaterial({ transparent: true }));
    shade.position.y = 0.002;
    shade.receiveShadow = true;
    walked.add(ground);
    table.add(walked);
    scene.add(table, shade, sun, sun.target, sky, low, rim);

    let closed = false;
    let asleep = document.hidden;
    let held = false; // paused by the page
    let lost = false;
    let frame = 0;
    let last = 0;
    let light = 'light';
    let motion = options.motion ?? 'full';
    let puppet = null;
    let wears = null; // the look that was asked for last, so that a slower answer does not win
    let from = options.view === 'near' ? 1 : 0; // 0 the whole person, 1 head and shoulders
    let close = from;
    let turn = FRONT;
    let goal = FRONT;
    let round = null; // seconds of the turn by itself
    let going = 0; // seconds left to walk
    const at = new Vector3();
    let crown = 1.6; // how high the face is

    const invalidate = () => { if (!frame && !closed && !asleep && !held && !lost) { frame = requestAnimationFrame(draw); } };
    const cast = createCast({ quality: 'high', invalidate, onTrouble: options.onTrouble });

    function size() {
        const { clientWidth: w, clientHeight: h } = canvas;
        if (!w || !h) return;
        renderer.setPixelRatio(Math.min(globalThis.devicePixelRatio ?? 1, 2));
        renderer.setSize(w, h, false);
        camera.aspect = w / h;
        invalidate();
    }
    function look() {
        const tall = puppet?.scale ? puppet.scale * 1.8 : 1.75;
        if (puppet?.body?.place[HEAD * 3 + 1] > 0.5) crown += (puppet.body.place[HEAD * 3 + 1] * puppet.scale + 0.02 - crown) * 0.1; // and does not nod with him
        const half = Math.tan((FOV * Math.PI) / 360);
        // a whole person with air around, in a tall picture and in a wide one
        const whole = Math.max((tall + 0.42) / 2 / half, 1.25 / 2 / half / camera.aspect);
        const face = Math.max(0.62 / 2 / half, 0.56 / 2 / half / camera.aspect);
        const part = ease(close);
        const far = whole + (face - whole) * part;
        const high = tall * 0.5 - 0.02 + (crown - tall * 0.5) * part;
        camera.position.set(0, high + 0.32 * (1 - part) + 0.03, far);
        camera.lookAt(0, high, 0);
        camera.updateProjectionMatrix();
    }
    function step(dt) {
        if (round !== null) { round += dt; const t = Math.min(1, round / ROUND); goal = turn = FRONT + 360 * ease(t); if (t >= 1) { round = null; goal = turn = FRONT; } }
        const before = turn;
        turn = motion === 'still' ? goal : near(turn, goal, dt, 0.09);
        close = motion === 'still' ? from : Math.abs(from - close) < 0.002 ? from : near(close, from, dt, 0.16);
        table.rotation.y = (turn * Math.PI) / 180;
        if (!puppet) return Math.abs(turn - before) > 0.01;
        if (going > 0) {
            going -= dt;
            const part = Math.min(1, (STEPS - going) / 0.4, Math.max(0, going) / 0.35);
            at.z += puppet.pace * part * dt;
            if (going <= 0) { puppet.act('stand', { fade: 0.35 }); going = 0; goal = FRONT; }
        }
        // whoever walks stays in the middle of the picture; the ground goes
        puppet.object.position.copy(at);
        walked.position.set(-at.x, 0, -at.z);
        walked.updateMatrixWorld(true);
        uniforms.uFeet.value.set(at.x, at.z);
        table.updateMatrixWorld(true);
        const eyes = (((goal - turn) % 360) + 360) % 360 < 200 && Math.abs(((turn + 180) % 360 + 360) % 360 - 180) < 75 && going <= 0;
        puppet.look(eyes ? camera.position : null);
        const { height = 700 } = canvas;
        return puppet.update(dt, { seen: true, px: height * 0.8, calm: motion !== 'full' }) || going > 0;
    }
    function draw(now = performance.now()) {
        frame = 0;
        if (closed || lost) return;
        const dt = Math.min(0.1, last ? (now - last) / 1000 : 0.016);
        last = now;
        const on = step(dt);
        look();
        renderer.render(scene, camera);
        if (on || motion === 'full' || Math.abs(goal - turn) > 0.02 || close !== from || round !== null) invalidate(); else last = 0;
    }

    async function wear(what, being = options.being ?? 'ai') {
        const mine = wears = { ...what };
        options.being = being;
        const same = puppet && puppet.key === (what?.cast ?? puppet.key) && puppet.being_ === being;
        if (same) { puppet.wear(what); invalidate(); return; }
        const next = await cast.puppet(what, being, 'wardrobe');
        if (closed || wears !== mine) { next.free(); return; }
        const first = !puppet;
        puppet?.free();
        puppet = next;
        Object.assign(puppet, { key: what?.cast, being_: being });
        going = 0;
        walked.add(puppet.object);
        puppet.object.position.copy(at);
        puppet.act('stand', { fade: 0.001 });
        if (puppet.face) puppet.face.mood = 0.75; // friendly, not more
        if (first) { if (motion === 'full' && options.turns !== false && !from) round = 0; }
        invalidate();
        if (first) options.onReady?.();
    }
    function setLight(name) {
        light = ROOMS[name] ? name : 'light';
        const r = ROOMS[light];
        scene.background = new Color(r.ground);
        uniforms.uGround.value.set(r.ground); uniforms.uFloor.value.set(r.floor); uniforms.uLine.value.set(r.line); uniforms.uShade.value = r.shade;
        sun.color.set(r.sun[0]); sun.intensity = r.sun[1];
        sky.color.set(r.sky[0]); sky.groundColor.set(r.sky[1]); sky.intensity = r.sky[2];
        low.intensity = r.low;
        rim.color.set(r.rim[0]); rim.intensity = r.rim[1];
        shade.material.opacity = r.shade * 0.8;
        renderer.toneMappingExposure = r.exposure;
        invalidate();
    }

    let drag = null;
    const turned = (by) => { round = null; goal += by; invalidate(); };
    const api = {
        wear, setLight,
        setMotion(how) { motion = how; if (how !== 'full') { round = null; goal = FRONT; if (going) { going = 0; puppet?.act('stand'); } } last = 0; invalidate(); },
        view(what) { from = what === 'near' ? 1 : 0; if (from) { round = null; goal = FRONT; } invalidate(); },
        turnBy: turned,
        turn() { if (motion === 'still' || going) return; round = 0; from = 0; invalidate(); },
        steps() { if (motion === 'still' || !puppet || going) return; round = null; from = 0; goal = 52; going = STEPS; puppet.act('walk', { fade: 0.3 }); invalidate(); },
        pause() { held = true; cancelAnimationFrame(frame); frame = 0; last = 0; },
        resume() { held = false; last = 0; invalidate(); },
        stats: () => ({ draws: renderer.info.render.calls, triangles: renderer.info.render.triangles, geometries: renderer.info.memory.geometries, textures: renderer.info.memory.textures }),
        close() {
            if (closed) return;
            closed = true;
            cancelAnimationFrame(frame);
            for (const [name, fn] of Object.entries(listeners)) canvas.removeEventListener(name, fn);
            document.removeEventListener('visibilitychange', hidden);
            watching.disconnect();
            cast.close();
            for (const m of [ground, shade]) { m.geometry.dispose(); m.material.dispose(); }
            sun.shadow.map?.dispose();
            renderer.dispose();
        },
    };
    const listeners = {
        pointerdown(e) { if (e.button) return; drag = { id: e.pointerId, x: e.clientX }; canvas.setPointerCapture?.(e.pointerId); canvas.style.cursor = 'grabbing'; },
        pointermove(e) { if (drag?.id !== e.pointerId) return; turned((e.clientX - drag.x) * 0.55); drag.x = e.clientX; },
        pointerup(e) { if (drag?.id === e.pointerId) { drag = null; canvas.style.cursor = 'grab'; } },
        pointercancel() { drag = null; },
        keydown(e) { const by = { ArrowLeft: -15, ArrowRight: 15 }[e.key]; if (by) { e.preventDefault(); turned(by); } },
        webglcontextlost(e) { e.preventDefault(); lost = true; cancelAnimationFrame(frame); frame = 0; if (!closed) options.onTrouble?.('lost'); },
        webglcontextrestored() { lost = false; last = 0; options.onTrouble?.('back'); invalidate(); },
    };
    const hidden = () => { asleep = document.hidden; last = 0; if (asleep) { cancelAnimationFrame(frame); frame = 0; } else invalidate(); };
    for (const [name, fn] of Object.entries(listeners)) canvas.addEventListener(name, fn);
    canvas.style.touchAction = 'pan-y';
    canvas.style.cursor = 'grab';
    document.addEventListener('visibilitychange', hidden);
    const watching = new ResizeObserver(size);
    watching.observe(canvas);
    setLight(options.light ?? 'light');
    size();
    cast.ready().then(() => { if (!closed) wear(options.look ?? {}, options.being ?? 'ai'); });
    return api;
}
