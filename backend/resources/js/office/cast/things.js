/**
 * What somebody has in the hand: a folder, a tablet, a cup; a pen and its sheet while writing. Each shape is made once and
 * shared, in plain colours without a word on it. Its axes are those of the hand: x to the fingers, y out of the palm.
 */
import { BoxGeometry, BufferAttribute, Color, CylinderGeometry, Mesh, MeshStandardMaterial } from 'three';
import { mergeGeometries } from 'three/examples/jsm/utils/BufferGeometryUtils.js';

const tinted = (geometry, colour) => {
    const flat = geometry.index ? geometry.toNonIndexed() : geometry;
    const c = new Color(colour), all = new Float32Array(flat.attributes.position.count * 3);
    for (let i = 0; i < all.length; i += 3) c.toArray(all, i);
    return flat.setAttribute('color', new BufferAttribute(all, 3));
};
const box = (x, y, z, colour, dx = 0, dy = 0, dz = 0) => tinted(new BoxGeometry(x, y, z).translate(dx, dy, dz), colour);
const round = (top, bottom, high, colour, dz = 0) => tinted(new CylinderGeometry(top, bottom, high, 20).rotateX(Math.PI / 2).translate(0, 0, dz), colour);

const SHAPES = {
    folder: () => [box(0.315, 0.0025, 0.232, '#22344b', 0, 0.0075), box(0.315, 0.0025, 0.232, '#22344b', 0, -0.0075), box(0.315, 0.0175, 0.004, '#1b2a3d', 0, 0, 0.116), box(0.305, 0.012, 0.222, '#efe9dc', -0.004, 0, -0.004), box(0.05, 0.003, 0.012, '#b08d57', 0.1, -0.0085, 0.09)],
    tablet: () => [box(0.18, 0.007, 0.25, '#23262b'), box(0.164, 0.001, 0.232, '#3d566b', 0, 0.004)],
    cup: () => [round(0.036, 0.029, 0.095, '#f2eee6'), round(0.0375, 0.0375, 0.008, '#2a2523', 0.051), round(0.0352, 0.0318, 0.042, '#8a6a4f', 0)],
    pen: () => [round(0.0042, 0.0042, 0.12, '#1d2430', 0.02), round(0.0042, 0.0008, 0.018, '#b9a27a', -0.049)],
    sheet: () => [box(0.21, 0.0012, 0.297, '#f4f1ea')],
};
const shapes = new Map();

export const THINGS = ['folder', 'tablet', 'cup'];

/** What all things of one office are made of: the light of its rooms is written into it, so another office has its own. */
export const paintOf = () => new MeshStandardMaterial({ vertexColors: true, roughness: 0.55, metalness: 0, name: 'office-things' });

export function thing(name, paint) {
    if (!shapes.has(name)) shapes.set(name, mergeGeometries(SHAPES[name]()));
    const mesh = new Mesh(shapes.get(name), paint);
    mesh.castShadow = mesh.receiveShadow = true;
    mesh.raycast = () => {};
    return mesh;
}
