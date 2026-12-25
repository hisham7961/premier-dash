"""
Faces that belong to nobody. Each head is mixed out of three: the shape of the face from all of them, the light and tone of
the skin from all of them, its fine grain mostly from one that is not the owner of the shape. The faces of Rocketbox share
one unfolding, so that the same point of the picture is the same point of the face.
"""
import numpy as np
from PIL import Image
from scipy.ndimage import gaussian_filter
from scipy.spatial import cKDTree

from source import WORK, Person

SIZE = 1024


def picture(code, what, size, mode='RGB'):
    im = Image.open(f'{WORK}/src/{code}_{what}.tga').convert(mode)
    return np.asarray(im.resize(size if isinstance(size, tuple) else (size, size), Image.LANCZOS), 'f4') / 255


def _by_uv(person):
    """Points of the head by their place in the picture (the first of each)."""
    mine = np.where(person.of('head'))[0]
    keys = {}
    for i, uv in zip(mine, (person.uv[mine] * 4096).round().astype(int)):
        keys.setdefault((uv[0], uv[1]), i)
    return keys


def _fitted(a, b):
    """The turn, measure and shift that lay `a` best on `b`."""
    ma, mb = a.mean(0), b.mean(0)
    u, s, vt = np.linalg.svd((a - ma).T @ (b - mb))
    d = np.sign(np.linalg.det(u @ vt))
    turn = u @ np.diag([1, 1, d]) @ vt
    size = (s * [1, 1, d]).sum() / ((a - ma) ** 2).sum()
    return lambda p: (p - ma) @ turn * size + mb


def mix_shape(person, others, weights, stretch=(1, 1, 1)):
    """Moves the points of `person` towards `others`, and the bones of the face with them."""
    mine = _by_uv(person)
    head = person.rest[person.index('Head'), :3, 3]
    total, count = {}, {}
    for other, weight in zip(others, weights):
        theirs = _by_uv(other)
        both = [k for k in mine if k in theirs]
        a, b = other.p[[theirs[k] for k in both]], person.p[[mine[k] for k in both]]
        face = (b[:, 1] > head[1]) & (b[:, 2] > head[2] + 0.03)  # laid over each other by the face, not the neck
        lay = _fitted(a[face], b[face])
        for k, move in zip(both, (lay(a) - b) * weight):
            total[k] = total.get(k, 0) + move
            count[k] = count.get(k, 0) + 1
    keys = [k for k in total if count[k] == len(others)]
    at, moves = person.p[[mine[k] for k in keys]], np.array([total[k] for k in keys])
    far = np.linalg.norm(moves, axis=1)
    keep = far < 0.022  # a point further off belongs to hair or an ear laid out differently
    at, moves = at[keep], moves[keep]
    tree = cKDTree(at)

    def moved(p):
        d, i = tree.query(p, k=14)
        w = np.exp(-((d - d[:, :1]) / 0.008) ** 2)
        m = (moves[i] * w[..., None]).sum(1) / w.sum(1, keepdims=True)
        m = m * np.exp(-(np.maximum(d[:, 0] - 0.004, 0) / 0.03) ** 2)[:, None]
        # the neck stays where the collar expects it
        m = m * np.clip((p[:, 1] - (head[1] - 0.045)) / 0.05, 0, 1)[:, None]
        middle = head + np.array([0, 0.075, 0.01])
        s = (np.array(stretch) - 1) * np.clip((p[:, 1] - (head[1] - 0.02)) / 0.06, 0, 1)[:, None]
        return p + m + (p - middle) * s

    top = person.p[:, 1] > head[1] - 0.06
    near = top & (np.abs(person.p[:, 0]) < 0.16)
    # eyeballs move as a whole
    result = person.p.copy()
    result[near] = moved(person.p[near])
    for side in 'LR':
        ball = person.w[:, person.index(f'{side}Eye')] > 0.5
        shift = (result[ball] - person.p[ball]).mean(0)
        result[ball] = person.p[ball] + shift
        person.rest[person.index(f'{side}Eye'), :3, 3] += shift
    for i, bone in enumerate(person.bones):
        if person.parents[i] in ('Head', 'MJaw') and not bone.endswith('Eye'):
            person.rest[i, :3, 3] = moved(person.rest[i:i + 1, :3, 3])[0]
    person.p = result


def _tone(im, where):
    return im[where].mean(0), im[where].std(0)


# the middle of the unfolded face, softly: brows, eyes, nose, mouth, cheeks, chin
_y, _x = np.mgrid[0:SIZE, 0:SIZE] / SIZE


