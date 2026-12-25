"""
What is made here and worn: the headscarf (laid in rings over the head, round the neck and over the shoulders), and the two signs
that tell the beings of the office apart — a name bar with the letters AI at the lapel, and the card on a ribbon that a
human colleague wears.
"""
import numpy as np
from PIL import Image, ImageDraw, ImageFont
from scipy.ndimage import gaussian_filter, gaussian_filter1d, map_coordinates
from scipy.spatial import cKDTree

from heads import picture


def hits(p, tri, start, way):
    """Every place where a ray meets a surface: distances, triangles and their parts."""
    a, b, c = p[tri[:, 0]], p[tri[:, 1]], p[tri[:, 2]]
    e1, e2 = b - a, c - a
    h = np.cross(way, e2)
    det = (e1 * h).sum(1)
    ok = np.abs(det) > 1e-12
    f = np.where(ok, 1 / np.where(ok, det, 1), 0)
    s = start - a
    u = f * (s * h).sum(1)
    q = np.cross(s, e1)
    v = f * (q @ way)
    t = f * (e2 * q).sum(1)
    hit = ok & (u >= -1e-6) & (v >= -1e-6) & (u + v <= 1 + 1e-6) & (t > 1e-6)
    i = np.where(hit)[0]
    return t[i], i, np.column_stack([1 - u[i] - v[i], u[i], v[i]])


def front(shape, tri, x, y):
    """The foremost place of the body at a height and side, with its weights."""
    t, i, part = hits(shape.p, tri, np.array([x, y, 1.0]), np.array([0, 0, -1.0]))
    if not len(t):
        return None
    k = np.argmin(t)
    w = (shape.w[tri[i[k]]] * part[k][:, None]).sum(0)
    return 1 - t[k], w


# ---- the two signs ------------------------------------------------------------------------------------------------

def _slab(middle, right, up, wide, high, thick, uv_front, uv_side, w):
    """A small flat box with its picture in front."""
    out = np.cross(right, up)
    x0, y0, x1, y1 = uv_front
    corner = [(-1, 1), (1, 1), (1, -1), (-1, -1)]
    lie = np.array([middle + right * sx * wide / 2 + up * sy * high / 2 + out * thick for sx, sy in corner])
    back = lie - out * thick * 1.6
    p, n, uv, tri = [], [], [], []

    def quad(points, normal, uvs):
        k = len(p)
        p.extend(points)
        n.extend([normal] * 4)
        uv.extend(uvs)
        tri.extend([(k, k + 2, k + 1), (k, k + 3, k + 2)])
    quad(lie, out, [(x0, 1 - y0), (x1, 1 - y0), (x1, 1 - y1), (x0, 1 - y1)])
    side = [(uv_side[0], 1 - uv_side[1])] * 4
    for i in range(4):
        j = (i + 1) % 4
        away = (lie[i] + lie[j]) / 2 - middle
        away -= out * (away @ out)
        quad([back[i], back[j], lie[j], lie[i]], away / np.linalg.norm(away), side)
    return dict(p=np.array(p), n=np.array(n), uv=np.array(uv), w=np.repeat(w[None], len(p), 0), tri=np.array(tri))


def _joined(parts):
    tri, k = [], 0
    for q in parts:
        tri.append(q['tri'] + k)
        k += len(q['p'])
    return {**{key: np.concatenate([q[key] for q in parts]) for key in ('p', 'n', 'uv', 'w')}, 'tri': np.concatenate(tri)}


