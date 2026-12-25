"""
First step: out of the FBX files of Rocketbox into plain arrays, with Blender as a Python package.

    CAST_WORK=/somewhere/outside/the/repository  python read.py people|moves [NAME…]

People: `out/<name>.npz` (points, corners, triangles, weights, expressions, bones). Movements: `out/a_<name>.npz` (the
place of every bone at every picture, 30 a second). Nothing is changed here.
"""
import glob
import os
import sys

import bpy
import numpy as np

WORK = os.environ['CAST_WORK']


def opened(path):
    bpy.ops.wm.read_factory_settings(use_empty=True)
    bpy.ops.import_scene.fbx(filepath=path, use_custom_normals=True)
    of = lambda kind: next(o for o in bpy.data.objects if o.type == kind)
    return of


def person(path, out):
    of = opened(path)
    body, rig = of('MESH'), of('ARMATURE')
    m = body.data
    take = lambda things, what, wide, kind: (lambda a: (things.foreach_get(what, a), a.reshape(-1, wide) if wide > 1 else a)[1])(np.empty(len(things) * wide, kind))
    m.calc_loop_triangles()
    weights = np.zeros((len(m.vertices), len(body.vertex_groups)), 'f4')
    for v in m.vertices:
        for g in v.groups:
            weights[v.index, g.group] = g.weight
    co = take(m.vertices, 'co', 3, 'f4')
    keys = m.shape_keys.key_blocks
    bones = rig.data.bones
    np.savez_compressed(
        out, co=co, lv=take(m.loops, 'vertex_index', 1, 'i4'), uv=take(m.uv_layers[0].data, 'uv', 2, 'f4'), nr=take(m.corner_normals, 'vector', 3, 'f4'),
        tl=take(m.loop_triangles, 'loops', 3, 'i4'), tm=take(m.loop_triangles, 'material_index', 1, 'i4'), mats=[x.name for x in m.materials],
        W=weights, groups=[g.name for g in body.vertex_groups], keys=[k.name for k in keys], K=np.stack([take(k.data, 'co', 3, 'f4') - co for k in keys]),
        M=np.array(body.matrix_world), A=np.array(rig.matrix_world), bones=[b.name for b in bones],
        parents=[b.parent.name if b.parent else '' for b in bones], B=np.array([np.array(b.matrix_local) for b in bones]),
    )


def movement(path, out):
    rig = opened(path)('ARMATURE')
    scene = bpy.context.scene
    first, last = rig.animation_data.action.frame_range
    names = [b.name for b in rig.data.bones]
    count = int(round(last - first)) + 1
    at, root = np.empty((count, len(names), 4, 4), 'f4'), np.empty((count, 4, 4), 'f4')
    for n in range(count):
        scene.frame_set(int(first) + n)
        root[n] = np.array(rig.matrix_world)
        for i, bone in enumerate(rig.pose.bones):
            at[n, i] = np.array(bone.matrix)
    np.savez_compressed(out, P=at, O=root, B=np.array([np.array(b.matrix_local) for b in rig.data.bones]), bones=names, fps=scene.render.fps / scene.render.fps_base)


if __name__ == '__main__':
    kind, wanted = sys.argv[1], sys.argv[2:]
    for path in sorted(glob.glob(f'{WORK}/src/*_facial.fbx' if kind == 'people' else f'{WORK}/src/*.max*.fbx')):
        name = os.path.basename(path)
        name = name[:-11] if kind == 'people' else name.split('.max')[0]
        out = f'{WORK}/out/{name}.npz' if kind == 'people' else f'{WORK}/out/a_{name}.npz'
        if (wanted and name not in wanted) or os.path.exists(out):
            continue
        (person if kind == 'people' else movement)(path, out)
        print(name, flush=True)
