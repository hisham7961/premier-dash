/** Somebody whose file did not come: the right height, dressed, stands and sits. Nobody is missing from the office for a file. */
import { CapsuleGeometry, Group, Mesh, MeshStandardMaterial, SphereGeometry } from 'three';
import { CLOTHS } from './dress.js';

const SITS = new Set(['sit_down', 'sit', 'type', 'write', 'read', 'wait', 'listen', 'talk_sitting']);

export function plainFigure({ look, invalidate }) {
    const object = new Group();
    const body = new CapsuleGeometry(0.19, 0.8, 4, 12), head = new SphereGeometry(0.11, 16, 12);
    const cloth = new MeshStandardMaterial({ roughness: 0.85 }), skin = new MeshStandardMaterial({ color: '#c9a184', roughness: 0.6 });
    const trunk = new Mesh(body, cloth), face = new Mesh(head, skin);
    trunk.castShadow = face.castShadow = true;
    object.add(trunk, face);
    const wear = (next) => { cloth.color.set(CLOTHS[next?.cloth] ?? CLOTHS.navy); invalidate(); };
    const pose = (low) => { trunk.position.y = low ? 0.66 : 0.8; trunk.scale.y = low ? 0.7 : 1; face.position.y = low ? 1.22 : 1.6; };
    wear(look);
    pose(false);
    return {
        object, pace: 1.3, turnPace: 95, sitsBack: 0.45, plain: true, wear,
        act(action) { pose(SITS.has(action)); invalidate(); return { length: ['sit_down', 'stand_up'].includes(action) ? 1.6 : Infinity }; },
        sitting() {}, look() {}, voice() {}, hold() {}, fade(part) { object.visible = part > 0.3; invalidate(); }, update: () => false,
        free() { object.removeFromParent(); for (const it of [body, head, cloth, skin]) it.dispose(); },
    };
}
