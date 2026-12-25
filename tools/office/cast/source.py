"""What `read.py` laid down, in the measure of the office: metres, y up, looking to +z."""
import os

import numpy as np

WORK = os.environ['CAST_WORK']
TURN = np.array([[1, 0, 0, 0], [0, 0, 1, 0], [0, -1, 0, 0], [0, 0, 0, 1.0]])
PREFIX = 'Bip01 '


def bone_name(name):
    return name.replace(PREFIX, '').replace(' ', '_')


def unscaled(m):
    m = m.copy()
    m[..., :3, :3] /= np.linalg.norm(m[..., :3, :3], axis=-2, keepdims=True)
    return m


class Person:
    """One figure of Rocketbox: a corner table (position, normal, uv, weights, expressions) with triangles by material."""

    def __init__(self, name):
        z = np.load(f'{WORK}/out/{name}.npz')
        world = TURN @ z['M']
        put = lambda p: p @ world[:3, :3].T + world[:3, 3]
        self.name = name
        self.mats = [str(m).split('_', 1)[1] for m in z['mats']]
        self.code = str(z['mats'][0]).split('_')[0]
        self.bones = [bone_name(str(b)) for b in z['bones']]
        self.parents = [bone_name(str(b)) for b in z['parents']]
        self.rest = unscaled(TURN @ z['A'] @ z['B'])
        order = [[bone_name(str(g)) for g in z['groups']].index(b) for b in self.bones]
        # corners that share point, uv, normal and material become one vertex
        tl, lv = z['tl'], z['lv']
        flat = tl.ravel()
        mat = np.repeat(z['tm'], 3)
        nr = z['nr'][flat]
        key = np.column_stack([lv[flat], mat, (z['uv'][flat] * 8192).round(), (nr * 24).round()]).astype('i8')
        _, first, back = np.unique(key, axis=0, return_index=True, return_inverse=True)
        corner = flat[first]
        self.point = lv[corner]  # which point of the source; several vertices may share it
        self.mat = mat[first]
        self.p = put(z['co'])[self.point].astype('f8')
        n = z['nr'][corner] @ TURN[:3, :3].T
        self.n = n / np.maximum(np.linalg.norm(n, axis=1, keepdims=True), 1e-9)
        self.uv = z['uv'][corner].astype('f8')
        self.w = z['W'][self.point][:, order].astype('f8')
        self.keys = [str(k) for k in z['keys']]
        self.k = (z['K'] @ world[:3, :3].T)[:, self.point]
        self.tri = back.reshape(-1, 3)
        self.tri_mat = z['tm'].copy()

    def index(self, bone):
        return self.bones.index(bone)

    def of(self, *names):
        return np.isin(self.mat, [i for i, m in enumerate(self.mats) if m in names])


class Movement:
    """Places of the bones at each picture: `at[picture, bone]` as matrices of the office."""

    def __init__(self, name):
        z = np.load(f'{WORK}/out/a_{name}.npz')
        self.bones = [bone_name(str(b)) for b in z['bones']]
        self.at = unscaled(TURN @ (z['O'][:, None] @ z['P']))
        self.fps = float(z['fps'])