def signs(shape, person, recipe):
    tri = shape.groups['all']
    man = person.code[0] == 'm'
    neck, chest = (1.485, 1.335) if man else (1.445, 1.30)
    # the bar of an AI, on the left breast
    x, y, wide, high = 0.088 if man else 0.076, chest, 0.052, 0.019
    if 'keffiyeh' in person.mats:  # clear of the cloth that hangs from the head
        x = 0.052
    around = [front(shape, tri, x + dx, y + dy) for dx, dy in ((0, 0), (-0.022, 0), (0.022, 0), (0, 0.009), (0, -0.009))]
    z = [a[0] for a in around]
    right = np.array([0.044, 0, z[2] - z[1]])
    right /= np.linalg.norm(right)
    up = np.array([0, 0.018, np.clip(z[3] - z[4], -0.012, 0.006)])
    up -= right * (up @ right)
    up /= np.linalg.norm(up)
    top = max(z[0], (z[1] + z[2]) / 2, (z[3] + z[4]) / 2)
    bar = _slab(np.array([x, y, top + 0.002]), right, up, wide, high, 0.0035, (0.01, 0.02, 0.32, 0.36), (0.66, 0.9), around[0][1])

    # the ribbon and card of a human
    end, parts = chest - 0.105, []
    turns = np.linspace(0, 1, 13)
    card = front(shape, tri, 0.0, end)
    for side in (-1, 1):
        at, ws = [], []
        for t in turns:
            px = side * (0.075 * (1 - t) ** 0.85 + 0.004)
            py = neck - 0.012 + (end - neck + 0.012) * t
            f = front(shape, tri, px, py) or front(shape, tri, px * 0.8, py)
            at.append((px, py, f[0] if f else at[-1][2]))
            ws.append(f[1] if f else ws[-1])
        at = np.array(at)
        z = at[:, 2]
        z = np.maximum(z, gaussian_filter1d(np.maximum(z, np.maximum(np.r_[z[1:], z[-1]], np.r_[z[0], z[:-1]])), 1.0, mode='nearest')) + 0.0035
        z[-1] = z[-2] = max(z[-2:])
        at[:, 2] = z
        along = np.gradient(at, axis=0)
        along /= np.linalg.norm(along, axis=1, keepdims=True)
        across = np.cross(along, [0, 0, 1.0])
        across /= np.linalg.norm(across, axis=1, keepdims=True)
        p = np.concatenate([at - across * 0.006, at + across * 0.006])
        k = len(turns)
        quads = [(i, i + k, i + 1) for i in range(k - 1)] + [(i + 1, i + k, i + k + 1) for i in range(k - 1)]
        n = np.cross(across, along)
        n *= np.sign(n[:, 2:3] + 1e-9)
        # what faces the one who looks
        quads = [q if np.cross(p[q[1]] - p[q[0]], p[q[2]] - p[q[0]])[2] > 0 else (q[0], q[2], q[1]) for q in quads]
        uv = np.concatenate([np.column_stack([np.full(k, 0.70), 1 - turns * 0.6 - 0.05]), np.column_stack([np.full(k, 0.78), 1 - turns * 0.6 - 0.05])])
        parts.append(dict(p=p, n=np.concatenate([n, n]), uv=uv, w=np.concatenate([ws, ws]), tri=np.array(quads)))
        depth = z[-1]
    low = front(shape, tri, 0.0, end - 0.07) or card
    lean = np.array([0, 0.084, np.clip(depth - max(low[0], card[0]) - 0.004, -0.03, 0.012)])
    lean /= np.linalg.norm(lean)
    middle = np.array([0, end - 0.044, max(depth, low[0] + 0.006, card[0] + 0.004)])
    parts.append(_slab(middle, np.array([1.0, 0, 0]), lean, 0.058, 0.084, 0.002, (0.345, 0.02, 0.625, 0.98), (0.66, 0.9), card[1]))
    return {'ai': bar, 'human': _joined(parts)}


def _face(size, bold=True):
    for name in ('DejaVuSans-Bold.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf'):
        try:
            return ImageFont.truetype(name, size)
        except OSError:
            pass
    return ImageFont.load_default(size)


