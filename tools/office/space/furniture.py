"""The small things that stand on furniture and the plainer pieces of `backend/resources/office/furniture.json`; what gives the
rooms their look is in `interior.py`, which also names every shape there is.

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
    s.lathe([(0, 0.71), (0.585, 0.71), (0.6, 0.72), (0.6, 0.732), (0.592, 0.74), (0, 0.74)], sides=s.pick(48, 20), mat='walnut', rough=0.5)
    s.lathe([(0, 0), (0.3, 0), (0.3, 0.012), (0.06, 0.04), (0.035, 0.12), (0.035, 0.6), (0.1, 0.71), (0, 0.71)], sides=s.pick(28, 10), tone=BRASS, metal=0.9, rough=0.35)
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
            s.cushion(0.36, 0.34, 0.12, r=0.058, puff=0, mat='cloth', tone='#a9713f', rough=0.95)


def armchair(s):
    sofa(s, 0.8, 1)


# -- walls and shelves --------------------------------------------------------------------------------------------------



def cabinet(s):
    s.box(1.2, 0.68, 0.44, y=0.09, tone='#4a3325', edge=0.006, rough=0.45)
    s.box(1.2, 0.025, 0.45, y=0.775, mat='walnut', edge=0.005, rough=0.5)
    s.box(1.1, 0.09, 0.36, tone='#2d2a28', edge=0)
    for x in (-0.295, 0.295):
        s.box(0.58, 0.645, 0.016, x, 0.108, 0.219, mat='walnut', edge=0.004, rough=0.5)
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
    s.box(2.2, 0.04, 0.6, y=0.88, mat='stone', tone='#f4ecdf', edge=0.006, rough=0.3)
    s.box(2.16, 0.78, 0.54, y=0.1, z=-0.02, mat='walnut', edge=0.005, rough=0.42)
    s.box(2.1, 0.1, 0.46, z=-0.04, tone='#1f2022', edge=0)
    for k in range(4):
        s.box(0.53, 0.755, 0.018, -0.81 + 0.54 * k, 0.112, 0.26, mat='walnut', edge=0.004, rough=0.42)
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
