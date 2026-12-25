"""Every kind of furniture of `backend/resources/office/furniture.json`, and the chairs at its seats.

A piece stands around the origin on the floor and looks to the front (z). Whoever works at a desk sits behind it and
looks to the front too, so a screen turns its back to the front. What lies on a desk is a set of its own: a desk and a
set are put together from the seed of the piece, so that not every desk is the same.
"""
import math

WHITE, WARM, BRONZE, BLACK, NAVY = '#efece6', '#cdc6bb', '#4a423b', '#23262c', '#22344f'
BRASS, STEEL, PAPER, STONE = '#b8935a', '#b4b7ba', '#f6f3ec', '#d9d3c8'
METAL = {'metal': 0.9, 'rough': 0.35}
DYED = {'dyed': 1, 'rough': 0.95}
HIDE = {'mat': 'plain', 'rough': 0.42}
SEAT = 0.47  # the height one sits at, on every chair


def rounded(w, d, r, n=5):
    out = []
    for cx, cz, a in ((w / 2 - r, d / 2 - r, 0), (w / 2 - r, -d / 2 + r, 90), (-w / 2 + r, -d / 2 + r, 180), (-w / 2 + r, d / 2 - r, 270)):
        out += [(cx + r * math.sin(math.radians(a + 90 * k / n)), cz + r * math.cos(math.radians(a + 90 * k / n))) for k in range(n + 1)]
    return out


def boat(w, d, waist, n=10):
    """A long table a little wider in the middle."""
    side = [(-w / 2 + w * k / n, d / 2 - waist * (2 * k / n - 1) ** 2) for k in range(n + 1)]
    return side + [(-x, -z) for x, z in side]


# -- chairs -------------------------------------------------------------------------------------------------------------

def star(s, legs, reach, y, tone, castors=True, **metal):
    for k in range(legs):
        with s.at(turn=360 / legs * k + 18):
            s.tube([(0, y + 0.03, 0.02), (0, y + 0.02, reach * 0.5), (0, y - 0.005, reach)], 0.016, sides=s.pick(6, 4), tone=tone, **metal)
            if castors:
                with s.at(0, 0.03, reach, roll=90):
                    s.rod(0.028, 0.034, y=-0.017, sides=s.pick(12, 6), tone=BLACK, rough=0.6)


def bent_back(w, low, high, lean, curve, foot=-0.2, taper=0.12):
    def at(u, v):
        x = (u - 0.5) * w * (1 - taper * v * v)
        y = low + (high - low) * v
        z = foot - lean * v + curve * (2 * u - 1) ** 2 + 0.025 * math.sin(math.pi * v)
        return x, y - 0.03 * (2 * u - 1) ** 2 * v, z
    return at


def chair_task(s):
    star(s, 5, 0.29, 0.075, '#2d3036', rough=0.45)
    s.rod(0.024, 0.32, y=0.09, tone=STEEL, **METAL)
    s.box(0.2, 0.05, 0.26, y=0.375, tone=BLACK, edge=0.012)
    s.cushion(0.49, 0.075, 0.47, y=SEAT - 0.075, z=0.01, r=0.034, puff=0.008, **DYED)
    s.shell(bent_back(0.46, 0.58, 1.0, 0.09, 0.05, -0.21), 8, 7, 0.032, **DYED)
    s.tube([(0, 0.4, -0.1), (0, 0.42, -0.27), (0, 0.72, -0.3)], 0.017, round_=0.09, tone='#2d3036', rough=0.45)
    for x in (-0.275, 0.275):
        s.tube([(x * 0.7, 0.39, -0.02), (x, 0.4, -0.02), (x, 0.65, -0.03)], 0.012, round_=0.05, sides=s.pick(6, 4), tone='#2d3036', rough=0.45)
        s.box(0.065, 0.022, 0.24, x, 0.65, 0.0, tone=BLACK, edge=0.01, rough=0.7)


def chair_exec(s):
    star(s, 5, 0.31, 0.075, STEEL, **METAL)
    s.rod(0.026, 0.32, y=0.09, tone=STEEL, **METAL)
    s.box(0.24, 0.05, 0.28, y=0.37, tone=BLACK, edge=0.012)
    hide = {'tone': '#3a2a20', **HIDE}
    s.cushion(0.53, 0.1, 0.5, y=SEAT - 0.1, z=0.01, r=0.045, puff=0.012, **hide)
    for k, (low, high) in enumerate(((0.55, 0.76), (0.765, 0.98), (0.985, 1.2))):
        z = -0.215 - 0.045 * k
        s.shell(bent_back(0.51 - 0.02 * k, low, high, 0.045, 0.05, z, taper=0.03), 8, 5, 0.05, **hide)
    s.tube([(0, 0.4, -0.08), (0, 0.41, -0.3), (0, 0.95, -0.36)], 0.02, round_=0.1, tone=STEEL, **METAL)
    for x in (-0.3, 0.3):
        s.tube([(x * 0.6, 0.39, 0.1), (x, 0.4, 0.1), (x, 0.66, 0.12), (x, 0.66, -0.24)], 0.012, round_=0.05, sides=s.pick(6, 4), tone=STEEL, **METAL)
        s.box(0.055, 0.025, 0.28, x, 0.665, -0.04, edge=0.011, **hide)


def chair_meet(s):
    star(s, 4, 0.3, 0.04, '#3b3f46', castors=False, metal=0.7, rough=0.4)
    s.rod(0.022, 0.33, y=0.05, tone='#3b3f46', metal=0.7, rough=0.4)
    s.cushion(0.5, 0.07, 0.48, y=SEAT - 0.07, z=0.01, r=0.033, puff=0.008, **DYED)

    def tub(u, v):
        a = (u - 0.5) * math.radians(215)
        wide, deep = 0.27, 0.255
        up = 0.43 + (0.22 + 0.2 * math.cos(a / 1.25) ** 2) * v
        return (wide + 0.018 * v) * math.sin(a), up, -(deep + 0.03 * v) * math.cos(a) + 0.02
    s.shell(tub, 14, 5, -0.03, **DYED)


def chair_guest(s):
    leg = {'mat': 'walnut', 'rough': 0.5}
    for x in (-0.25, 0.25):
        s.tube([(x, 0, 0.22), (x, 0.64, 0.19), (x, 0.665, -0.19), (x * 0.96, 0, -0.27)], 0.016, round_=0.06, sides=s.pick(8, 4), **leg)
        s.box(0.045, 0.018, 0.36, x, 0.66, 0.0, edge=0.008, **leg)
    for z in (0.19, -0.2):
        s.box(0.5, 0.035, 0.022, z=z, y=0.35, edge=0.006, **leg)
    s.cushion(0.48, 0.095, 0.48, y=SEAT - 0.095, z=0.0, r=0.042, puff=0.012, **DYED)
    s.shell(bent_back(0.48, 0.5, 0.84, 0.08, 0.045, -0.2, taper=0.05), 8, 5, 0.05, **DYED)


