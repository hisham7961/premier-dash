/**
 * The people. A first plain version: somebody of the right height who stands, sits and walks as one piece.
 */
import { CapsuleGeometry, Group, Mesh, MeshStandardMaterial, SphereGeometry } from 'three';

export const ACTIONS = ['stand', 'walk', 'turn_left', 'turn_right', 'sit_down', 'sit', 'stand_up', 'type', 'read', 'wait', 'listen', 'talk_sitting', 'talk_standing', 'consider'];
const SITTING = new Set(['sit_down', 'sit', 'type', 'read', 'wait', 'listen', 'talk_sitting', 'consider']);
const COLOURS = { navy: '#1e3557', charcoal: '#3b4048', sand: '#b69b78', slate: '#5d6b7c', olive: '#5f6648', burgundy: '#6d2b3a', ivory: '#d9d2c3', black: '#22252b' };

export function createCast({ invalidate }) {
    const body = new CapsuleGeometry(0.2, 0.85, 4, 10);
    const head = new SphereGeometry(0.13, 14, 10);
    let drawn = 0;
    return {
        ready: () => Promise.resolve(),
        async puppet(look, being) {
            const object = new Group();
            const cloth = new MeshStandardMaterial({ color: COLOURS[look?.cloth] ?? COLOURS.navy, roughness: 0.8 });
            const skin = new MeshStandardMaterial({ color: being === 'ai' ? '#d8b394' : '#c79f7f', roughness: 0.7 });
            const trunk = new Mesh(body, cloth);
            const face = new Mesh(head, skin);
            object.add(trunk, face);
            const pose = (low) => { trunk.position.y = low ? 0.62 : 0.8; trunk.scale.y = low ? 0.72 : 1; face.position.y = low ? 1.2 : 1.58; };
            pose(false);
            drawn += 1;
            return {
                object, pace: 1.25, turnPace: 200,
                act(action) { pose(SITTING.has(action)); invalidate(); return { length: ['sit_down', 'stand_up'].includes(action) ? 1.2 : Infinity }; },
                sitting() {}, look() {}, voice() {}, update() {},
                wear(next) { cloth.color.set(COLOURS[next?.cloth] ?? COLOURS.navy); invalidate(); },
                free() { drawn -= 1; object.removeFromParent(); cloth.dispose(); skin.dispose(); },
            };
        },
        setQuality() {},
        stats: () => ({ bytes: 0, drawn }),
        close() { body.dispose(); head.dispose(); },
    };
}