def sign_pictures(place):
    w, h = place[2] - place[0], place[3] - place[1]
    k = 4
    im = Image.new('RGB', (w * k, h * k), '#10233c')
    d = ImageDraw.Draw(im)
    box = lambda x0, y0, x1, y1: (x0 * w * k, y0 * h * k, x1 * w * k, y1 * h * k)
    # the bar: enamel in the teal of the house, a pale edge, two letters
    d.rectangle(box(0, 0, 0.33, 0.38), fill='#dfe7ea')
    d.rectangle(box(0.02, 0.05, 0.31, 0.33), fill='#0d7f78')
    d.text(((0.165) * w * k, 0.19 * h * k), 'AI', font=_face(int(0.25 * h * k)), fill='white', anchor='mm')
    # the card
    d.rectangle(box(0.34, 0, 0.63, 1), fill='#f4f5f3')
    d.rectangle(box(0.34, 0, 0.63, 0.2), fill='#1d3a5f')
    d.ellipse(box(0.44, 0.27, 0.53, 0.52), fill='#9aa7b5')
    d.pieslice(box(0.41, 0.5, 0.56, 1.0), 180, 360, fill='#9aa7b5')
    d.rectangle(box(0.34, 0.75, 0.63, 1), fill='#f4f5f3')
    d.rectangle(box(0.39, 0.79, 0.58, 0.84), fill='#41536b')
    d.rectangle(box(0.42, 0.89, 0.55, 0.925), fill='#8d99a8')
    # metal, ribbon
    d.rectangle(box(0.635, 0.8, 0.69, 1), fill='#c3c9cd')
    d.rectangle(box(0.69, 0, 0.8, 1), fill='#1c4d6b')
    im = np.asarray(im.resize((w, h), Image.LANCZOS), 'f4') / 255
    m = np.zeros((h, w, 3), 'f4')
    m[..., 2] = 0.35
    m[:, int(0.69 * w):, 2] = 0.8
    return im, None, None, m


# ---- the headscarf ------------------------------------------------------------------------------------------------

AROUND, DOWN = 84, 58
OPEN = dict(wide=0.0625, up=0.058, down=0.083, low=0.022)  # the opening for the face, around a point below the eyes


def _oval(person, x, y):
    """1 on the edge of the opening, less inside it."""
    eye = (person.rest[person.index('LEye'), :3, 3] + person.rest[person.index('REye'), :3, 3]) / 2
    dy = y - (eye[1] - OPEN['low'])
    wide = OPEN['wide'] * (1 - 0.12 * np.clip(-dy / OPEN['down'], 0, 1) ** 2)
    return np.sqrt((x / wide) ** 2 + (dy / np.where(dy > 0, OPEN['up'], OPEN['down'])) ** 2)


def _folds(turn, v, style):
    """How far the cloth lies out from the body, in metres: rolls that go round the neck and sink to one side, then a fall."""
    rng = np.random.default_rng(5 if style == 'draped' else 12)
    t, s = np.meshgrid(turn, v)  # 0 at the back of the neck and at the top, pi at the throat
    front = 0.5 - 0.5 * np.cos(t)
    out = np.zeros_like(t)

    def ridge(phase, sharp=1.6):
        return ((np.sin(phase) + 1) / 2) ** sharp
    # the neck: swags that hang from both sides and are pulled up to the left shoulder
    round_ = np.exp(-((s - 0.56) / 0.13) ** 2)
    sag = 1.1 * front ** 1.5 + 0.55 * np.sin(t - 0.3) * front
    out += 0.0125 * round_ * ridge(2 * np.pi * (s * 9.5 - sag * 0.62) + 0.8) * (0.35 + 0.65 * front)
    out += 0.006 * round_ * ridge(2 * np.pi * (s * 17 - sag * 1.3 + 0.2 * np.sin(2 * t)) + 2.1, 2.2) * front
    # over breast and shoulders: folds that run down and open
    fall = np.clip((s - 0.60) / 0.25, 0, 1)
    waves = np.zeros_like(t)
    for n, am in ((7, 0.5), (11, 0.35), (17, 0.22)):
        waves += am * ridge(n * t + rng.uniform(0, 6.28) + 0.9 * np.sin(2 * t + n) + s * rng.uniform(-3, 3), 1.8)
    out += (0.017 if style == 'draped' else 0.022) * fall * waves
    # the hood: a few soft lines from the temple to the back
    hood = np.exp(-((s - 0.24) / 0.12) ** 2)
    out += (0.0048 if style == 'draped' else 0.0032) * hood * ridge(2 * np.pi * (s * 8 + 0.35 * np.cos(t)) + 1.0)
    # over the crown: the edge of the cloth lies double
    out += 0.0035 * np.exp(-((s - 0.075) / 0.02) ** 2)
    return out