def chair_shell(s):
    for k in range(4):
        with s.at(turn=45 + 90 * k):
            s.tube([(0, 0.43, 0.08), (0, 0.0, 0.29)], 0.014, sides=s.pick(8, 4), mat='oak', rough=0.5)

    def bowl(u, v):
        side = 2 * u - 1
        if v < 0.5:
            t = v / 0.5
            return side * (0.2 + 0.03 * t), 0.455 + 0.02 * side * side + 0.012 * (1 - t) ** 3 * -1, 0.22 - 0.4 * t
        t = (v - 0.5) / 0.5
        return side * (0.235 - 0.03 * t), 0.455 + 0.02 * side * side + 0.38 * t, -0.18 - 0.09 * math.sin(t * 1.5) + 0.055 * side * side * t
    s.shell(bowl, 8, 12, -0.018, tone=WHITE, mat='plain', rough=0.5)
    s.cushion(0.36, 0.03, 0.34, y=0.445, z=0.01, r=0.014, puff=0.004, **DYED)


# -- desks --------------------------------------------------------------------------------------------------------------

def drawers(s, x, z, h, front, **how):
    s.box(0.4, h - 0.04, 0.52, x, 0.03, z, edge=0.008, **{'tone': WHITE, 'rough': 0.5, **how})
    n = 3
    for k in range(n):
        s.box(0.376, (h - 0.075) / n - 0.008, 0.014, x, 0.045 + k * (h - 0.07) / n, z - 0.263, edge=0.003, **front)
        if s.fine:
            s.box(0.12, 0.008, 0.014, x, 0.045 + (k + 0.82) * (h - 0.07) / n, z - 0.276, edge=0, tone=BRONZE, **METAL)


def screen_low(s, w=1.56):
    """The low cloth screen at the front edge."""
    s.box(w, 0.36, 0.028, 0, 0.72, 0.375, mat='cloth', edge=0.012, **DYED)


def desk_oak(s):
    s.box(1.6, 0.028, 0.72, y=0.712, z=-0.035, mat='oak', edge=0.006, rough=0.5)
    for x in (-0.74, 0.74):
        s.box(0.045, 0.71, 0.03, x, 0, 0.27, tone=WHITE, edge=0.006, rough=0.45)
        s.box(0.045, 0.71, 0.03, x, 0, -0.34, tone=WHITE, edge=0.006, rough=0.45)
        s.box(0.045, 0.03, 0.6, x, 0.68, -0.035, tone=WHITE, edge=0.006, rough=0.45)
    s.box(1.44, 0.05, 0.02, 0, 0.65, 0.25, tone=WHITE, edge=0.004)
    s.box(1.1, 0.06, 0.14, 0, 0.6, 0.18, tone=WARM, edge=0.01)
    drawers(s, 0.5, -0.02, 0.56, {'mat': 'oak', 'rough': 0.5})
    screen_low(s)


def desk_walnut(s):
    s.box(1.6, 0.03, 0.72, y=0.71, z=-0.035, mat='walnut', edge=0.006, rough=0.45)
    for x in (-0.7, 0.7):
        s.tube([(x, 0.7, 0.26), (x, 0.012, 0.29), (x, 0.012, -0.36), (x, 0.7, -0.33)], 0.017, round_=0.05, sides=s.pick(8, 4), tone=BRONZE, metal=0.6, rough=0.45)
    s.box(1.36, 0.04, 0.02, 0, 0.665, 0.26, tone=BRONZE, metal=0.6, rough=0.45, edge=0.004)
    drawers(s, -0.45, -0.02, 0.56, {'mat': 'walnut', 'rough': 0.45}, tone='#3c3732')
    screen_low(s)


def desk_white(s):
    s.box(1.6, 0.026, 0.72, y=0.714, z=-0.035, tone='#f3f0ea', edge=0.006, rough=0.35)
    s.box(1.59, 0.012, 0.71, y=0.703, z=-0.035, mat='oak', edge=0, rough=0.5)
    for x in (-0.72, 0.72):
        for z, lean in ((0.24, 0.05), (-0.31, -0.05)):
            s.tube([(x * 0.97, 0.705, z), (x, 0, z + lean)], 0.021, sides=s.pick(8, 5), mat='oak', rough=0.5)
        s.box(0.03, 0.04, 0.5, x * 0.97, 0.66, -0.035, mat='oak', edge=0.005, rough=0.5)
    s.box(1.36, 0.04, 0.024, 0, 0.66, 0.24, mat='oak', edge=0.005, rough=0.5)
    drawers(s, 0.48, -0.02, 0.56, {'tone': WHITE, 'rough': 0.4}, tone=WARM)
    screen_low(s)


def monitor(s, x, z, turn, w=0.56, y=0.74, kind=0):
    """A screen that looks back to whoever sits behind the desk (turn 180 looks to the front)."""
    h = w * 0.58
    with s.at(x, y, z, turn=180 + turn):
        s.box(0.2, 0.008, 0.15, z=-0.02, tone='#33373e', edge=0.003, metal=0.6, rough=0.4)
        s.box(0.035, 0.2, 0.014, y=0.005, z=-0.05, tone='#33373e', edge=0.003, metal=0.6, rough=0.4)
        with s.at(0, 0.13, 0, tilt=-4):
            s.box(w, h, 0.018, z=-0.012, tone='#2b2e34', edge=0.005, rough=0.4)
            s.box(w - 0.016, h - 0.016, 0.003, y=0.008, z=-0.002, tone='#dfe7ee', edge=0, rough=0.25, glow=0.35)
            if not s.fine:
                s.box(w * 0.26, h - 0.016, 0.002, -w * 0.36, 0.008, 0.0004, tone='#27405f', edge=0, rough=0.25, glow=0.35)
                return
            # a page that is being worked on: a column at the side, lines, a figure
            s.box(w * 0.2, h - 0.016, 0.001, -w * 0.385, 0.008, 0.0003, tone='#27405f', edge=0, rough=0.25, glow=0.35)
            ink = {'edge': 0, 'rough': 0.25, 'glow': 0.35}
            for k in range(5):
                s.box(w * (0.1 + 0.03 * ((k * 7) % 3)), 0.007, 0.001, -w * 0.39, h * (0.76 - 0.12 * k), 0.0008, tone='#7f95ad', **ink)
            if kind == 0:
                for k in range(8):
                    s.box(w * 0.05, h * (0.14 + 0.05 * ((k * 5) % 7)), 0.001, w * (-0.2 + 0.085 * k), h * 0.14, 0.0004, tone='#3f8f88' if k % 3 else '#c79a4b', **ink)
                s.box(w * 0.4, 0.012, 0.001, -w * 0.04, h * 0.82, 0.0004, tone='#6b7d90', **ink)
            else:
                for k in range(9):
                    s.box(w * (0.35 + 0.08 * ((k * 5) % 4)), 0.009, 0.001, w * (-0.24 + (0.35 + 0.08 * ((k * 5) % 4)) / 2), h * (0.84 - 0.085 * k), 0.0004, tone='#53657a' if k % 4 else '#3f8f88', **ink)


