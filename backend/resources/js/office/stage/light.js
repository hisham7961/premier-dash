/** Day and evening: the sun or the late sky, the warm room that wood, stone and glass answer to, and how strong the lamps are. */
import { BackSide, BoxGeometry, Color, DirectionalLight, HemisphereLight, Mesh, MeshBasicMaterial, Object3D, PMREMGenerator, Scene, ShaderChunk, SphereGeometry, Vector3 } from 'three';

/**
 * How light becomes colour on the screen: like a film, deep in the shade, full in the middle, and gently where it would
 * burn out. (The filmic curve of K. Narkowicz, a little less steep, and with part of the colour given back that it takes from
 * what is bright.) Every material of the picture goes through it, the people as well; rings and signs do not.
 */
ShaderChunk.tonemapping_pars_fragment = ShaderChunk.tonemapping_pars_fragment.replace('vec3 CustomToneMapping( vec3 color ) { return color; }', `vec3 CustomToneMapping( vec3 color ) {
    color *= toneMappingExposure;
    vec3 film = clamp((color * (2.51 * color + 0.03)) / (color * (2.43 * color + 0.59) + 0.14), 0.0, 1.0);
    float bright = max(film.r, max(film.g, film.b));
    float peak = max(color.r, max(color.g, color.b));
    vec3 pure = color / max(peak, 1e-4) * bright;
    vec3 seen = mix(film, pure, 0.2);
    return mix(vec3(dot(seen, vec3(0.2126, 0.7152, 0.0722))), seen, 0.9); // under many warm lamps the eye takes back what is too much of a colour
}`);

/** `ground` is what lies around the building: the calm ground of the page, cool, so that the wood on it is warm. */
export const MOODS = {
    light: {
        ground: '#dfecf0', sun: '#fff0de', strong: 1.05, from: [-0.9, 1.05, 0.5], fill: ['#f2ece6', '#8f7a68'], filled: 0.13, sky: ['#f6f0ea', '#b9a899', '#57453a'], room: 0.34, panes: 3.4, above: '#6f5f52',
        lamp: '#ffddbd', lamps: 3.3, day: '#fff3e2', days: 0.55, glow: 2.3, corner: 1, exposure: 0.86, wall: '#f3f6fa', under: 0.36, beyond: ['#8fb0c4', '#d5dcdc', '#7c93a2'], night: 0, gleam: 0.8, pane: '#000000', halo: 0.3, spill: '#1c1208',
    },
    dark: {
        ground: '#07202a', sun: '#8fa9cf', strong: 0.42, from: [-0.62, 1.25, 0.5], fill: ['#6f86a8', '#3c2c20'], filled: 0.3, sky: ['#25344c', '#1c2434', '#2c1c12'], room: 0.62, panes: 0.7, above: '#14161c',
        lamp: '#ffb974', lamps: 2.7, day: '#5672a8', days: 0.1, glow: 3.2, corner: 1, exposure: 0.92, wall: '#ffffff', under: 0.6, beyond: ['#0f1d33', '#2f3b52', '#0a1422'], night: 1, gleam: 0.35, pane: '#0c1626', halo: 0.62, spill: '#5a3a18',
    },
};

/** Where the sun stands at an hour, seen from the middle of the house, whose back is to the north: right in the morning, before it at noon, left in the evening. */
export function sunAt(hour) {
    const t = Math.min(1, Math.max(0, (hour - 5.5) / 13)); // from sunrise to sunset
    const high = Math.sin(t * Math.PI);
    return [Math.cos(t * Math.PI) * 1.1, 0.5 + 0.95 * high, 0.3 + 0.35 * high];
}