def _laid(person, style):
    """Rings from the opening of the face over the head and round the neck, and on over shoulders and breast."""
    skin = person.of('head', 'body')
    tri = person.tri[skin[person.tri[:, 0]]]
    p = person.p
    head = person.rest[person.index('Head'), :3, 3]
    eye = (person.rest[person.index('LEye'), :3, 3] + person.rest[person.index('REye'), :3, 3]) / 2
    turn = np.linspace(0, 2 * np.pi, AROUND, endpoint=False)  # 0 up, a quarter: the left of the wearer, half: down
    side, up = np.sin(turn), np.cos(turn)
    x_axis = np.array([1.0, 0, 0])
    ring0 = np.zeros((AROUND, 3))
    ring0[:, 1] = eye[1] - OPEN['low'] + np.where(up > 0, up * OPEN['up'], up * OPEN['down'])
    ring0[:, 0] = side * OPEN['wide'] * (1 - 0.12 * np.maximum(-up, 0) ** 2)
    for i in range(AROUND):
        t, _, _ = hits(p, tri, np.array([ring0[i, 0], ring0[i, 1], 1.0]), np.array([0, 0, -1.0]))
        ring0[i, 2] = 1 - t.min() if len(t) else np.nan
    bad = np.isnan(ring0[:, 2])
    ring0[bad, 2] = np.interp(np.where(bad)[0], np.where(~bad)[0], ring0[~bad, 2], period=AROUND)
    ring0[:, 2] = np.clip(gaussian_filter1d(ring0[:, 2], 2.5, mode='wrap'), head[2] + 0.02, eye[2] + 0.040) + 0.003
    # planes that turn from standing before the face to lying round the neck
    steps = 30
    neck = np.array([0, head[1] - 0.070, head[2] - 0.010])
    centre0 = np.array([0, eye[1] - 0.012, eye[2] - 0.045])
    radii, centres, ups = [], [], []
    for k in range(1, steps + 1):
        s = k / steps
        a = s * np.pi / 2
        c = centre0 * (1 - s) ** 1.2 + neck * (1 - (1 - s) ** 1.2)
        u = np.array([0, np.cos(a), -np.sin(a)])
        r = []
        for i in range(AROUND):
            t, _, _ = hits(p, tri, c, x_axis * side[i] + u * up[i])
            t = t[t < 0.15]
            r.append(t.max() if len(t) else np.nan)
        r = np.array(r)
        bad = np.isnan(r)
        r[bad] = np.interp(np.where(bad)[0], np.where(~bad)[0], r[~bad], period=AROUND)
        radii.append(r)
        centres.append(c)
        ups.append(u)
    radii = np.array(radii)
    s = np.arange(1, steps + 1)[:, None] / steps
    full = np.maximum(radii, gaussian_filter(radii, (1.2, 1.2), mode=('nearest', 'wrap')))
    full = np.maximum(gaussian_filter(full, (1.4, 1.6), mode=('nearest', 'wrap')), radii + 0.001) + 0.006
    full = gaussian_filter(full, (0.8, 1.2), mode=('nearest', 'wrap'))
    # stands off the throat and does not sink into the nape
    full = np.maximum(full, 0.070 + 0.016 * s + 0.010 * s * np.maximum(-up, 0))
    rings = [ring0]
    for k in range(steps):
        ring = centres[k] + x_axis * (side * full[k])[:, None] + ups[k] * (up * full[k])[:, None]
        # the first rings grow out of the opening
        t = np.clip((k + 1) / 5, 0, 1)
        t = t * t * (3 - 2 * t)
        grown = ring0 + (ring0 - ring0.mean(0)) * [0.10 * (k + 1), 0.10 * (k + 1), 0] - [0, 0, 0.004 * (k + 1)]
        rings.append(grown * (1 - t) + ring * t)
    # over the shoulders: rays from the middle of the breast
    core = np.array([0, neck[1] - 0.17, neck[2] - 0.01])
    last = rings[-1] - core
    first = np.arctan2(np.hypot(last[:, 0], last[:, 2]), last[:, 1])
    ahead, behind, beside = np.maximum(-up, 0), np.maximum(up, 0), np.abs(side)
    if style == 'draped':
        reach = 0.40 + 0.98 * ahead ** 1.9 + 0.40 * behind ** 2 + 0.30 * side * ahead ** 0.6
    else:
        reach = 0.66 + 1.12 * ahead ** 1.5 + 0.55 * behind ** 2 + 0.02 * beside
    more = DOWN - len(rings)
    grid, begin = [], np.linalg.norm(last, axis=1)
    before = np.full(AROUND, 0.30)
    for k in range(1, more + 1):
        a = first + reach * (k / more)
        r = []
        for i in range(AROUND):
            t, _, _ = hits(p, tri, core, np.array([np.sin(a[i]) * side[i], np.cos(a[i]), -np.sin(a[i]) * up[i]]))
            t = t[t < (before[i] if beside[i] > 0.45 else 0.30)]  # the arm beside the breast is not the breast
            r.append(t.max() if len(t) else np.nan)
        r = np.array(r)
        bad = np.isnan(r)
        r[bad] = np.interp(np.where(bad)[0], np.where(~bad)[0], r[~bad], period=AROUND)
        before = np.minimum(r + 0.012, 0.30)
        grid.append(r)
    grid = np.array(grid)
    rr = np.maximum(gaussian_filter(np.maximum(grid, gaussian_filter(grid, (1.5, 3), mode=('nearest', 'wrap'))), (1.4, 2.4), mode=('nearest', 'wrap')), grid) + 0.007 + 0.006 * np.linspace(0, 1, more)[:, None] ** 2
    for k in range(more):
        a = first + reach * ((k + 1) / more)
        t = np.clip((k + 1) / 7, 0, 1)
        t = t * t * (3 - 2 * t)
        r = begin * (1 - t) + rr[k] * t
        rings.append(core + np.column_stack([np.sin(a) * side, np.cos(a), -np.sin(a) * up]) * r[:, None])
    rings = np.array(rings)
    rings[2:] = gaussian_filter(rings, (1.1, 0.8, 0), mode=('nearest', 'wrap', 'nearest'))[2:]
    return rings, turn