def keyboard(s, x=0, z=-0.2, y=0.74):
    with s.at(x, y, z):
        s.box(0.42, 0.014, 0.13, tone='#d5d3ce', edge=0.004, rough=0.5)
        if s.fine:
            for r in range(4):
                s.box(0.395, 0.005, 0.022, y=0.013, z=-0.044 + 0.028 * r, tone='#efede8', edge=0.002, seg=1, rough=0.6)
        s.cushion(0.058, 0.03, 0.1, 0.31, 0, 0.005, r=0.014, puff=0.004, n=s.pick(3, 1), mat='plain', tone='#e8e6e1', rough=0.4)


def papers(s, x, z, turn=8, n=3, y=0.74):
    with s.at(x, y, z, turn=turn):
        for k in range(s.pick(n, 1)):
            with s.at(0.006 * k, 0.004 * k, -0.004 * k, turn=5 * k):
                s.box(0.21, 0.004 if s.fine else 0.01, 0.297, tone=PAPER, edge=0, rough=0.9)
                if s.fine and k == n - 1:
                    for r in range(7):
                        s.box(0.15 - 0.03 * (r % 3 == 2), 0.0008, 0.006, -0.012 * (r % 3 == 2), 0.004, -0.1 + 0.03 * r, tone='#8d95a0', edge=0, rough=0.9)


def cup(s, x, z, tone='#e9e5dd', y=0.74):
    with s.at(x, y, z):
        s.lathe([(0, 0), (0.03, 0), (0.038, 0.02), (0.04, 0.085), (0.034, 0.085), (0.033, 0.07), (0, 0.068)], sides=s.pick(16, 7), tone=tone, rough=0.35)
        if s.fine:
            s.rod(0.033, 0.002, y=0.07, tone='#4a2f1f', rough=0.3, sides=12)
            s.tube([(0.038, 0.07, 0), (0.066, 0.065, 0), (0.064, 0.03, 0), (0.037, 0.022, 0)], 0.005, sides=5, round_=0.012, tone=tone, rough=0.35)


def lamp_desk(s, x, z, turn=0, y=0.74, tone='#2b2e34', shade=None):
    with s.at(x, y, z, turn=turn):
        s.rod(0.07, 0.014, tone=tone, metal=0.5, rough=0.45, sides=s.pick(20, 8))
        s.tube([(0, 0.01, 0), (0, 0.3, -0.05), (0, 0.42, 0.14)], 0.007, sides=s.pick(6, 4), tone=tone, metal=0.5, rough=0.45)
        with s.at(0, 0.36, 0.16, tilt=12):
            s.lathe([(0.06, 0), (0.05, 0.035), (0.02, 0.075), (0, 0.08)], sides=s.pick(18, 8), tone=shade or tone, metal=0.3, rough=0.45)
            s.rod(0.054, 0.006, y=0.001, tone='#ffdfae', glow=1, rough=0.6, sides=s.pick(16, 8))


def notebook(s, x, z, turn, tone, y=0.74):
    with s.at(x, y, z, turn=turn):
        s.box(0.15, 0.016, 0.21, tone=tone, edge=0.003, rough=0.7)
        if s.fine:
            s.box(0.004, 0.0172, 0.212, 0.05, 0, 0, tone=BRASS, edge=0)
            with s.at(0.03, 0.018, 0.0, turn=12):
                s.tube([(0, 0.004, -0.07), (0, 0.004, 0.07)], 0.004, sides=6, tone=BLACK, rough=0.3)


def pot_small(s, x, z, y=0.74, tone=STONE):
    with s.at(x, y, z):
        s.lathe([(0, 0), (0.038, 0), (0.05, 0.075), (0.043, 0.075), (0.042, 0.06), (0, 0.06)], sides=s.pick(16, 7), tone=tone, rough=0.7)
        for k in range(s.pick(11, 6)):
            s.leaf((0, 0.06, 0), 137.5 * k, 74 - 5 * k, 0.13 + 0.01 * (k % 3), 0.045, bend=0.5, tone='#5f7f55' if k % 2 else '#4c6b48', rough=0.6)


def laptop(s, x, z, turn, y=0.74):
    with s.at(x, y, z, turn=180 + turn):
        s.box(0.32, 0.014, 0.22, tone='#a9adb2', edge=0.004, metal=0.6, rough=0.4)
        if s.fine:
            s.box(0.28, 0.002, 0.1, y=0.0135, z=-0.035, tone='#3a3d43', edge=0, rough=0.6)
        with s.at(0, 0.014, -0.11, tilt=-17):
            s.box(0.32, 0.21, 0.009, z=-0.004, tone='#a9adb2', edge=0.003, metal=0.6, rough=0.4)
            s.box(0.3, 0.19, 0.002, y=0.01, z=0.001, tone='#c9d6e2', edge=0, glow=0.35, rough=0.25)


def set_one(s):
    monitor(s, 0, 0.16, 0, 0.6)
    keyboard(s)
    papers(s, -0.52, -0.16, 12)
    cup(s, 0.56, -0.05)
    lamp_desk(s, -0.62, 0.2, 150)


def set_two(s):
    monitor(s, -0.29, 0.15, 11, 0.52, kind=1)
    monitor(s, 0.29, 0.15, -11, 0.52)
    keyboard(s)
    notebook(s, 0.56, -0.2, -14, NAVY)
    cup(s, -0.58, -0.02, '#35506b')


def set_three(s):
    laptop(s, 0.42, 0.02, -22)
    monitor(s, -0.12, 0.17, 6, 0.6, kind=1)
    keyboard(s, -0.1)
    pot_small(s, -0.63, 0.2)
    papers(s, -0.58, -0.2, -9, 2)