def _oval(cx, cy, rx, ry, soft):
    r = np.sqrt(((_x - cx) / rx) ** 2 + ((_y - cy) / ry) ** 2)
    return np.clip((1 + soft - r) / (2 * soft), 0, 1) ** 1.5


FACE = _oval(0.5, 0.36, 0.17, 0.19, 0.22)
CORE = _oval(0.5, 0.35, 0.11, 0.12, 0.05) > 0.5


def mix_skin(code, others, weights, grain, tone=None, low_brow=None):
    """The picture of the head with its face mixed; `tone` moves the skin a little towards a colour, `low_brow` leaves the forehead as it is."""
    own = picture(code, 'head_color', SIZE)
    ims = [own]
    mean, dev = _tone(own, CORE)
    for other in others:
        im = picture(other, 'head_color', SIZE)
        m, d = _tone(im, CORE)
        ims.append(np.clip((im - m) * (0.5 + 0.5 * np.clip(dev / d, 0.6, 1.5)) + mean, 0, 1))
    low = [gaussian_filter(im, (14, 14, 0)) for im in ims]
    parts = [1 - sum(weights), *weights]
    mixed = sum(p * l for p, l in zip(parts, low)) + sum(g * (im - l) for g, im, l in zip(grain, ims, low))
    where = (_oval(0.5, 0.39, 0.16, 0.155, 0.22) if low_brow else FACE)[..., None]
    out = own * (1 - where) + mixed * where
    if tone is not None:
        skin = np.exp(-((out - mean) ** 2).sum(-1) / 0.09)[..., None] * (_y < 0.72)[..., None]
        out = out * (1 + skin * (np.array(tone) - 1))
    return np.clip(out, 0, 1)


def head_normal(code):
    try:
        return picture(code, 'head_normal', SIZE)
    except FileNotFoundError:
        return np.full((SIZE, SIZE, 3), (0.5, 0.5, 1), 'f4')


# what a face can do here, out of the expressions the source has for it
LOOKS = {
    'blink': ['AK_09_EyeBlinkLeft', 'AK_10_EyeBlinkRight'], 'smile': ['AK_44_MouthSmileLeft', 'AK_45_MouthSmileRight'], 'brow_up': ['AK_03_BrowInnerUp', 'AK_04_BrowOuterUpLeft', 'AK_05_BrowOuterUpRight'],
    'brow_down': ['AK_01_BrowDownLeft', 'AK_02_BrowDownRight'], 'open': ['AA_VI_10_aa'], 'wide': ['AA_VI_12_I'], 'round': ['AA_VI_14_U'], 'press': ['AA_VI_01_PP'],
}
FACE_BONES = slice(6, 34)


def looks(person):
    """
    Each expression as a shift and a small turn of the bones of the face, fitted to the shapes of the source: a dozen
    numbers instead of thousands of points. Gives back `[look, bone, 6]` (metres, radians, as the face lies at rest) and how
    much of the movement is kept.
    """
    face = np.arange(80)[FACE_BONES]
    w = person.w[:, face]
    mine = np.where(w.sum(1) > 0.05)[0]
    w, p = w[mine], person.p[mine]
    at = person.rest[face, :3, 3]
    arm = p[:, None] - at[None]
    n, b = w.shape
    big = 0.02  # a turn counts as what it moves two centimetres away
    a = np.zeros((n * 3, b * 6))
    for k in range(3):
        a[k::3, k::6] = w
    x, y, z = arm[..., 0] / big, arm[..., 1] / big, arm[..., 2] / big
    a[0::3, 4::6], a[0::3, 5::6] = w * z, -w * y
    a[1::3, 3::6], a[1::3, 5::6] = -w * z, w * x
    a[2::3, 3::6], a[2::3, 4::6] = w * y, -w * x
    left = np.linalg.inv(a.T @ a + np.eye(b * 6) * 0.02) @ a.T
    out, kept = [], {}
    for name, keys in LOOKS.items():
        d = sum(person.k[person.keys.index(k)][mine] for k in keys)
        s = left @ d.ravel()
        kept[name] = round(1 - np.linalg.norm(a @ s - d.ravel()) / max(np.linalg.norm(d), 1e-9), 2)
        s = s.reshape(b, 6)
        s[:, 3:] /= big
        out.append(s)
    return np.array(out), kept


__all__ = ['Person', 'looks', 'LOOKS', 'mix_shape', 'mix_skin', 'picture', 'head_normal', 'SIZE']