export function createLight(renderer, scene, shared) {
    const sun = new DirectionalLight();
    const fill = new HemisphereLight();
    const target = new Object3D();
    sun.target = target;
    sun.castShadow = true;
    sun.shadow.bias = -0.0004;
    sun.shadow.normalBias = 0.025;
    sun.shadow.radius = 4.5;
    scene.add(sun, fill, target);
    let room = null;
    let mood = MOODS.light;
    let hour = null;
    let floor_ = null;
    let pixels_ = 1024;

    /** A small room of light, only there to be reflected. */
    function reflect() {
        const small = new Scene();
        const shapes = [];
        const ball = new SphereGeometry(10, 32, 16);
        const colours = ball.attributes.position.clone();
        const [top, side, low] = mood.sky.map((c) => new Color(c));
        const c = new Color();
        for (let i = 0; i < colours.count; i++) {
            const y = ball.attributes.position.getY(i) / 10;
            c.copy(side).lerp(y > 0 ? top : low, Math.min(1, Math.abs(y) * 1.4));
            colours.setXYZ(i, c.r, c.g, c.b);
        }
        ball.setAttribute('color', colours);
        const add = (geometry, material) => { shapes.push(geometry, material); const m = new Mesh(geometry, material); small.add(m); return m; };
        add(ball, new MeshBasicMaterial({ vertexColors: true, side: BackSide }));
        const evening = mood === MOODS.dark;
        // tall windows on one side, warm lamps all around, a pale ceiling light, and dark walnut between them
        const panes = [[-8.5, 2.5, -4], [-8.5, 2.5, 0], [-8.5, 2.5, 4], [-4, 2.5, -8.5]].map(([x, y, z], n) => [x, y, z, n < 3 ? 0.1 : 2.6, 5, n < 3 ? 2.6 : 0.1, evening ? '#5f7ba8' : '#fff4e4', mood.panes]);
        const lamps = [[6, 0.6, -5], [7, 1.2, 2], [2, 0.8, 8], [-3, 0.9, 7.5], [3, 1.6, -7.5], [-6, 0.4, 5]].map(([x, y, z]) => [x, y, z, 0.9, 1.1, 0.9, '#ffb469', evening ? 14 : 9]);
        const ceiling = [[-2, 7, -2], [2.5, 7, 2]].map(([x, y, z]) => [x, y, z, 3.4, 0.1, 0.5, '#ffd9a8', evening ? 5 : 5]);
        const wood = [[8.6, 0, 0], [0, 0, -8.8], [4, 0, 8.8]].map(([x, y, z], n) => [x, y - 1, z, n ? 5 : 0.1, 5, n ? 0.1 : 6, '#4a2f20', evening ? 0.5 : 1]);
        for (const [x, y, z, w, h, d, tone, strong] of [...panes, ...lamps, ...ceiling, ...wood]) {
            const m = add(new BoxGeometry(w, h, d), new MeshBasicMaterial());
            m.material.color.set(tone).multiplyScalar(strong);
            m.position.set(x, y, z);
        }
        const maker = new PMREMGenerator(renderer);
        const next = maker.fromScene(small, 0.02);
        maker.dispose();
        for (const s of shapes) s.dispose();
        room?.dispose();
        room = next;
        scene.environment = room.texture;
        scene.environmentIntensity = mood.room;
    }

    return {
        sun,
        mood: () => mood,
        set(name) {
            mood = MOODS[name] ?? MOODS.light;
            sun.color.set(mood.sun); sun.intensity = mood.strong;
            sun.shadow.intensity = name === 'dark' ? 0.7 : 0.8;
            fill.color.set(mood.fill[0]); fill.groundColor.set(mood.fill[1]); fill.intensity = mood.filled * Math.PI;
            shared.uLamp.value.copy(new Vector3(...new Color(mood.lamp).multiplyScalar(mood.lamps).toArray()));
            shared.uDay.value.copy(new Vector3(...new Color(mood.day).multiplyScalar(mood.days).toArray()));
            shared.uAbove.value.set(mood.above);
            shared.uGlow.value = mood.glow;
            shared.uCorner.value = mood.corner;
            ['uSky', 'uHaze', 'uTown'].forEach((name, n) => shared[name].value.set(mood.beyond[n]));
            shared.uNight.value = mood.night;
            shared.uGleam.value = mood.gleam;
            renderer.toneMappingExposure = mood.exposure;
            if (floor_) this.over(floor_, pixels_);
            reflect();
        },
        /** The hour in the office moves the sun within the day; in the evening it is the late sky, which does not turn. */
        hour(n) { hour = n; if (floor_) this.over(floor_, pixels_); },
        /** After a lost context what was only in the graphics memory is made anew. */
        renew() { room = null; sun.shadow.map = null; reflect(); }, // the old ones went with the context
        /** The shadow covers one floor and not more: then it is fine without being large. */
        over(floor, pixels) {
            [floor_, pixels_] = [floor, pixels];
            const [x, y, z] = hour !== null && mood === MOODS.light ? sunAt(hour) : mood.from;
            if (hour !== null && mood === MOODS.light) sun.color.set(mood.sun).lerp(new Color('#ffb066'), Math.max(0, 0.9 - y) * 0.9);
            const far = Math.hypot(floor.width, floor.depth) / 2 + 1.5;
            const long = Math.hypot(x, y, z);
            target.position.set(floor.width / 2, floor.level, floor.depth / 2);
            sun.position.set(floor.width / 2 + (x / long) * 60, floor.level + (y / long) * 60, floor.depth / 2 + (z / long) * 60);
            const camera = sun.shadow.camera;
            Object.assign(camera, { left: -far, right: far, top: far * 0.9, bottom: -far * 0.9, near: 60 - far, far: 60 + far });
            camera.updateProjectionMatrix();
            if (sun.shadow.mapSize.x !== pixels) { sun.shadow.mapSize.set(pixels, pixels); sun.shadow.map?.dispose(); sun.shadow.map = null; }
        },
        close() { room?.dispose(); sun.shadow.map?.dispose(); sun.dispose(); fill.dispose(); scene.environment = null; },
    };
}