def set_four(s):
    monitor(s, 0.05, 0.16, -3, 0.64)
    keyboard(s, 0.02)
    lamp_desk(s, 0.64, 0.2, 215, tone=WHITE)
    for k, (tone_, w) in enumerate((('#8a6f52', 0.2), ('#2f5d62', 0.19), ('#d8cfbf', 0.17))):
        with s.at(-0.56, 0.74 + 0.026 * k, 0.12, turn=4 * k - 6):
            s.box(w, 0.025, 0.26, tone=tone_, edge=0.003, rough=0.75)
    notebook(s, -0.5, -0.22, 10, '#3a3532')
    cup(s, 0.5, -0.16, '#efece6')


def executive_desk(s):
    wood = {'mat': 'walnut', 'rough': 0.4}
    s.box(2.1, 0.045, 0.95, y=0.715, edge=0.008, **wood)
    s.box(0.045, 0.715, 0.95, -1.0275, edge=0.006, **wood)
    s.box(0.045, 0.715, 0.95, 1.0275, edge=0.006, **wood)
    s.box(1.96, 0.55, 0.02, y=0.14, z=0.33, tone='#2f2925', edge=0, rough=0.6)
    for k in range(s.pick(33, 11)):  # slats across the front
        step = 1.96 / s.pick(33, 11)
        s.box(step * 0.6, 0.55, 0.022, -0.98 + step * (k + 0.5), 0.14, 0.35, edge=0.003, seg=1, **wood)
    s.box(1.96, 0.012, 0.03, y=0.12, z=0.35, tone=BRASS, edge=0, **METAL)
    s.box(0.44, 0.6, 0.6, 0.76, 0.1, -0.1, edge=0.006, **wood)
    for k in range(3):
        s.box(0.42, 0.185, 0.014, 0.76, 0.108 + 0.197 * k, -0.405, edge=0.003, **wood)
        s.box(0.14, 0.008, 0.014, 0.76, 0.26 + 0.197 * k, -0.417, tone=BRASS, edge=0, **METAL)
    top = 0.76
    s.box(0.78, 0.005, 0.46, 0, top, -0.2, tone='#4b3428', edge=0.002, seg=1, rough=0.5)
    laptop(s, 0, -0.06, 0, y=top + 0.005)
    lamp_desk(s, -0.82, 0.18, 130, y=top, tone=BRASS, shade='#24303f')
    papers(s, 0.6, -0.12, -8, y=top)
    notebook(s, -0.55, -0.2, 9, NAVY, y=top)
    cup(s, 0.42, 0.22, y=top)
    with s.at(0.84, top, 0.24, turn=205):  # a small frame
        with s.at(tilt=-12):
            s.box(0.14, 0.18, 0.012, tone=BRASS, edge=0.003, **METAL)
            s.box(0.115, 0.155, 0.003, y=0.0125, z=0.006, tone='#cfd8dc', edge=0, rough=0.3)


def reception_desk(s):
    s.box(2.6, 0.04, 0.34, y=1.01, z=0.23, mat='stone', edge=0.008, rough=0.3)
    s.box(2.5, 0.93, 0.05, y=0.08, z=0.3, tone='#3a322b', edge=0, rough=0.7)
    n = s.pick(42, 14)
    for k in range(n):
        s.box(2.5 / n * 0.58, 0.93, 0.03, -1.25 + 2.5 / n * (k + 0.5), 0.08, 0.335, mat='oak', edge=0.004, seg=1, rough=0.5)
    s.box(2.54, 0.08, 0.3, z=0.2, tone=BRONZE, edge=0, metal=0.5, rough=0.5)
    s.box(2.5, 0.01, 0.02, y=0.995, z=0.365, tone='#ffe2b4', glow=0.8, edge=0)
    for x in (-1.265, 1.265):
        s.box(0.07, 1.01, 0.74, x, 0, 0.02, mat='oak', edge=0.006, rough=0.5)
    s.box(2.46, 0.03, 0.6, y=0.71, z=-0.05, tone=WHITE, edge=0.006, rough=0.4)
    drawers(s, 0.95, -0.06, 0.66, {'tone': WHITE, 'rough': 0.4}, tone=WARM)
    monitor(s, -0.18, 0.0, 6, 0.5, kind=1)
    keyboard(s, -0.18, -0.22)
    papers(s, 0.42, -0.14, -6)
    with s.at(0.95, 1.05, 0.22):  # a low bowl with something green
        s.lathe([(0, 0), (0.07, 0), (0.12, 0.06), (0.11, 0.06), (0.06, 0.02), (0, 0.02)], sides=s.pick(24, 9), tone='#35383d', rough=0.5)
        for k in range(s.pick(16, 7)):
            s.leaf((0.03 * math.sin(k), 0.03, 0.03 * math.cos(k)), 137.5 * k, 78 - 4 * k, 0.17, 0.035, bend=0.45, tone='#557550' if k % 3 else '#6b8a5c', rough=0.6)


# -- tables -------------------------------------------------------------------------------------------------------------

def sheet_and_glass(s, x, z, turn, y=0.745, pen=True):
    with s.at(x, 0, z, turn=turn):
        papers(s, 0, 0.0, 4, 1, y=y)
        if pen and s.fine:
            s.tube([(0.14, y + 0.004, -0.08), (0.15, y + 0.004, 0.06)], 0.004, sides=6, tone=NAVY, rough=0.3)


def carafe(s, x, z, y):
    with s.at(x, y, z):
        s.box(0.3, 0.01, 0.17, tone='#33373c', edge=0.004, rough=0.5)
        s.lathe([(0, 0.01), (0.045, 0.01), (0.05, 0.1), (0.024, 0.2), (0.03, 0.225), (0, 0.225)], sides=s.pick(18, 8), mat='glass', tone='#cfe3e6', rough=0.05, x=-0.06)
        for k in range(2):
            s.lathe([(0, 0.01), (0.028, 0.01), (0.033, 0.095), (0, 0.095)], sides=s.pick(14, 7), mat='glass', tone='#dfecee', rough=0.05, x=0.045 + 0.065 * k, z=0.02 - 0.05 * k)


def table_round_4(s):
    s.lathe([(0, 0.71), (0.585, 0.71), (0.6, 0.72), (0.6, 0.732), (0.592, 0.74), (0, 0.74)], sides=s.pick(48, 20), mat='oak', rough=0.5)
    s.lathe([(0, 0), (0.3, 0), (0.3, 0.012), (0.06, 0.04), (0.035, 0.12), (0.035, 0.6), (0.1, 0.71), (0, 0.71)], sides=s.pick(28, 10), tone=WHITE, rough=0.4)
    pot_small(s, 0.05, 0.02, tone='#3b4654')
    sheet_and_glass(s, 0.05, -0.36, 4, 0.74)
    cup(s, -0.33, 0.2)


