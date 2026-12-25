"""
Third step: the movements, for women and for men. Cuts what is needed out of the recordings, takes the way out of a walk
(the engine moves people, the clip only their body), closes what goes round, makes typing, and writes glTF animations.

    CAST_WORK=… python moves.py      ->  backend/resources/office/people/moves.{women,men}{,.more}.glb

What stands in the files beside the turns of the bones: `Pelvis` moves in metres against the place of the figure;
`wrist_L` and `wrist_R` say where the hands are over a table 0.75 m high whose edge is `edge` in front of the hips, so that the
engine can lay them on a table of another measure. `extras` of an animation: loop, pace (metres a second), turn (degrees).
"""
import os

import numpy as np
from scipy.ndimage import gaussian_filter1d
from scipy.spatial.transform import Rotation as R

from glb import Glb
from source import Movement

OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '../../../backend/resources/office/people')
TRUNK = ['Pelvis', 'Spine', 'Spine1', 'Spine2', 'Neck', 'Head']
LIMBS = [f'{s}_{b}' for s in 'LR' for b in ('Clavicle', 'UpperArm', 'Forearm', 'Hand', 'Thigh', 'Calf', 'Foot', 'Toe0')]
FINGERS = [f'{s}_Finger{n}{k}' for s in 'LR' for n in range(5) for k in ('', '1', '2')]
BONES = TRUNK + LIMBS + FINGERS
PARENT = {'Spine': 'Pelvis', 'Spine1': 'Spine', 'Spine2': 'Spine1', 'Neck': 'Spine2', 'Head': 'Neck'}
for s in 'LR':
    PARENT |= {f'{s}_Clavicle': 'Neck', f'{s}_UpperArm': f'{s}_Clavicle', f'{s}_Forearm': f'{s}_UpperArm', f'{s}_Hand': f'{s}_Forearm', f'{s}_Thigh': 'Spine', f'{s}_Calf': f'{s}_Thigh', f'{s}_Foot': f'{s}_Calf', f'{s}_Toe0': f'{s}_Foot'}
    for n in range(5):
        PARENT |= {f'{s}_Finger{n}': f'{s}_Hand', f'{s}_Finger{n}1': f'{s}_Finger{n}', f'{s}_Finger{n}2': f'{s}_Finger{n}1'}
FIRST = {'stand', 'sit_table', 'sit_chair', 'type'}  # what the first picture may show; the rest follows


