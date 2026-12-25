/**
 * What a polished floor gives back of the room above it: the picture once more from below, small, laid into the floor
 * where the wood and the stone shine. On the highest quality only. (The mirrored camera is that of `Reflector` of three.js.)
 */
import { Color, HalfFloatType, LinearFilter, LinearMipmapLinearFilter, Matrix4, PerspectiveCamera, Plane, Vector3, Vector4, WebGLRenderTarget } from 'three';

export function createMirror(shared) {
    let target = null;
    const camera = new PerspectiveCamera();
    const [plane, clip, corner] = [new Plane(), new Vector4(), new Vector4()];
    const up = new Vector3(0, 1, 0);
    const was = new Color();
    const spot = new Vector3();
    const looks = new Vector3();
    const matrix = new Matrix4();
    return {
        /** `off`: what is not seen in it, so the floor itself and all that lies flat on it. */
        draw(renderer, scene, eye, level, off) {
            const size = renderer.getDrawingBufferSize(corner);
            const [w, h] = [Math.max(1, size.x >> 1), Math.max(1, size.y >> 1)];
            if (!target) target = new WebGLRenderTarget(w, h, { type: HalfFloatType, generateMipmaps: true, minFilter: LinearMipmapLinearFilter, magFilter: LinearFilter });
            else target.setSize(w, h);
            camera.position.set(eye.position.x, 2 * level - eye.position.y, eye.position.z);
            looks.set(0, 0, -1).applyQuaternion(eye.quaternion).add(eye.position);
            camera.up.set(0, 1, 0).applyQuaternion(eye.quaternion).reflect(up);
            camera.lookAt(spot.set(looks.x, 2 * level - looks.y, looks.z));
            camera.near = eye.near; camera.far = eye.far;
            camera.updateMatrixWorld();
            camera.projectionMatrix.copy(eye.projectionMatrix);
            matrix.set(0.5, 0, 0, 0.5, 0, 0.5, 0, 0.5, 0, 0, 0.5, 0.5, 0, 0, 0, 1).multiply(camera.projectionMatrix).multiply(camera.matrixWorldInverse);
            shared.uMirrorAt.value.copy(matrix);
            // everything below the floor is cut away by the near side of the picture
            plane.setFromNormalAndCoplanarPoint(up, spot.set(0, level + 0.03, 0)).applyMatrix4(camera.matrixWorldInverse);
            clip.set(plane.normal.x, plane.normal.y, plane.normal.z, plane.constant);
            const p = camera.projectionMatrix.elements;
            corner.set((Math.sign(clip.x) + p[8]) / p[0], (Math.sign(clip.y) + p[9]) / p[5], -1, (1 + p[10]) / p[14]);
            clip.multiplyScalar(2 / clip.dot(corner));
            p[2] = clip.x; p[6] = clip.y; p[10] = clip.z + 1; p[14] = clip.w;
            camera.projectionMatrixInverse.copy(camera.projectionMatrix).invert();

            const hidden = off.filter((o) => o?.visible);
            for (const o of hidden) o.visible = false;
            const [shadows, tones] = [renderer.shadowMap.needsUpdate, renderer.toneMapping];
            renderer.shadowMap.needsUpdate = false;
            shared.uMirror.value = null;
            shared.uShine.value = 0;
            renderer.getClearColor(was);
            renderer.setClearColor(shared.uAbove.value, 1); // above the rooms it is dim, not the ground of the page
            renderer.setRenderTarget(target);
            renderer.clear();
            renderer.render(scene, camera);
            renderer.setRenderTarget(null);
            renderer.setClearColor(was, 1);
            renderer.shadowMap.needsUpdate = shadows;
            renderer.toneMapping = tones;
            for (const o of hidden) o.visible = true;
            shared.uMirror.value = target.texture;
            shared.uShine.value = 1;
        },
        off() { shared.uShine.value = 0; shared.uMirror.value = null; target?.dispose(); target = null; },
        /** After a lost context. */
        renew() { target = null; },
        close() { target?.dispose(); target = null; },
    };
}