def table_8(s):
    s.plate(boat(3.0, 1.2, 0.1, s.pick(14, 8)), 0.035, y=0.705, mat='walnut', rough=0.42, edge=0.008)
    for x in (-0.95, 0.95):
        s.box(0.09, 0.66, 0.5, x, 0.03, 0, tone=BRONZE, metal=0.6, rough=0.45, edge=0.01)
        s.box(0.12, 0.03, 0.78, x, 0, 0, tone=BRONZE, metal=0.6, rough=0.45, edge=0.008)
        s.box(0.3, 0.02, 0.7, x, 0.69, 0, tone=BRONZE, metal=0.6, rough=0.45, edge=0.005)
    s.box(1.8, 0.07, 0.03, 0, 0.5, 0, tone=BRONZE, metal=0.6, rough=0.45, edge=0.005)
    s.box(0.7, 0.004, 0.1, 0, 0.739, 0, tone='#23262c', edge=0.001, seg=1, rough=0.5)
    carafe(s, -0.72, 0, 0.74)
    pot_small(s, 0.72, 0, tone='#3b4654')
    for x, z, t in ((-1.0, -0.36, 3), (0, -0.4, -5), (1.0, -0.36, 6), (0.95, 0.36, 176), (0.02, 0.4, 184), (-1.0, 0.36, 180)):
        sheet_and_glass(s, x, z, t)


def table_12(s):
    s.plate(boat(4.8, 1.5, 0.16, s.pick(16, 8)), 0.045, y=0.705, mat='walnut', rough=0.38, edge=0.01)
    s.plate([(x * 0.985, z * 0.97) for x, z in boat(4.8, 1.5, 0.16, 8)], 0.012, y=0.695, tone=BRASS, edge=0, **METAL)
    for x in (-1.6, 0, 1.6):
        s.box(0.7, 0.655, 0.34, x, 0.04, 0, mat='walnut', rough=0.42, edge=0.008)
        s.box(0.62, 0.04, 0.26, x, 0, 0, tone='#211f1e', edge=0, rough=0.6)
    s.box(3.4, 0.004, 0.16, 0, 0.749, 0, tone='#4b3428', edge=0.001, seg=1, rough=0.5)
    carafe(s, -1.3, 0, 0.753)
    carafe(s, 1.3, 0, 0.753)
    with s.at(0, 0.753, 0):
        s.lathe([(0, 0), (0.09, 0), (0.17, 0.05), (0.16, 0.05), (0.08, 0.015), (0, 0.015)], sides=s.pick(28, 10), tone='#e4dfd5', rough=0.4)
        for k in range(s.pick(18, 8)):
            s.leaf((0.05 * math.sin(k), 0.02, 0.05 * math.cos(k)), 137.5 * k, 60 - 3 * k, 0.17, 0.05, bend=0.4, tone='#557550' if k % 3 else '#7b9468', rough=0.6)
    for k in range(5):
        x = -1.9 + 0.95 * k
        sheet_and_glass(s, x, -0.5 + 0.03 * abs(k - 2), 4 - 3 * k, 0.75)
        sheet_and_glass(s, x, 0.5 - 0.03 * abs(k - 2), 184 - 3 * k, 0.75)


def coffee_table(s):
    s.plate(rounded(1.0, 0.6, 0.12, s.pick(5, 2)), 0.024, y=0.376, mat='walnut', rough=0.42)
    s.plate(rounded(0.86, 0.46, 0.09, s.pick(4, 2)), 0.014, y=0.15, tone='#2f3238', rough=0.5, edge=0.004)
    for x in (-0.36, 0.36):
        for z in (-0.17, 0.17):
            s.rod(0.012, 0.376, x, 0, z, sides=s.pick(8, 5), tone=BRONZE, metal=0.6, rough=0.4)
    for k, tone_ in enumerate(('#2f5d62', '#cdbfa8')):
        with s.at(-0.2, 0.4 + 0.022 * k, 0.03, turn=10 - 14 * k):
            s.box(0.27 - 0.03 * k, 0.021, 0.2, tone=tone_, edge=0.003, rough=0.7)
    with s.at(0.22, 0.4, -0.02):
        s.lathe([(0, 0), (0.05, 0), (0.09, 0.035), (0.082, 0.035), (0.045, 0.01), (0, 0.01)], sides=s.pick(22, 9), tone='#e4dfd5', rough=0.4)
    cup(s, 0.1, 0.17, y=0.4)


# -- soft seats ---------------------------------------------------------------------------------------------------------

def sofa(s, w=1.9, places=2):
    """Its cushions, arms and legs; an armchair is the same with one place."""
    d = 0.85 if places > 1 else 0.8
    arm = 0.13
    for x in (-w / 2 + 0.1, w / 2 - 0.1):
        for z in (-d / 2 + 0.09, d / 2 - 0.09):
            s.rod(0.016, 0.13, x, 0, z, sides=s.pick(8, 5), mat='walnut', rough=0.45)
    s.cushion(w - 0.03, 0.17, d - 0.04, y=0.12, z=0, r=0.03, puff=0, n=s.pick(4, 1), **DYED)
    for x in (-w / 2 + arm / 2, w / 2 - arm / 2):
        s.cushion(arm, 0.46, d, x, 0.12, 0, r=0.055, puff=0.006, n=s.pick(5, 2), **DYED)
    s.cushion(w - 2 * arm + 0.03, 0.62, 0.2, 0, 0.12, -d / 2 + 0.1, r=0.07, puff=0.01, n=s.pick(5, 2), **DYED)
    inner = w - 2 * arm
    for k in range(places):
        x = -inner / 2 + inner / places * (k + 0.5)
        s.cushion(inner / places - 0.012, 0.15, d - 0.2, x, 0.275, 0.09, r=0.05, puff=0.015, **DYED)
        with s.at(x, 0.43, -d / 2 + 0.245, tilt=-13):
            s.cushion(inner / places - 0.03, 0.33, 0.13, r=0.055, puff=0.0, **DYED)
    if places > 1:
        with s.at(-inner / 2 + 0.17, 0.44, 0.02, tilt=-26, turn=16):
            s.cushion(0.36, 0.34, 0.12, r=0.058, puff=0, mat='cloth', tone='#c9a36a', rough=0.95)


def armchair(s):
    sofa(s, 0.8, 1)


# -- walls and shelves --------------------------------------------------------------------------------------------------

