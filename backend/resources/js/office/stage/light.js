/** Day and evening: the sun or the late sky, what shines on wood and glass, and how warm the lamps are. */
import { AmbientLight, BackSide, BoxGeometry, Color, DirectionalLight, Mesh, MeshBasicMaterial, Object3D, PMREMGenerator, Scene, ShaderChunk, SphereGeometry, Vector3 } from 'three';

/**
 * How light becomes colour on the screen: as it is, up to where it would burn out, and gently from there on, going
 * white and not another colour. A tone of the product stays that tone. (After the neutral curve of Khronos, without its
 * darkening of deep colours.) Every material of the picture goes through it, the people as well.
 */
ShaderChunk.tonemapping_pars_fragment = ShaderChunk.tonemapping_pars_fragment.replace('vec3 CustomToneMapping( vec3 color ) { return color; }', `vec3 CustomToneMapping( vec3 color ) {
    const float START = 0.72;
    color *= toneMappingExposure;
    float peak = max(color.r, max(color.g, color.b));
    if (peak < START) return color;
    float d = 1.0 - START;
    float next = 1.0 - d * d / (peak + d - START);
    color *= next / peak;
    float g = 1.0 - 1.0 / (0.15 * (peak - next) + 1.0);
    return mix(color, next * vec3(1.0), g);
}`);

/** `ground` is what lies around the building: the calm ground of the page. */
export const MOODS = {
    light: {
        ground: '#e9ebea', sun: '#fff1dc', strong: 2.45, from: [-0.62, 1.25, 0.5], fill: '#f1f1ee', filled: 0.68, sky: ['#ffffff', '#cfd6dc', '#a89a88'], room: 0.75,
        lamp: '#ffd9a0', lamps: 0.16, day: '#fff3e0', days: 0.34, glow: 0.95, corner: 0.95, exposure: 0.86, wall: '#ffffff', under: 0.3, pane: '#000000',
    },
    dark: {
        ground: '#0b1322', sun: '#a6bfd8', strong: 0.95, from: [-0.62, 1.25, 0.5], fill: '#84a9c4', filled: 0.62, sky: ['#2b3c5c', '#16233b', '#3a2a1c'], room: 1.0,
        lamp: '#ffdaa6', lamps: 1.5, day: '#5f7fb8', days: 0.12, glow: 1.5, corner: 0.95, exposure: 1.05, wall: '#98a7bd', under: 0.55, pane: '#30466e',
    },
};

export function createLight(renderer, scene, shared) {
    const sun = new DirectionalLight();
    const fill = new AmbientLight();
    const target = new Object3D();
    sun.target = target;
    sun.castShadow = true;
    sun.shadow.bias = -0.0004;
    sun.shadow.normalBias = 0.025;
    sun.shadow.radius = 3.2;
    scene.add(sun, fill, target);
    let room = null;
    let mood = MOODS.light;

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
        for (const [x, y, z, w, h, d, strong] of [[-7, 3, 2, 0.1, 3, 7, evening ? 1.2 : 5], [2, 7, -3, 5, 0.1, 1.2, evening ? 5 : 4], [3, 7, 3, 5, 0.1, 1.2, evening ? 5 : 4], [5, 1.5, -6, 4, 2, 0.1, evening ? 1.6 : 1.4]]) {
            const m = add(new BoxGeometry(w, h, d), new MeshBasicMaterial());
            m.material.color.set(evening && y > 1 && x > 0 ? '#ffc98a' : x < 0 && evening ? '#7f9bd0' : '#fff6ea').multiplyScalar(strong);
            m.position.set(x, y, z);
        }
        const maker = new PMREMGenerator(renderer);
        const next = maker.fromScene(small, 0.03);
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
            sun.shadow.intensity = name === 'dark' ? 0.7 : 0.88;
            fill.color.set(mood.fill); fill.intensity = mood.filled;
            shared.uLamp.value.copy(new Vector3(...new Color(mood.lamp).multiplyScalar(mood.lamps).toArray()));
            shared.uDay.value.copy(new Vector3(...new Color(mood.day).multiplyScalar(mood.days).toArray()));
            shared.uGlow.value = mood.glow;
            shared.uCorner.value = mood.corner;
            renderer.toneMappingExposure = mood.exposure;
            reflect();
        },
        /** After a lost context what was only in the graphics memory is made anew. */
        renew() { room = null; sun.shadow.map = null; reflect(); }, // the old ones went with the context
        /** The shadow covers one floor and not more: then it is fine without being large. */
        over(floor, pixels) {
            const [x, y, z] = mood.from;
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