def _hollows(q):
    """How much of the light reaches the cloth: less in the bottom of a fold, a little more on its back."""
    n = _normals(q)
    out = np.zeros(q.shape[:2])
    for size in (2, 5):
        out += ((q - gaussian_filter(q, (size, size, 0), mode=('nearest', 'wrap', 'nearest'))) * n).sum(-1) / size
    return np.clip(1 + out * 85, 0.55, 1.12)


def _normals(q):
    du = np.roll(q, -1, 1) - np.roll(q, 1, 1)
    dv = np.gradient(q, axis=0)
    n = np.cross(du, dv)
    n /= np.maximum(np.linalg.norm(n, axis=2, keepdims=True), 1e-9)
    return n if (n * (q - q.mean((0, 1)))).sum() > 0 else -n


def scarf(person, style):
    q, turn = _laid(person, style)
    q = q + _normals(q) * _folds(turn, np.linspace(0, 1, len(q)), style)[..., None]
    if style == 'draped':  # drawn closer over the crown
        above = np.clip((q[..., 1] - person.rest[person.index('LEye'), 1, 3] - 0.05) / 0.07, 0, 1)
        q[..., 0] *= 1 - 0.11 * above * above * (3 - 2 * above)
    # the skin under the cloth steps back a little, so that a brow or an ear never comes through it
    head_ = person.index('Head')
    rest = person.rest[head_, :3, 3]
    skin = person.of('head')
    away = np.clip((_oval(person, person.p[skin, 0], person.p[skin, 1]) - 0.98) / 0.10, 0, 1) * (person.p[skin, 1] > rest[1] - 0.05) * (person.uv[skin, 0] > 0.3)
    middle = rest + [0, 0.05, 0.03]
    person.p[skin] += (middle - person.p[skin]) * (away * 0.11)[:, None]
    shade = _hollows(q)
    # a turned-in edge at the face and at the hem, so that the cloth is seen to have a thickness
    inner = q[0] + (q[0].mean(0) - q[0]) * [0.03, 0.03, 0] - [0, 0, 0.010]
    lip = q[0] + [0, 0, 0.0035]
    hem = q[-1] - _normals(q)[-1] * 0.006 + (q[-1] - q[-2]) * 0.05
    q = np.concatenate([inner[None], lip[None], q[1:], hem[None]])
    k, a = q.shape[:2]
    n = _normals(q)
    p, n = np.concatenate([q, q[:, :1]], 1), np.concatenate([n, n[:, :1]], 1)  # the seam is doubled for the picture
    u, v = np.meshgrid(np.linspace(0, 1, a + 1), np.linspace(0, 1, k))
    at = lambda i, j: i * (a + 1) + j
    faces = np.array([f for i in range(k - 1) for j in range(a) for f in ((at(i, j), at(i + 1, j), at(i + 1, j + 1)), (at(i, j), at(i + 1, j + 1), at(i, j + 1)))])
    flat = p.reshape(-1, 3)
    out = np.cross(flat[faces[:, 1]] - flat[faces[:, 0]], flat[faces[:, 2]] - flat[faces[:, 0]])
    if (out * n.reshape(-1, 3)[faces[:, 0]]).sum() < 0:
        faces = faces[:, ::-1]
    # it follows the head on top, the neck and shoulders below
    skin = person.of('head', 'body')
    tree = cKDTree(person.p[skin])
    d, i = tree.query(flat, k=12)
    part = np.exp(-(d / 0.04) ** 2) + 1e-6
    w = (person.w[skin][i] * part[..., None]).sum(1) / part.sum(1, keepdims=True)
    w[:, person.index('Head')] += w[:, 6:34].sum(1)  # not the face: a jaw moves under the cloth, not with it
    w[:, 6:34] = 0
    for side in 'LR':  # an arm lifts the cloth on the shoulder only a little
        arm = w[:, person.index(f'{side}_UpperArm')] * 0.6
        w[:, person.index(f'{side}_UpperArm')] -= arm
        w[:, person.index(f'{side}_Clavicle')] += arm
    w = gaussian_filter(w.reshape(k, a + 1, -1), (2.5, 2.5, 0), mode='nearest')
    w[:4] = 0
    w[:4, :, person.index('Head')] = 1
    w = w.reshape(-1, w.shape[-1])
    w[w < 0.02] = 0
    w /= w.sum(1, keepdims=True)
    # what lies under it is not drawn: hair, ears, neck, and the old shawl of the source
    mats, kinds = person.mats, person.tri_mat
    corners = person.p[person.tri]
    mid = corners.mean(1)
    head, eye = person.rest[person.index('Head'), :3, 3], person.rest[person.index('LEye'), :3, 3]
    is_head, is_hair = kinds == mats.index('head'), kinds == mats.index('opacity')
    uv = person.uv[person.tri].mean(1)
    within = _oval(person, corners[..., 0], corners[..., 1]).min(1) < 1.04
    inside_mouth = uv[:, 0] < 0.37
    inside_mouth &= (uv[:, 1] < 0.42) & within & (mid[:, 2] > head[2] + 0.02)
    keep = np.ones(len(person.tri), bool)
    keep[is_head] = ((within & (mid[:, 2] > head[2] + 0.02)) | inside_mouth)[is_head]
    if person.code == 'f202':
        shawl = picture('f202', 'head_color', 256)[np.clip(((1 - uv[:, 1]) * 256).astype(int), 0, 255), np.clip((uv[:, 0] * 256).astype(int), 0, 255)]
        keep[is_head & (shawl.min(1) > 0.5) & (shawl.max(1) - shawl.min(1) < 0.1)] = False
        keep[is_head & ~inside_mouth & ~((np.abs(uv[:, 0] - 0.5) < 0.3) & (uv[:, 1] > 0.478) & (uv[:, 1] < 0.92))] = False
    keep[is_hair & ~((np.abs(mid[:, 1] - eye[1]) < 0.02) & (mid[:, 2] > eye[2] - 0.01) & (np.abs(mid[:, 0]) < 0.06))] = False
    keep[(kinds == mats.index('body')) & _inside(mid, q) & (mid[:, 1] > head[1] - 0.16)] = False
    return dict(p=flat, n=n.reshape(-1, 3), uv=np.column_stack([u.ravel(), 1 - v.ravel()]), w=w, tri=faces, keep=keep, shade=shade)