def review_wall(s):
    """A board where work is looked at together: sheets in columns, on a frame that stands."""
    s.box(2.4, 1.25, 0.035, y=0.62, tone='#e7e3da', edge=0.006, rough=0.55)
    for y in (0.6, 1.86):
        s.box(2.4, 0.025, 0.05, y=y, mat='oak', edge=0.005, rough=0.5)
    for x in (-1.19, 1.19):
        s.box(0.035, 1.88, 0.05, x, 0, 0, mat='oak', edge=0.006, rough=0.5)
        s.box(0.05, 0.03, 0.12, x * 0.985, 0, 0, mat='oak', edge=0.006, rough=0.5)
    s.box(1.5, 0.02, 0.05, 0, 0.625, 0.035, tone=BRONZE, metal=0.5, rough=0.5, edge=0.004)
    tones = ('#f7f5ef', '#dfe6ea', '#f1e7d2', '#d5e3df')
    for c in range(5):
        x = -0.92 + 0.46 * c
        s.box(0.36, 0.05, 0.004, x, 1.72, 0.018, tone=NAVY if c % 2 == 0 else '#2f6f6a', edge=0, rough=0.7)
        y = 1.68
        for r in range(2 + (c * 2) % 3):
            h = 0.17 + 0.07 * ((c + r) % 3)
            y -= h + 0.035
            if y < 0.68:
                break
            s.box(0.36, h, 0.004, x, y, 0.018, tone=tones[(c + 2 * r) % 4], edge=0, rough=0.85)
            if s.fine:
                for k in range(int(h / 0.045)):
                    s.box(0.28 - 0.07 * (k % 2), 0.008, 0.001, x - 0.035 * (k % 2), y + h - 0.04 - 0.04 * k, 0.0205, tone='#8b96a3', edge=0, rough=0.9)


def display(s):
    """A large screen close to a wall, on two slim posts."""
    for x in (-0.45, 0.45):
        s.box(0.04, 1.1, 0.03, x, 0, -0.022, tone=BRONZE, metal=0.6, rough=0.45, edge=0.005)
    s.box(1.0, 0.03, 0.075, 0, 0, 0, tone=BRONZE, metal=0.6, rough=0.45, edge=0.006)
    s.box(1.8, 1.03, 0.04, y=0.86, z=0.005, tone='#1d2025', edge=0.006, rough=0.4)
    s.box(1.76, 0.99, 0.002, y=0.88, z=0.0262, tone='#e3e9ee', edge=0, rough=0.25, glow=0.3)
    ink = {'edge': 0, 'rough': 0.25, 'glow': 0.3}
    s.box(1.76, 0.13, 0.001, y=1.74, z=0.0275, tone='#27405f', **ink)
    for k in range(9):
        s.box(0.085, 0.14 + 0.06 * ((k * 5) % 6), 0.001, -0.7 + 0.12 * k, 1.0, 0.0275, tone='#3f8f88' if k % 4 else '#c79a4b', **ink)
    for k in range(6):
        s.box(0.4 - 0.06 * (k % 3), 0.018, 0.001, 0.62 - 0.03 * (k % 3), 1.58 - 0.09 * k, 0.0275, tone='#72859a', **ink)


BOOKS = ['#22344f', '#8a6f52', '#c9bfae', '#2f5d62', '#6b3a34', '#d9d3c8', '#4a5a49', '#3a3532', '#a98952', '#7c8b99']


def row_of_books(s, x1, x2, y, z, deep, seed, most=0.27):
    x, k = x1, seed
    while x < x2 - 0.03:
        w = (0.024 + 0.006 * ((k * 7) % 5)) * s.pick(1, 2.6)
        h = most * (0.72 + 0.07 * ((k * 3) % 5))
        if (k * 11) % 9 == 0:
            x += 0.05
        elif x + w < x2:
            s.box(w * 0.94, h, deep * (0.8 + 0.04 * (k % 4)), x + w / 2, y, z, tone=BOOKS[(k * 7 + seed) % len(BOOKS)], edge=0.003, seg=1, rough=0.75)
        x += w
        k += 1


def bookshelf(s, other=False):
    wood = {'mat': 'walnut' if not other else 'oak', 'rough': 0.45}
    for x in (-0.785, 0, 0.785):
        s.box(0.03, 2.0, 0.35, x, 0, 0, edge=0.004, **wood)
    s.box(1.54, 1.92, 0.012, 0, 0.05, -0.165, tone='#3a322c' if not other else '#cdbfa6', edge=0, rough=0.7)
    levels = [0.05, 0.46, 0.84, 1.22, 1.6, 1.97]
    for y in levels:
        s.box(1.57, 0.028, 0.34, 0, y, 0, edge=0.003, seg=1, **wood)
    for x in (-0.3925, 0.3925):  # doors below
        s.box(0.74, 0.375, 0.016, x, 0.082, 0.168, edge=0.004, **wood)
        s.box(0.1, 0.008, 0.014, x, 0.41, 0.18, tone=BRASS, edge=0, **METAL)
    plan = [(1, 0, 'b'), (1, 1, 'v'), (2, 0, 'o'), (2, 1, 'b'), (3, 0, 'b'), (3, 1, 'o'), (4, 0, 'v'), (4, 1, 'b')]
    for n, (level, side, what) in enumerate(plan):
        x1 = -0.765 if side == 0 else 0.02
        y = levels[level] + 0.028
        if other:
            what = {'b': 'b' if n % 3 else 'o', 'v': 'b', 'o': 'v'}[what]
        if what == 'b':
            row_of_books(s, x1, x1 + 0.74, y, -0.01, 0.24, 3 + 5 * n + (17 if other else 0))
        elif what == 'v':
            row_of_books(s, x1, x1 + 0.32, y, -0.01, 0.24, 4 + 3 * n)
            with s.at(x1 + 0.54, y, 0):
                s.lathe([(0, 0), (0.05, 0), (0.085, 0.09), (0.05, 0.19), (0.028, 0.22), (0.034, 0.24), (0.026, 0.24), (0, 0.2)], sides=s.pick(20, 8), tone='#d8d0c2' if n % 2 else '#3d4f63', rough=0.45)
        else:
            row_of_books(s, x1 + 0.42, x1 + 0.74, y, -0.01, 0.24, 8 + 3 * n)
            for k in range(3):
                with s.at(x1 + 0.2, y + 0.034 * k, 0, turn=6 - 7 * k):
                    s.box(0.27 - 0.03 * k, 0.032, 0.2, tone=BOOKS[(n + 3 * k) % len(BOOKS)], edge=0.003, seg=1, rough=0.75)


def bookshelf_oak(s):
    bookshelf(s, True)