class Clip:
    """Turns of the bones against their parents, and the place of the hips, at `fps` pictures a second."""

    def __init__(self, turns, hips, fps, bones=BONES, **extras):
        self.turns, self.hips, self.fps, self.bones, self.extras, self.wrists = turns, hips, fps, list(bones), extras, None

    def part(self, a, b):
        return Clip(self.turns[a:b].copy(), self.hips[a:b].copy(), self.fps, self.bones, **self.extras)

    def at(self, fps, speed=1.0):
        """The same at another number of pictures, perhaps a little faster."""
        n = len(self.hips)
        count = max(2, int(round((n - 1) / self.fps / speed * fps)) + 1)
        t = np.linspace(0, n - 1, count)
        i = np.minimum(t.astype(int), n - 2)
        f = (t - i)[:, None]
        q = self.turns[i] * (1 - f[..., None]) + self.turns[i + 1] * f[..., None]
        q /= np.linalg.norm(q, axis=-1, keepdims=True)
        return Clip(q, self.hips[i] * (1 - f) + self.hips[i + 1] * f, fps, self.bones, **self.extras)

    def closed(self, seconds=0.6):
        """The end goes over into the beginning."""
        k = min(int(seconds * self.fps), len(self.hips) // 3)
        q, h = self.turns, self.hips
        # both ends move to their middle, so that neither side is bent alone
        d_h = h[-1] - h[0]
        dq = (R.from_quat(q[-1]) * R.from_quat(q[0]).inv()).as_rotvec()
        fall = lambda n: (0.5 * (1 + np.cos(np.linspace(0, np.pi, n))))
        g = np.zeros(len(h))
        g[:k] += 0.5 * fall(k)
        g[-k:] -= 0.5 * fall(k)[::-1]
        for n in range(len(h)):
            if g[n]:
                h[n] += d_h * g[n]
                q[n] = (R.from_rotvec(dq * g[n]) * R.from_quat(q[n])).as_quat()
        self.turns, self.hips = _even(q), h
        self.extras['loop'] = True
        return self

    def world(self, rest):
        """Places of the bones: `[picture][bone] -> 4x4`."""
        out = {}
        n = len(self.hips)
        for i, b in enumerate(self.bones):
            m = np.tile(np.eye(4), (n, 1, 1))
            m[:, :3, :3] = R.from_quat(self.turns[:, i]).as_matrix()
            m[:, :3, 3] = self.hips if b == 'Pelvis' else rest[b]
            out[b] = m if b == 'Pelvis' else out[PARENT[b]] @ m
        return out


def _even(q):
    q = q.copy()
    for i in range(1, len(q)):
        flip = (q[i] * q[i - 1]).sum(-1) < 0
        q[i][flip] *= -1
    q[:, (q[0, :, 3] < 0)] *= -1
    return q


def taken(name):
    m = Movement(name)
    at = {b: m.at[:, m.bones.index(b)] for b in BONES}
    turns = np.stack([R.from_matrix((np.linalg.inv(at[PARENT[b]]) @ at[b])[:, :3, :3] if b in PARENT else at[b][:, :3, :3]).as_quat() for b in BONES], 1)
    rest = {b: (np.linalg.inv(at[PARENT[b]][0]) @ at[b][0])[:3, 3] for b in BONES if b in PARENT}
    return Clip(_even(turns), at['Pelvis'][:, :3, 3].copy(), m.fps), rest


def best_loop(clip, shortest, longest):
    """The stretch whose end is most like its beginning, in place and in speed."""
    n = len(clip.hips)
    feature = np.concatenate([clip.turns[:, :22].reshape(n, -1), clip.hips * 4], 1)
    speed = np.gradient(feature, axis=0) * 6
    f = np.concatenate([feature, speed], 1)[::3]
    lo, hi = int(shortest * clip.fps / 3), int(longest * clip.fps / 3)
    d = ((f[:, None] - f[None]) ** 2).sum(-1)
    k = np.arange(len(f))
    d[(k[None] - k[:, None] < lo) | (k[None] - k[:, None] > hi)] = 1e9
    a, b = np.unravel_index(d.argmin(), d.shape)
    return clip.part(a * 3, b * 3 + 1)


def yaw(clip):
    m = R.from_quat(clip.turns[:, 0]).as_matrix()
    side = m[:, :3, 2]  # the third axis of the hips lies across
    return np.unwrap(np.arctan2(side[:, 0], side[:, 2]))


def turned(clip, angle):
    r = R.from_euler('y', angle)
    clip.turns[:, 0] = (r * R.from_quat(clip.turns[:, 0])).as_quat()
    clip.hips = r.apply(clip.hips)
    clip.turns = _even(clip.turns)
    return clip


def leaned(clip, bone, axis, degrees):
    i = clip.bones.index(bone)
    clip.turns[:, i] = (R.from_quat(clip.turns[:, i]) * R.from_euler(axis, degrees, degrees=True)).as_quat()


def reach(shoulder, elbow, wrist, target, pole):
    """Two turns that bring a wrist to a place, the elbow towards `pole`: new places of elbow and wrist."""
    a, b = np.linalg.norm(elbow - shoulder), np.linalg.norm(wrist - elbow)
    to = target - shoulder
    d = np.clip(np.linalg.norm(to), abs(a - b) + 0.01, (a + b) * 0.995)
    to = to / np.linalg.norm(to)
    along = (a * a - b * b + d * d) / (2 * d)
    off = np.sqrt(max(a * a - along * along, 0))
    pole = pole - to * (pole @ to)
    pole /= np.linalg.norm(pole)
    return shoulder + to * along + pole * off, shoulder + to * d


def hands_set(clip, rest, targets, frames):
    """Puts both hands where they should be (place and turn at every picture)."""
    w = clip.world(rest)
    for s in 'LR':
        k = {b: clip.bones.index(f'{s}_{b}') for b in ('UpperArm', 'Forearm', 'Hand')}
        for f in range(frames):
            up, fore, hand = (w[f'{s}_{b}'][f] for b in ('UpperArm', 'Forearm', 'Hand'))
            place, turn = targets[s][0][f], targets[s][1][f]
            pole = np.array([0.55 if s == 'L' else -0.55, -0.8, -0.35])
            elbow, wrist = reach(up[:3, 3], fore[:3, 3], hand[:3, 3], place, pole)

            def aim(m, a, b):
                r, _ = R.align_vectors([b / np.linalg.norm(b)], [a / np.linalg.norm(a)])
                return r.as_matrix() @ m
            up_r = aim(up[:3, :3], fore[:3, 3] - up[:3, 3], elbow - up[:3, 3])
            fore_r = up_r @ (up[:3, :3].T @ fore[:3, :3])
            fore_r = aim(fore_r, fore_r[:, 0], wrist - elbow)
            # the forearm takes half of the roll of the hand, as an arm does
            roll = fore_r.T @ turn
            twist = np.arctan2(roll[2, 1] - roll[1, 2], roll[1, 1] + roll[2, 2])
            fore_r = fore_r @ R.from_euler('x', twist * 0.55).as_matrix()
            parent = w[f'{s}_Clavicle'][f][:3, :3]
            clip.turns[f, k['UpperArm']] = R.from_matrix(parent.T @ up_r).as_quat()
            clip.turns[f, k['Forearm']] = R.from_matrix(up_r.T @ fore_r).as_quat()
            clip.turns[f, k['Hand']] = R.from_matrix(fore_r.T @ turn).as_quat()
    clip.turns = _even(clip.turns)


def typing(sit, rest, man, seconds=13.0, fps=20):
    """Hands at a keyboard, in runs of letters with short rests; now and then the right hand goes to the mouse and back."""
    base = sit.at(fps)
    n = int(seconds * fps)
    base = base.part(0, min(n + 1, len(base.hips)))
    n = len(base.hips)
    rng = np.random.default_rng(11 if man else 23)
    t = np.arange(n) / fps
    leaned(base, 'Spine1', 'z', -2)
    # when letters fall: runs, rests, and a stretch at the mouse
    mouse = np.clip(np.minimum((t - 7.6) / 0.55, (11.0 - t) / 0.55), 0, 1)
    mouse = mouse * mouse * (3 - 2 * mouse)
    going = np.zeros(n)
    at = 0.35
    while at < t[-1] - 0.5:
        run = rng.uniform(1.0, 2.3)
        going[(t >= at) & (t < at + run)] = 1
        at += run + rng.uniform(0.25, 0.7)
    curl = {(f, j): v for f in range(1, 5) for j, v in (('', 24 + 3 * abs(f - 2)), ('1', 34), ('2', 20))}
    keyboard, height = 0.40 if man else 0.28, 0.792  # so far from the edge of the table that was recorded
    targets = {}
    for s, sign in (('L', 1), ('R', -1)):
        wander = gaussian_filter1d(rng.normal(0, 1, (n, 3)), fps * 0.28, axis=0, mode='wrap') * np.array([0.030, 0.006, 0.018]) * 1.4
        x = np.full(n, 0.098 * sign)
        place = np.column_stack([x, np.full(n, height), np.full(n, keyboard)]) + wander * going[:, None]
        way = np.tile(np.array([-0.20 * sign, 0.02, 1.0]), (n, 1))
        if s == 'R':
            place = place * (1 - mouse[:, None]) + (np.array([-0.27, height - 0.006, keyboard + 0.02]) + wander * 0.9) * mouse[:, None]
            place[:, 1] += np.sin(mouse * np.pi) * 0.022
            way += np.array([0.12, 0, 0]) * mouse[:, None]
        way /= np.linalg.norm(way, axis=1, keepdims=True)
        down = np.tile([0.10 * -sign, -1.0, 0.03], (n, 1))
        down -= way * (down * way).sum(1, keepdims=True)
        down /= np.linalg.norm(down, axis=1, keepdims=True)
        third = np.cross(way, down)
        targets[s] = (place, np.stack([way, down, third], 2))
        for f in range(1, 5):
            taps = np.zeros(n)
            when = 0.4 + rng.uniform(0, 0.4)
            while when < t[-1] - 0.3:
                if going[min(int(when * fps), n - 1)] and not (s == 'R' and mouse[min(int(when * fps), n - 1)] > 0.02):
                    taps += np.exp(-((t - when) / 0.055) ** 2) * rng.uniform(0.6, 1)
                when += rng.uniform(0.28, 0.75)
            for j in ('', '1', '2'):
                i = base.bones.index(f'{s}_Finger{f}{j}')
                q0 = R.from_euler('zy', [curl[f, j], (f - 2.4) * -3.2 * sign if j == '' else 0], degrees=True)
                lift = {'': -7, '1': 4, '2': 0}[j] * going + {'': 19, '1': 5, '2': 0}[j] * taps
                if s == 'R':
                    lift = lift * (1 - mouse) + {'': -8, '1': -10, '2': -6}[j] * mouse
                    if f == 1:
                        lift += {'': 9, '1': 4, '2': 0}[j] * np.exp(-((t - 9.6) / 0.07) ** 2)
                base.turns[:, i] = (q0 * R.from_euler('z', np.reshape(lift, (-1, 1)), degrees=True)).as_quat()
    hands_set(base, rest, targets, n)
    return base.closed(0.4)


def writing(sit, rest, man, fps=16):
    """A pen over a sheet: four lines, a stop to think after the second, and back to the first."""
    base = sit.at(fps)
    n = min(int(12.0 * fps) + 1, len(base.hips))
    base = base.part(0, n)
    n = len(base.hips)
    t = np.arange(n) / fps
    leaned(base, 'Spine1', 'z', -4)
    edge = 0.26 if man else 0.14
    # how far along its line the pen is: lines of 1.9 s, 0.5 s to the next, a rest in the middle
    x, line, down = np.zeros(n), np.zeros(n), np.zeros(n)
    at = 0.4
    for k in range(4):
        on = np.clip((t - at) / 1.9, 0, 1)
        x += on
        line += np.clip((t - at - 1.9) / 0.5, 0, 1) if k < 3 else 0
        down[(t >= at) & (t < at + 1.9)] = 1
        x -= np.clip((t - at - 1.9) / 0.5, 0, 1)
        at += 1.9 + 0.5 + (1.6 if k == 1 else 0)
    down = gaussian_filter1d(down, fps * 0.12)
    back = np.clip((t - (t[-1] - 0.7)) / 0.6, 0, 1)
    line = line * (1 - back)
    small = lambda f, p: np.sin(2 * np.pi * f * t + p) * down
    targets = {}
    right = np.column_stack([-0.055 - 0.115 * x, 0.785 + 0.006 * (1 - down), edge + 0.125 - 0.011 * line]) + np.column_stack([small(3.1, 0) * 0.0022, small(4.3, 1) * 0.0012, small(3.7, 2) * 0.0035])
    left = np.column_stack([np.full(n, 0.175), np.full(n, 0.781), np.full(n, edge + 0.115)])
    for s, place, way, palm in (('L', left, [-0.62, -0.02, 0.80], [0.0, -1.0, 0.05]), ('R', right, [0.42, -0.10, 0.90], [0.62, -0.78, 0.0])):
        way, palm = np.array(way) / np.linalg.norm(way), np.array(palm)
        palm = palm - way * (palm @ way)
        palm /= np.linalg.norm(palm)
        targets[s] = (gaussian_filter1d(place, 0.6, axis=0), np.tile(np.column_stack([way, palm, np.cross(way, palm)]), (n, 1, 1)))
        grip = {1: (46, 42, 14), 2: (54, 46, 20), 3: (64, 56, 26), 4: (70, 60, 28)} if s == 'R' else {f: (9 + 2 * f, 14, 8) for f in range(1, 5)}
        for f, bends in grip.items():
            for j, bend in zip(('', '1', '2'), bends):
                move = small(3.3, f) * (3 if s == 'R' and f < 3 else 0)
                base.turns[:, base.bones.index(f'{s}_Finger{f}{j}')] = R.from_euler('z', np.reshape(bend + move, (-1, 1)), degrees=True).as_quat()
    hands_set(base, rest, targets, n)
    return base.closed(0.4)


def wrists_of(clip, rest):
    w = clip.world(rest)
    clip.wrists = {s: w[f'{s}_Hand'][:, :3, 3] for s in 'LR'}
    return clip


def one_kind(s):
    man = s == 'm'
    clips = {}
    stand, rest = taken(f'{s}_idle_neutral_01')
    zero = yaw(stand)[0]
    straight = lambda name: (lambda c: turned(c[0], -(yaw(c[0])[0] - zero)))(taken(name))
    clips['stand'] = stand.at(12).closed()

    walk = straight(f'{s}_walk_neutral')
    n = len(walk.hips)
    way = np.linspace(0, 1, n)[:, None] * (walk.hips[-1] - walk.hips[0]) * [1, 0, 1]
    walk.hips -= way + walk.hips.mean(0) * [1, 0, 1] - way.mean(0)
    walk.extras['pace'] = round(float(np.linalg.norm(way[-1]) / ((n - 1) / walk.fps)), 4)
    walk = walk.at(30).closed(0.2)
    # when one foot stands and the other comes beside it: there a walk can begin and end
    w = walk.world(rest)
    ahead = (w['L_Foot'] - w['R_Foot'])[:, 2, 3]
    k = np.where(np.diff(np.sign(ahead)) != 0)[0]
    walk.extras['pass'] = [round(float((i + ahead[i] / (ahead[i] - ahead[i + 1])) / walk.fps), 3) for i in k][:2]
    clips['walk'] = walk

    for side, sign in (('left', 1), ('right', -1)):
        c = straight(f'{s}_turn_{side}_90')
        a = yaw(c) - yaw(c)[0]
        inside = np.where((np.abs(a) > np.pi / 2 * 0.03) & (np.abs(a) < np.pi / 2 * 0.97))[0]
        c = c.part(inside[0], inside[-1] + 1)
        a = yaw(c)
        even = np.linspace(a[0], a[-1], len(a))
        r = R.from_euler('y', -(even - zero)[:, None])
        c.turns[:, 0] = (r * R.from_quat(c.turns[:, 0])).as_quat()
        c.hips = r.apply(c.hips * [1, 0, 1]) * [1, 0, 1] + c.hips * [0, 1, 0]
        c.turns = _even(c.turns)
        c.extras['turn'] = round(float(np.degrees(abs(even[-1] - even[0])) / ((len(a) - 1) / c.fps)), 1)
        clips[f'turn_{side}'] = c.at(24).closed(0.25)

    down = straight(f'{s}_sit_down_chair_01')
    speed = np.linalg.norm(np.gradient(down.hips, axis=0), axis=1) * down.fps
    busy = np.where(speed > 0.05)[0]
    down = down.part(max(busy[0] - 6, 0), min(busy[-1] + 10, len(down.hips)))
    back = down.hips[-1] * [1, 0, 1]
    down.hips -= back
    down.extras['back'] = round(float(-back[2]), 4)
    clips['sit_down'] = down.at(20, 1.12 if man else 1.25)
    up = straight(f'{s}_sit_stand_up_chair_01')
    speed = np.linalg.norm(np.gradient(up.hips, axis=0), axis=1) * up.fps
    busy = np.where(speed > 0.05)[0]
    up = up.part(max(busy[0] - 4, 0), min(busy[-1] + 8, len(up.hips)))
    up.hips -= up.hips[0] * [1, 0, 1]
    up.extras['back'] = round(float(up.hips[-1, 2]), 4)
    clips['stand_up'] = up.at(20, 1.08)

    table = best_loop(straight(f'{s}_sit_table_idle_neutral_02'), 10, 16)
    clips['sit_table'] = wrists_of(table.at(12).closed(), rest)
    clips['sit_chair'] = best_loop(straight(f'{s}_sit_chair_idle_neutral_01'), 9, 15).at(12).closed()
    clips['type'] = wrists_of(typing(straight(f'{s}_sit_table_idle_neutral_02'), rest, man), rest)
    think = straight(f'{s}_sit_table_gestic_thoughtful')
    n = len(think.hips)
    clips['read'] = wrists_of(best_loop(think.part(int(n * 0.3), int(n * 0.74)), 4, 7).at(12).closed(), rest)
    clips['write'] = wrists_of(writing(straight(f'{s}_sit_table_idle_neutral_02'), rest, man), rest)
    clips['wait'] = wrists_of(straight(f'{s}_sit_table_idle_look_around').at(12).closed(), rest)
    clips['listen'] = best_loop(straight(f'{s}_gestic_listen_neutral_01'), 11, 18).at(12).closed()
    talk = straight(f'{s}_gestic_talk_neutral_0{2 if man else 1}')
    clips['talk'] = wrists_of(best_loop(talk.part(40, len(talk.hips) - 40), 13, 20).at(15).closed(), rest)
    think = straight(f'{s}_gestic_thoughtful_01')
    n = len(think.hips)
    clips['consider'] = best_loop(think.part(int(n * 0.28), int(n * 0.76)), 3.5, 7).at(12).closed()
    return clips, rest


def saved(clips, path, only):
    g = Glb(extras={'table': 0.75})
    nodes = {b: g.node(name=b) for b in BONES + ['wrist_L', 'wrist_R']}
    for name, c in clips.items():
        if (name in FIRST) != only:
            continue
        n = len(c.hips)
        t = (np.arange(n) / c.fps).astype('f4')
        times = {1: g.accessor(t, bounds=True)}
        times[3] = g.accessor(t[::3] if (n - 1) % 3 == 0 else np.append(t[::3], t[-1]), bounds=True)
        times[0] = g.accessor(t[:1], bounds=True)
        channels, samplers = [], []

        def track(node, path_, values, step, normalized):
            v = values[:1] if step == 0 else (values if step == 1 else (values[::3] if (n - 1) % 3 == 0 else np.concatenate([values[::3], values[-1:]])))
            samplers.append({'input': times[step], 'output': g.accessor(v, normalized), 'interpolation': 'LINEAR'})
            channels.append({'sampler': len(samplers) - 1, 'target': {'node': nodes[node], 'path': path_}})
        for i, b in enumerate(c.bones):
            q = c.turns[:, i]
            apart = np.degrees(2 * np.arccos(np.clip(np.abs((q * q[:1]).sum(1)), 0, 1))).max()
            slow = b in FINGERS or b.endswith('Toe0') or (c.extras.get('loop') and 'Thigh Calf Foot'.find(b[2:]) >= 0 and name not in ('walk', 'turn_left', 'turn_right'))
            step = 0 if apart < 0.8 else (3 if slow and name not in ('type', 'write') and n > 12 else 1)
            track(b, 'rotation', np.round(q * 32767).astype('i2'), step, True)
        track('Pelvis', 'translation', np.round(c.hips / 2 * 32767).astype('i2'), 1, True)
        for s, w in (c.wrists or {}).items():
            track(f'wrist_{s}', 'translation', np.round(w / 2 * 32767).astype('i2'), 1, True)
        g.put('animations', {'name': name, 'channels': channels, 'samplers': samplers, 'extras': c.extras})
    g.save(path)


if __name__ == '__main__':
    os.makedirs(OUT, exist_ok=True)
    for s, kind in (('f', 'women'), ('m', 'men')):
        clips, rest = one_kind(s)
        for name, c in clips.items():
            print(kind, name, f'{(len(c.hips) - 1) / c.fps:.1f}s', c.extras)
        saved(clips, f'{OUT}/moves.{kind}.glb', True)
        saved(clips, f'{OUT}/moves.{kind}.more.glb', False)
        np.savez(f"{os.environ['CAST_WORK']}/out/clips_{kind}.npz", rest=rest, **{k: np.array([c], object) for k, c in clips.items()})
        print(kind, [os.path.getsize(f'{OUT}/moves.{kind}{x}.glb') // 1024 for x in ('', '.more')], 'KB')