def _inside(points, q):
    """Is a point well under the cloth? Told by the nearest place of the cloth and the way it looks there."""
    k, a = q.shape[:2]
    du = np.roll(q, -1, 1) - np.roll(q, 1, 1)
    dv = np.gradient(q, axis=0)
    n = np.cross(du, dv)
    n /= np.maximum(np.linalg.norm(n, axis=2, keepdims=True), 1e-9)
    if (n * (q - q.mean((0, 1)))).sum() < 0:
        n = -n
    tree = cKDTree(q[1:].reshape(-1, 3))
    d, i = tree.query(points)
    row = i // a
    depth = ((q[1:].reshape(-1, 3)[i] - points) * n[1:].reshape(-1, 3)[i]).sum(1)
    return (depth > 0.004) & (row > 2) & (row < k - 3) & (d < 0.12)


def scarf_pictures(place, shade):
    """Weave, small creases and the shade in the folds; `shade` is what `scarf` measured on its own shape."""
    w, h = place[2] - place[0], place[3] - place[1]
    rng = np.random.default_rng(3)
    y, x = np.mgrid[0:h, 0:w]
    weave = 0.02 * (np.sin(x * np.pi) + np.sin(y * np.pi)) + gaussian_filter(rng.normal(0, 1, (h, w)), (3, 0.7)) * 0.03
    # small creases: noise drawn out along the cloth and bent, as soft jersey lies
    bend = gaussian_filter(rng.normal(0, 1, (h, w)), (40, 60), mode='wrap')
    bend = (bend / np.abs(bend).max() * 26).astype(int)
    creases = gaussian_filter(rng.normal(0, 1, (h, w)), (4.5, 42), mode='wrap')
    creases = creases[(y + bend + (14 * np.sin(x / w * 2 * np.pi)).astype(int)) % h, x]
    creases = gaussian_filter(creases / creases.std(), 1.2) * np.clip((y / h - 0.06) * 6, 0, 1)
    dy, dx = np.gradient(creases * 1.5)
    n = np.dstack([-dx, dy, np.ones_like(dx)])
    n = n / np.linalg.norm(n, axis=2, keepdims=True) * 0.5 + 0.5
    k, a = shade.shape
    rows, cols = (y / h - 0.02) / 0.96 * (k - 1), ((x / w - 0.02) / 0.96) % 1 * a
    lit = map_coordinates(np.concatenate([shade, shade[:, :1]], 1), [np.clip(rows, 0, k - 1), np.clip(cols, 0, a)], order=1)
    lit = lit * np.clip(1 + creases * 0.035, 0.85, 1.1)
    im = np.repeat(np.clip(0.627 * lit * (1 + weave * 0.6), 0, 1)[..., None], 3, -1).astype('f4')
    m = np.zeros((h, w, 3), 'f4')
    m[..., 1], m[..., 2] = 1, 0.82
    return im, n.astype('f4'), None, m