def cabinet(s):
    s.box(1.2, 0.68, 0.44, y=0.09, tone=WHITE, edge=0.006, rough=0.45)
    s.box(1.2, 0.025, 0.45, y=0.775, mat='oak', edge=0.005, rough=0.5)
    s.box(1.1, 0.09, 0.36, tone='#2d2a28', edge=0)
    for x in (-0.295, 0.295):
        s.box(0.58, 0.645, 0.016, x, 0.108, 0.219, mat='oak', edge=0.004, rough=0.5)
        s.box(0.012, 0.16, 0.014, x * 0.14, 0.5, 0.232, tone=BRONZE, edge=0, **METAL)
    pot_small(s, 0.38, -0.02, y=0.8, tone='#e4dfd5')
    for k, tone_ in enumerate(('#22344f', '#c9bfae', '#2f5d62')):
        with s.at(-0.3, 0.8 + 0.03 * k, 0, turn=5 - 8 * k):
            s.box(0.3 - 0.02 * k, 0.029, 0.22, tone=tone_, edge=0.003, rough=0.75)


def divider(s):
    s.box(1.6, 1.13, 0.045, y=0.12, mat='cloth', edge=0.015, **DYED)
    for x in (-0.6, 0.6):
        s.box(0.03, 0.13, 0.03, x, 0, 0, mat='oak', edge=0.004)
        s.box(0.3, 0.02, 0.058, x, 0, 0, mat='oak', edge=0.006)


def coffee_bar(s):
    s.box(2.2, 0.04, 0.6, y=0.88, mat='stone', edge=0.006, rough=0.3)
    s.box(2.16, 0.78, 0.54, y=0.1, z=-0.02, tone='#2c3a4d', edge=0.005, rough=0.5)
    s.box(2.1, 0.1, 0.46, z=-0.04, tone='#1f2022', edge=0)
    for k in range(4):
        s.box(0.53, 0.755, 0.018, -0.81 + 0.54 * k, 0.112, 0.26, tone='#33445a', edge=0.004, rough=0.5)
        s.box(0.16, 0.009, 0.016, -0.81 + 0.54 * k, 0.8, 0.274, tone=BRASS, edge=0, **METAL)
    top = 0.92
    with s.at(-0.62, top, -0.05):  # the machine
        s.box(0.34, 0.05, 0.36, tone='#2b2d31', edge=0.008, rough=0.4)
        s.box(0.34, 0.3, 0.17, y=0.05, z=-0.09, tone=STEEL, edge=0.01, metal=0.9, rough=0.3)
        s.box(0.34, 0.1, 0.34, y=0.26, z=0.0, tone='#2b2d31', edge=0.012, rough=0.35)
        for x in (-0.07, 0.07):
            s.rod(0.026, 0.04, x, 0.22, 0.09, sides=s.pick(14, 6), tone=STEEL, **METAL)
        s.box(0.3, 0.008, 0.16, y=0.05, z=0.08, tone=STEEL, edge=0, **METAL)
        cup(s, -0.07, 0.09, y=0.058)
    with s.at(0.02, top, -0.08):  # cups on a tray
        s.box(0.34, 0.014, 0.24, mat='oak', edge=0.005)
        for k in range(s.pick(6, 3)):
            cup(s, -0.1 + 0.1 * (k % 3), -0.05 + 0.1 * (k // 3), '#e9e5dd' if k % 2 else '#35506b', y=0.014)
    with s.at(0.66, top, -0.02):  # the basin and its tap
        s.box(0.46, 0.006, 0.36, tone='#8f9498', edge=0.002, seg=1, metal=0.8, rough=0.35)
        s.box(0.4, 0.004, 0.3, y=0.005, tone='#4b4f53', edge=0, metal=0.8, rough=0.4)
        s.tube([(0, 0, -0.15), (0, 0.24, -0.15), (0, 0.24, -0.02), (0, 0.19, -0.02)], 0.011, round_=0.06, tone=BRASS, **METAL)
    pot_small(s, 1.0, -0.12, y=top, tone='#e4dfd5')


def printer(s):
    s.box(0.7, 0.5, 0.58, y=0.02, tone=WHITE, edge=0.01, rough=0.45)
    for k in range(3):
        s.box(0.64, 0.14, 0.012, 0, 0.05 + 0.155 * k, 0.29, tone='#e2ded6', edge=0.004, rough=0.45)
        s.box(0.2, 0.012, 0.012, 0, 0.15 + 0.155 * k, 0.297, tone='#8d9196', edge=0)
    s.box(0.68, 0.24, 0.54, y=0.58, z=-0.01, tone='#3a3f47', edge=0.016, rough=0.45)
    s.box(0.5, 0.03, 0.34, -0.05, 0.53, 0.1, tone='#d8d4cc', edge=0.008)
    s.box(0.3, 0.012, 0.21, -0.05, 0.56, 0.12, tone=PAPER, edge=0, rough=0.9)
    s.box(0.7, 0.07, 0.55, y=0.82, z=-0.01, tone=WHITE, edge=0.018, rough=0.4)
    s.box(0.62, 0.035, 0.42, y=0.888, z=-0.04, tone='#4a5059', edge=0.012, rough=0.4)
    with s.at(0.2, 0.89, 0.2, tilt=32):
        s.box(0.22, 0.014, 0.13, tone='#1d2025', edge=0.004)
        s.box(0.19, 0.002, 0.1, y=0.014, tone='#bcd3e0', edge=0, glow=0.35)


# -- green and light ----------------------------------------------------------------------------------------------------

def pot(s, r, h, tone_, y=0.0):
    s.lathe([(0, y), (r * 0.78, y), (r * 0.82, y + 0.01), (r, y + h - 0.01), (r * 0.99, y + h), (r * 0.9, y + h), (r * 0.88, y + h - 0.04), (0, y + h - 0.04)], sides=s.pick(32, 12), tone=tone_, rough=0.6)
    s.lathe([(0, y + h - 0.035), (r * 0.885, y + h - 0.04)], sides=s.pick(20, 8), tone='#4a3a2e', rough=1)


GREENS = ['#4b6a45', '#557a4e', '#62855a', '#3f5e40']


def plant_tall(s):
    """A fig with broad leaves."""
    pot(s, 0.2, 0.36, '#d6cfc3')
    stems = [((0, 0.32, 0), (0.03, 0.8, 0.02), (0.02, 1.32, 0.0)), ((0.03, 0.32, 0.03), (0.09, 0.7, 0.07), (0.13, 1.08, 0.1)), ((-0.03, 0.32, -0.02), (-0.09, 0.66, -0.06), (-0.13, 0.98, -0.07))]
    for i, line in enumerate(stems):
        s.tube(line, 0.012, sides=s.pick(7, 4), round_=0.2, tone='#6b5743', rough=0.9)
        n = s.pick((17, 11, 10)[i], (9, 6, 5)[i])
        for k in range(n):
            t = 0.3 + 0.7 * k / max(1, n - 1)
            a, b, c = line
            p = [a[j] * (1 - t) ** 2 + 2 * b[j] * t * (1 - t) + c[j] * t * t for j in range(3)]
            size = (0.27 - 0.07 * t) * s.pick(1, 1.25)
            s.leaf(p, 137.5 * k + 70 * i, 20 + 48 * t + 8 * (k % 3), size, size * 0.62, bend=0.42 + 0.1 * (k % 3), fold=0.16, tone=GREENS[(k + i) % 4], rough=0.45)


def plant_tall_two(s):
    """An olive: thin stem, a light crown."""
    pot(s, 0.21, 0.34, '#3a4048')
    s.tube([(0, 0.3, 0), (0.02, 0.6, 0.01), (-0.01, 0.95, 0)], 0.016, sides=s.pick(8, 5), round_=0.2, tone='#7a6a56', rough=0.95)
    twigs = s.pick(15, 8)
    for b in range(twigs):
        a = math.radians(137.5 * b)
        up = 0.22 + 0.5 * (b + 1) / twigs
        out = 0.225 * math.sin(math.pi * (0.22 + 0.7 * b / twigs))
        end = (math.sin(a) * out, 0.92 + up, math.cos(a) * out)
        s.tube([(-0.01, 0.9 + 0.3 * b / twigs, 0), (end[0] * 0.5, end[1] - 0.1, end[2] * 0.5), end], 0.005, sides=3, tone='#7a6a56', rough=0.95)
        for k in range(s.pick(9, 5)):
            t = 0.35 + 0.65 * k / s.pick(8, 4)
            p = (end[0] * t - 0.01 * (1 - t), 0.9 + (end[1] - 0.9) * t, end[2] * t)
            s.leaf(p, 137.5 * k + 40 * b, 25 + 12 * (k % 4), 0.13 * s.pick(1, 1.4), 0.042 * s.pick(1, 1.5), bend=0.25, tone=('#6f8564', '#5d7556', '#83957a')[(k + b) % 3], rough=0.6)


def plant_tall_three(s):
    """Upright blades."""
    pot(s, 0.19, 0.42, '#c8a37c')
    n = s.pick(20, 11)
    for k in range(n):
        a = 137.5 * k
        r = 0.02 + 0.09 * (k / n)
        s.leaf((r * math.sin(math.radians(a)), 0.38, r * math.cos(math.radians(a))), a, 88 - 14 * (k / n), 1.18 - 0.5 * (k / n), 0.085, bend=0.06 + 0.05 * (k % 3), fold=0.35, tone=('#46654a', '#587a55', '#7c935f')[k % 3], rough=0.5)


def plant_low(s):
    pot(s, 0.15, 0.24, '#d6cfc3')
    n = s.pick(26, 13)
    for k in range(n):
        a = 137.5 * k
        s.leaf((0.03 * math.sin(k), 0.21, 0.03 * math.cos(k)), a, 86 - 48 * (k / n), 0.25 + 0.03 * (k % 3), 0.1 * s.pick(1, 1.3), bend=0.55, tone=GREENS[k % 4], rough=0.5)


def planter(s):
    s.box(1.6, 0.42, 0.35, tone='#e2dcd0', edge=0.012, rough=0.55)
    s.box(1.62, 0.02, 0.37, y=0.02, mat='oak', edge=0.004)
    s.box(1.5, 0.01, 0.27, y=0.415, tone='#4a3a2e', edge=0, rough=1)
    n = s.pick(62, 30)
    for k in range(n):
        x = -0.7 + 1.4 * ((k * 0.618) % 1)
        z = -0.06 + 0.12 * ((k * 0.381) % 1)
        s.leaf((x, 0.41, z), 137.5 * k, 87 - 14 * (k % 4) / 3, 0.36 + 0.11 * ((k * 7) % 5) / 4, 0.07 * s.pick(1, 1.4), bend=0.2 + 0.06 * (k % 3), tone=GREENS[(k * 3) % 4] if k % 5 else '#7c935f', rough=0.5)


def floor_lamp(s):
    s.lathe([(0, 0), (0.15, 0), (0.15, 0.012), (0.02, 0.025), (0, 0.025)], sides=s.pick(28, 12), tone=BRONZE, metal=0.6, rough=0.4)
    s.rod(0.011, 1.35, y=0.02, sides=s.pick(10, 5), tone=BRONZE, metal=0.6, rough=0.4)
    s.lathe([(0.19, 1.27), (0.15, 1.58), (0.146, 1.58), (0.186, 1.27)], sides=s.pick(32, 12), tone='#ffe9c9', rough=0.9, glow=0.75)
    s.lathe([(0, 1.5), (0.15, 1.5)], sides=s.pick(24, 12), tone='#ffdba6', rough=0.9, glow=1)


def rug(s):
    s.plate(rounded(2.4, 1.7, 0.05, 3), 0.014, mat='cloth', edge=0.005, **DYED)
    for w, d, x, z in ((2.2, 0.03, 0, 0.75), (2.2, 0.03, 0, -0.75), (0.03, 1.53, 1.1, 0), (0.03, 1.53, -1.1, 0)):
        s.box(w, 0.002, d, x, 0.0138, z, mat='cloth', edge=0, tone='#e7dcc6', rough=0.95)


CHAIRS = {'chair_task': chair_task, 'chair_exec': chair_exec, 'chair_meet': chair_meet, 'chair_guest': chair_guest, 'chair_shell': chair_shell}
DESKS = {'desk_oak': desk_oak, 'desk_walnut': desk_walnut, 'desk_white': desk_white}
SETS = {'set_one': set_one, 'set_two': set_two, 'set_three': set_three, 'set_four': set_four}
PIECES = {
    'executive_desk': executive_desk, 'reception_desk': reception_desk, 'table_round_4': table_round_4, 'table_8': table_8, 'table_12': table_12,
    'sofa': sofa, 'armchair': armchair, 'coffee_table': coffee_table, 'review_wall': review_wall, 'display': display,
    'bookshelf': bookshelf, 'bookshelf_oak': bookshelf_oak, 'cabinet': cabinet, 'divider': divider, 'coffee_bar': coffee_bar, 'printer': printer,
    'plant_tall': plant_tall, 'plant_tall_two': plant_tall_two, 'plant_tall_three': plant_tall_three, 'plant_low': plant_low, 'planter': planter,
    'floor_lamp': floor_lamp, 'rug': rug,
}
ALL = {**CHAIRS, **DESKS, **SETS, **PIECES}
