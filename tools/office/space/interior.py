"""What gives the rooms their look: walnut, leather, books with light behind them, lamps with shades of cloth, plants, and
the things on the walls and in the shelves by which one department is told from another. None of them carries a word, a
figure or a mark. `ALL` names every shape there is.
"""
import math

import furniture as f
from furniture import BLACK, BRASS, HIDE, METAL, NAVY, PAPER, bent_back, cup, drawers, keyboard, notebook, papers, pot_small, rounded, star

WALNUT = {'mat': 'walnut', 'rough': 0.4}
DARK = {'tone': '#2a2623', 'metal': 0.5, 'rough': 0.4}
CREAM = {'tone': '#d8c8b4', **HIDE}
LINEN = '#f3dfbd'
GREENS = ['#2f5a30', '#3b6b38', '#4a7a42', '#274b2a']
SCREEN = {'metal': 1, 'glow': 0.55, 'rough': 0.2, 'edge': 0}  # metal and glow together: dark when it is off


def mix(a, b, t):
    t = min(1, max(0, t))
    return '#' + ''.join(f'{round(int(a[i:i + 2], 16) * (1 - t) + int(b[i:i + 2], 16) * t):02x}' for i in (1, 3, 5))


# -- lamps --------------------------------------------------------------------------------------------------------------

def shade(s, r1, r2, h, y, glow=0.8):
    """A shade of cloth: wide below, open above, the light behind it."""
    s.lathe([(r1, 0), (r2, h), (r2 - 0.004, h), (r1 - 0.004, 0)], y=y, sides=s.pick(28, 12), tone=LINEN, rough=0.95, glow=glow)
    s.lathe([(0, h * 0.55), (r2, h * 0.55)], y=y, sides=s.pick(18, 10), tone='#ffd79a', rough=0.9, glow=1)
    if s.fine:
        for at, r in ((0.0, r1), (h - 0.006, r2)):
            s.rod(r + 0.0015, 0.006, y=y + at, sides=28, tone=BRASS, edge=0, **METAL)


def lamp_table(s, x, z, y=0.74, size=1.0):
    with s.at(x, y, z, scale=size):
        s.rod(0.075, 0.014, sides=s.pick(24, 10), tone=BRASS, **METAL)
        s.lathe([(0.012, 0.01), (0.012, 0.07), (0.034, 0.12), (0.014, 0.18), (0.008, 0.3), (0, 0.3)], sides=s.pick(16, 7), tone=BRASS, **METAL)
        shade(s, 0.15, 0.095, 0.17, 0.25)


def floor_lamp(s):
    s.lathe([(0, 0), (0.15, 0), (0.15, 0.014), (0.02, 0.03), (0, 0.03)], sides=s.pick(28, 12), tone=BRASS, **METAL)
    s.rod(0.011, 1.3, y=0.02, sides=s.pick(10, 5), tone=BRASS, **METAL)
    shade(s, 0.2, 0.135, 0.3, 1.27)


def side_table(s):
    s.lathe([(0, 0.52), (0.24, 0.52), (0.25, 0.53), (0.25, 0.545), (0, 0.55)], sides=s.pick(36, 14), mat='stone', tone='#efe7db', rough=0.25)
    s.lathe([(0, 0), (0.16, 0), (0.16, 0.012), (0.02, 0.03), (0.016, 0.52), (0, 0.52)], sides=s.pick(24, 10), tone=BRASS, **METAL)
    lamp_table(s, 0, 0, 0.55, 1.0)


def wall_lamp(s):
    s.box(0.07, 0.3, 0.018, y=1.6, z=-0.07, tone=BRASS, edge=0.004, **METAL)
    s.tube([(0, 1.66, -0.06), (0, 1.65, 0.0), (0, 1.7, 0.01)], 0.008, sides=s.pick(8, 4), round_=0.03, tone=BRASS, **METAL)
    s.lathe([(0.05, 0), (0.062, 0.19), (0.058, 0.19), (0.046, 0)], y=1.68, z=0.015, sides=s.pick(18, 9), tone=LINEN, rough=0.95, glow=0.95)
    s.lathe([(0, 0.1), (0.056, 0.1)], y=1.68, z=0.015, sides=s.pick(14, 8), tone='#ffd79a', glow=1)


# -- chairs -------------------------------------------------------------------------------------------------------------

def swivel(s, hide, wide, back, metal, high=0.98):
    """A chair on five legs with a soft back in ribs."""
    star(s, 5, 0.3, 0.075, metal['tone'], **{k: v for k, v in metal.items() if k != 'tone'})
    s.rod(0.026, 0.3, y=0.09, **metal)
    s.box(0.22, 0.04, 0.28, y=0.37, tone=BLACK, edge=0.012)
    s.cushion(wide, 0.09, 0.49, y=0.38, z=0.01, r=0.042, puff=0.012, **hide)
    step = (high - 0.52) / back
    for k in range(back):
        y = 0.52 + step * k
        s.shell(bent_back(wide - 0.02 - 0.015 * k, y, y + step * 0.985, 0.075 / back, 0.055, -0.205 - 0.075 / back * k, taper=0.02), 8, 4, 0.045, **hide)
    s.tube([(0, 0.4, -0.08), (0, 0.41, -0.28), (0, 0.78, -0.315)], 0.018, round_=0.09, **metal)
    for x in (-wide / 2 - 0.035, wide / 2 + 0.035):
        s.tube([(x * 0.6, 0.39, 0.1), (x, 0.4, 0.1), (x, 0.655, 0.11), (x, 0.655, -0.22)], 0.012, round_=0.05, sides=s.pick(6, 4), **metal)
        s.box(0.055, 0.026, 0.27, x, 0.657, -0.04, edge=0.011, **hide)


def chair_task(s):
    swivel(s, {'tone': '#26262a', 'mat': 'plain', 'rough': 0.55}, 0.49, 3, {'tone': '#33353a', 'metal': 0.6, 'rough': 0.4})


def chair_exec(s):
    swivel(s, {'tone': '#8b7259', **HIDE}, 0.54, 4, {'tone': BRASS, **METAL}, 1.2)


def chair_meet(s):
    swivel(s, CREAM, 0.51, 3, {'tone': '#a9a49c', 'metal': 0.85, 'rough': 0.3}, 0.99)


def chair_guest(s):
    leg = {'mat': 'walnut', 'rough': 0.42}
    for x in (-0.25, 0.25):
        s.tube([(x, 0, 0.22), (x, 0.64, 0.19), (x, 0.665, -0.19), (x * 0.96, 0, -0.27)], 0.017, round_=0.06, sides=s.pick(8, 4), **leg)
    for z in (0.19, -0.2):
        s.box(0.5, 0.035, 0.022, z=z, y=0.35, edge=0.006, **leg)
    s.cushion(0.48, 0.1, 0.48, y=0.37, r=0.045, puff=0.014, **CREAM)
    s.shell(bent_back(0.48, 0.49, 0.86, 0.08, 0.05, -0.2, taper=0.05), 8, 5, 0.055, **CREAM)


# -- desks --------------------------------------------------------------------------------------------------------------

def desk_walnut(s):
    s.box(1.6, 0.036, 0.78, y=0.704, edge=0.007, **WALNUT)
    for x in (-0.775, 0.775):
        s.box(0.034, 0.704, 0.74, x, 0, 0, edge=0.005, **WALNUT)
    s.box(1.516, 0.52, 0.022, 0, 0.17, 0.33, edge=0.003, **WALNUT)
    for x in (-0.38, 0.38):
        s.box(0.7, 0.44, 0.008, x, 0.21, 0.345, edge=0.004, **WALNUT)
    s.box(1.516, 0.012, 0.012, 0, 0.155, 0.342, tone=BRASS, edge=0, **METAL)
    drawers(s, 0.52, -0.04, 0.68, WALNUT, tone='#4a3325')


def desk_panel(s):
    s.box(1.6, 0.036, 0.78, y=0.704, edge=0.007, **WALNUT)
    for x in (-0.76, 0.76):
        s.box(0.06, 0.704, 0.7, x, 0, 0, edge=0.006, **WALNUT)
    s.box(1.46, 0.5, 0.012, 0, 0.19, 0.3, tone='#2f221b', edge=0, rough=0.6)
    n = s.pick(26, 10)
    for k in range(n):
        s.box(1.46 / n * 0.6, 0.5, 0.02, -0.73 + 1.46 / n * (k + 0.5), 0.19, 0.316, edge=0, **WALNUT)
    drawers(s, -0.5, -0.04, 0.68, WALNUT, tone='#4a3325')


def desk_slim(s):
    s.box(1.6, 0.034, 0.78, y=0.706, edge=0.007, **WALNUT)
    s.box(1.58, 0.012, 0.76, y=0.695, tone=BRASS, edge=0, **METAL)
    for x in (-0.74, 0.74):
        for z in (-0.33, 0.33):
            s.box(0.034, 0.7, 0.034, x, 0, z, edge=0.004, **DARK)
        s.box(0.026, 0.026, 0.63, x, 0.05, 0, edge=0.003, **DARK)
    s.box(1.44, 0.3, 0.016, 0, 0.38, 0.33, edge=0.003, **WALNUT)
    drawers(s, 0.5, -0.04, 0.68, WALNUT, tone='#4a3325')


def monitor(s, x, z, turn, w=0.56, y=0.74, kind=0):
    """A slim screen that looks back to whoever sits behind the desk (turn 180 looks to the front)."""
    h = w * 0.57
    with s.at(x, y, z, turn=180 + turn):
        s.box(0.2, 0.008, 0.15, z=-0.02, tone='#8f8a83', edge=0.003, metal=0.8, rough=0.35)
        s.box(0.04, 0.2, 0.014, y=0.005, z=-0.05, tone='#8f8a83', edge=0.003, metal=0.8, rough=0.35)
        with s.at(0, 0.13, 0, tilt=-4):
            s.box(w, h, 0.016, z=-0.011, tone='#1f1f22', edge=0.005, rough=0.35)
            s.box(w - 0.014, h - 0.014, 0.003, y=0.007, z=-0.002, tone='#20405e', **SCREEN)
            # a page that is being worked on: a head, a column at the side, quiet lines
            s.box(w * 0.16, h - 0.014, 0.001, -w * 0.41, 0.007, 0.0003, tone='#17304a', **SCREEN)
            for k in range(s.pick(8, 4)):
                long = 0.3 + 0.1 * ((k * (5 + kind)) % 4)
                s.box(w * long, h * s.pick(0.03, 0.06), 0.001, w * (-0.28 + long / 2), h * (0.84 - s.pick(0.095, 0.19) * k), 0.0004, tone=('#8fb6c9', '#d7e6ea', '#79a9b0')[(k + kind) % 3], **SCREEN)
            if kind and s.fine:
                s.box(w * 0.26, h * 0.4, 0.001, w * 0.33, h * 0.42, 0.0004, tone='#3f8f88', **SCREEN)


def laptop(s, x, z, turn, y=0.74):
    with s.at(x, y, z, turn=180 + turn):
        s.box(0.32, 0.014, 0.22, tone='#a39d94', edge=0.004, metal=0.7, rough=0.35)
        if s.fine:
            s.box(0.28, 0.002, 0.1, y=0.0135, z=-0.035, tone='#3a3835', edge=0, rough=0.6)
        with s.at(0, 0.014, -0.11, tilt=-17):
            s.box(0.32, 0.21, 0.009, z=-0.004, tone='#a39d94', edge=0.003, metal=0.7, rough=0.35)
            s.box(0.3, 0.19, 0.002, y=0.01, z=0.001, tone='#9fc0d2', **SCREEN)


def tray(s, x=-0.6, z=0.14, y=0.74):
    """The tray on which the folders of whoever sits here lie (`folders_…` stands in it)."""
    with s.at(x, y, z):
        s.box(0.27, 0.008, 0.34, edge=0.002, **WALNUT)
        for q in (-0.133, 0.133):
            s.box(0.008, 0.03, 0.34, q, 0, 0, edge=0.002, **WALNUT)


def set_one(s):
    tray(s)
    monitor(s, -0.12, 0.2, 9, 0.52)
    monitor(s, 0.42, 0.18, -13, 0.52, kind=1)
    keyboard(s, 0.1)
    papers(s, -0.5, -0.24, 12, 2)
    cup(s, 0.62, -0.2)


def set_two(s):
    tray(s)
    monitor(s, 0.0, 0.2, 0, 0.6, kind=1)
    keyboard(s, 0)
    lamp_table(s, 0.6, 0.2, size=0.95)
    notebook(s, 0.5, -0.2, -14, NAVY)
    cup(s, -0.42, -0.2, '#35506b')


def set_three(s):
    tray(s)
    monitor(s, -0.14, 0.2, 10, 0.52, kind=1)
    monitor(s, 0.4, 0.19, -10, 0.52)
    keyboard(s, 0.1)
    pot_small(s, 0.69, -0.12, tone='#efe7db')
    papers(s, -0.5, -0.22, -9, 3)


def set_four(s):
    tray(s)
    laptop(s, 0.34, -0.02, -16)
    monitor(s, -0.1, 0.2, 5, 0.58)
    keyboard(s, -0.1)
    lamp_table(s, 0.63, 0.22, size=0.9)
    for k, (tone_, w) in enumerate((('#6b3a2c', 0.2), ('#2f4a4d', 0.19), ('#d8cfbf', 0.17))):
        with s.at(0.6, 0.74 + 0.026 * k, -0.2, turn=4 * k - 6):
            s.box(w, 0.025, 0.26, tone=tone_, edge=0.003, rough=0.7)


def executive_desk(s):
    s.box(2.1, 0.05, 0.95, y=0.71, edge=0.01, **WALNUT)
    s.box(2.04, 0.02, 0.89, y=0.69, tone=BRASS, edge=0, **METAL)
    s.box(2.0, 0.1, 0.85, y=0.59, edge=0.004, **WALNUT)
    for x in (-0.76, 0.76):
        s.box(0.5, 0.53, 0.82, x, 0.06, 0, edge=0.006, **WALNUT)
        s.box(0.46, 0.06, 0.76, x, 0, 0, tone='#251a14', edge=0, rough=0.6)
        for k in range(3):
            s.box(0.44, 0.16, 0.014, x, 0.075 + 0.172 * k, -0.415, edge=0.003, **WALNUT)
            s.box(0.13, 0.01, 0.014, x, 0.2 + 0.172 * k, -0.427, tone=BRASS, edge=0, **METAL)
        s.box(0.36, 0.38, 0.014, x, 0.13, 0.413, edge=0.006, **WALNUT)
    s.box(1.04, 0.45, 0.02, 0, 0.14, 0.34, edge=0, **WALNUT)
    for x in (-0.26, 0.26):
        s.box(0.44, 0.34, 0.012, x, 0.19, 0.352, edge=0.005, **WALNUT)
    top = 0.76
    s.box(0.86, 0.006, 0.48, 0, top, -0.2, tone='#3b2a20', edge=0.002, seg=1, rough=0.45)
    tray(s, 0.72, 0.16, top)
    laptop(s, 0.04, -0.06, 0, y=top + 0.006)
    lamp_table(s, -0.78, 0.1, top, 1.35)
    papers(s, -0.42, -0.16, 9, 2, y=top)
    notebook(s, 0.5, -0.2, -9, NAVY, y=top)
    with s.at(-0.3, top, 0.28, turn=195):
        with s.at(tilt=-12):
            s.box(0.15, 0.19, 0.012, tone=BRASS, edge=0.003, **METAL)
            s.box(0.12, 0.16, 0.003, y=0.015, z=0.006, tone='#cfc3b2', edge=0, rough=0.3)


def reception_desk(s):
    s.box(2.6, 0.045, 0.36, y=1.0, z=0.22, mat='stone', tone='#f4ecdf', edge=0.008, rough=0.25)
    s.box(2.52, 0.9, 0.05, y=0.1, z=0.3, tone='#33251d', edge=0, rough=0.6)
    n = s.pick(36, 13)
    for k in range(n):
        s.box(2.5 / n * 0.62, 0.9, 0.034, -1.25 + 2.5 / n * (k + 0.5), 0.1, 0.335, edge=0, **WALNUT)
    s.box(2.5, 0.1, 0.32, z=0.18, tone=BRASS, edge=0, **METAL)
    s.box(2.5, 0.014, 0.02, y=0.985, z=0.37, tone='#ffd79a', glow=1, edge=0)
    for x in (-1.265, 1.265):
        s.box(0.07, 1.0, 0.76, x, 0, 0.02, mat='stone', tone='#efe4d5', edge=0.006, rough=0.3)
    s.box(2.46, 0.034, 0.6, y=0.706, z=-0.06, edge=0.006, **WALNUT)
    drawers(s, 0.95, -0.06, 0.66, WALNUT, tone='#4a3325')
    tray(s, 0.55, -0.1)
    keyboard(s, -0.18, -0.22)
    flowers(s, -0.85, 0.2, 1.045, 0.9)


def reception_set(s):
    """What burns on the desk of the reception while somebody sits there: a shape of its own, for the light under its edge is always on."""
    monitor(s, -0.18, 0.0, 6, 0.5, kind=1)
    lamp_table(s, 0.9, 0.2, 1.045, 1.0)


def folders(n):
    def make(s):
        for k in range(n):
            with s.at(0.006 * ((k * 3) % 4 - 1.5), 0.01 + 0.0135 * k, 0.005 * ((k * 5) % 3 - 1), turn=((k * 37) % 9 - 4) * 1.1):
                s.box(0.225, 0.012, 0.305, tone=('#c08a4a', '#d9c19a', '#2f4a4d', '#7a3c2e')[k % 4], edge=0.002, seg=1, rough=0.7)
                s.box(0.07, 0.006, 0.018, 0.05, 0.003, 0.155, tone=PAPER, edge=0, rough=0.9)
    return make


def cards(n):
    """What waits for a look, as sheets hung in rows."""
    def make(s):
        for k in range(n):
            with s.at(-0.86 + 0.43 * (k % 5), 1.36 - 0.56 * (k // 5), 0.024, roll=((k * 29) % 5 - 2) * 0.7):
                s.box(0.3, 0.4, 0.004, tone=('#f7f1e4', '#e9dcc6')[k % 2], edge=0, rough=0.9)
                s.box(0.3, 0.05, 0.002, 0, 0.35, 0.003, tone=('#2f4a4d', '#b28a50', '#3b4d68')[k % 3], edge=0, rough=0.7)
                s.rod(0.012, 0.012, 0, 0.4, 0.0, sides=8, tone=BRASS, edge=0, **METAL)
                for r in range(s.pick(5, 2)):
                    s.box(0.22 - 0.05 * (r % 3), 0.01, 0.001, -0.025 * (r % 3), 0.29 - 0.05 * r, 0.0035, tone='#b3a58f', edge=0)
    return make


# -- tables -------------------------------------------------------------------------------------------------------------

def flowers(s, x, z, y, size=1.0):
    """White flowers in a vase."""
    with s.at(x, y, z, scale=size):
        s.lathe([(0, 0), (0.05, 0), (0.075, 0.06), (0.06, 0.13), (0.045, 0.15), (0.05, 0.165), (0.04, 0.165), (0, 0.12)], sides=s.pick(24, 9), tone='#efe7db', rough=0.3)
        for k in range(s.pick(15, 9)):
            a = 137.5 * k
            s.leaf((0, 0.14, 0), a, 70 - 3 * k, 0.17, 0.05, bend=0.35, tone=GREENS[k % 3], rough=0.5)
        for k in range(s.pick(14, 9)):
            a, r = math.radians(137.5 * k), 0.031 * math.sqrt(k)
            y1 = 0.31 - r * r * 5.2 + 0.006 * (k * 5 % 3)
            open_ = s.pick([(0, 0), (0.036, 0.012), (0.041, 0.034), (0.024, 0.039), (0.016, 0.031), (0, 0.036)], [(0, 0), (0.03, 0.006), (0.04, 0.03), (0.022, 0.04), (0, 0.034)])
            s.lathe(open_, x=r * math.sin(a), y=y1, z=r * math.cos(a), sides=s.pick(8, 6), smooth=180, tone=('#fbf7ef', '#f4ecdd', '#fffdf8')[k % 3], rough=0.8)


def places(s, seats, y):
    """Before every chair a sheet, a pen and a glass."""
    for x, z, turn in seats:
        with s.at(x, 0, z, turn=turn):
            papers(s, 0, 0, 3, 1, y=y)
            if s.fine:
                s.tube([(0.14, y + 0.005, -0.08), (0.15, y + 0.005, 0.06)], 0.004, sides=6, tone='#2a2623', rough=0.3)
            s.lathe([(0, 0), (0.028, 0), (0.033, 0.09), (0, 0.09)], x=-0.18, y=y, z=-0.08, sides=s.pick(12, 7), mat='glass', tone='#dfecee', rough=0.05)


def oval(w, d, n):
    return [((w / 2) * math.copysign(abs(math.sin(a)) ** (2 / 2.6), math.sin(a)), (d / 2) * math.copysign(abs(math.cos(a)) ** (2 / 2.6), math.cos(a))) for a in (2 * math.pi * k / n for k in range(n))]


def table_oval(w, d, kind, feet):
    def make(s):
        import json
        from pathlib import Path
        seats = json.loads((Path(__file__).resolve().parents[3] / 'backend/resources/office/furniture.json').read_text())[kind]['seats']
        n = s.pick(44, 24)
        s.plate(oval(w, d, n), 0.05, y=0.7, edge=0.012, **{**WALNUT, 'rough': 0.3})
        s.plate(oval(w - 0.05, d - 0.05, n), 0.016, y=0.685, tone=BRASS, edge=0, **METAL)
        s.plate(oval(w - 0.62, d - 0.62, n), 0.0025, y=0.7495, tone='#4a3023', edge=0, rough=0.35)
        s.plate(oval(w - 0.66, d - 0.66, n), 0.0035, y=0.7495, edge=0, **{**WALNUT, 'rough': 0.3})
        for x in feet:
            s.lathe([(0, 0), (0.36, 0), (0.36, 0.04), (0.2, 0.07), (0.17, 0.3), (0.2, 0.6), (0.34, 0.69), (0, 0.69)], x=x, sides=s.pick(32, 12), **WALNUT)
            s.rod(0.365, 0.022, x, 0.012, 0, sides=s.pick(32, 12), tone=BRASS, edge=0, **METAL)
        flowers(s, 0, 0, 0.753, 1.25)
        spots = []
        for q in seats:
            a = math.radians(q['turn'])
            spots.append((q['x'] + math.sin(a) * 0.58, q['z'] + math.cos(a) * 0.58, q['turn']))
        places(s, spots, 0.752)
        for x in [v for v in feet if v]:
            f.carafe(s, x * 0.72, 0, 0.753)
    return make


def table_round_6(s):
    s.lathe([(0, 0.7), (0.93, 0.7), (0.95, 0.712), (0.95, 0.738), (0.938, 0.75), (0, 0.75)], sides=s.pick(64, 28), **{**WALNUT, 'rough': 0.3})
    s.lathe([(0.66, 0.7505), (0.68, 0.7505)], sides=s.pick(48, 24), tone=BRASS, **METAL)
    s.lathe([(0, 0), (0.42, 0), (0.42, 0.04), (0.22, 0.07), (0.19, 0.3), (0.22, 0.6), (0.4, 0.69), (0, 0.69)], sides=s.pick(36, 14), **WALNUT)
    flowers(s, 0, 0, 0.75, 1.2)
    places(s, [(-0.68 * math.sin(math.radians(60 * k + 30)), -0.68 * math.cos(math.radians(60 * k + 30)), 60 * k + 30) for k in range(6)], 0.75)


def low_table_round(s):
    s.lathe([(0, 0.385), (0.38, 0.385), (0.4, 0.395), (0.4, 0.41), (0.39, 0.42), (0, 0.42)], sides=s.pick(48, 18), mat='stone', tone='#f4ecdf', rough=0.2)
    s.lathe([(0.392, 0.38), (0.402, 0.38), (0.402, 0.39), (0.392, 0.39)], sides=s.pick(48, 18), tone=BRASS, **METAL)
    for k in range(3):
        a = math.radians(120 * k + 30)
        s.tube([(0.3 * math.sin(a), 0.385, 0.3 * math.cos(a)), (0.34 * math.sin(a), 0, 0.34 * math.cos(a))], 0.012, sides=s.pick(8, 5), tone=BRASS, **METAL)
    flowers(s, -0.06, -0.05, 0.42, 0.95)
    for k, tone_ in enumerate(('#2f4a4d', '#cdbfa8')):
        with s.at(0.2, 0.42 + 0.022 * k, 0.1, turn=24 - 14 * k):
            s.box(0.25 - 0.03 * k, 0.021, 0.18, tone=tone_, edge=0.003, rough=0.7)


def coffee_table(s):
    s.plate(rounded(1.0, 0.6, 0.12, s.pick(5, 2)), 0.028, y=0.372, mat='stone', tone='#f0e7da', rough=0.22)
    for x in (-0.36, 0.36):
        for z in (-0.17, 0.17):
            s.rod(0.013, 0.372, x, 0, z, sides=s.pick(8, 5), tone=BRASS, **METAL)
    s.plate(rounded(0.8, 0.42, 0.06, 3), 0.014, y=0.14, edge=0.004, **WALNUT)
    flowers(s, 0.22, 0, 0.4, 0.8)


def model_table(s):
    """A table with a model on it: blocks of pale wood on a base, of nothing in particular."""
    s.box(1.5, 0.045, 1.0, y=0.7, edge=0.008, **WALNUT)
    for x in (-0.66, 0.66):
        s.box(0.08, 0.7, 0.86, x, 0, 0, edge=0.006, **WALNUT)
    s.box(1.24, 0.03, 0.16, 0, 0.3, 0, edge=0.004, **WALNUT)
    s.box(1.3, 0.02, 0.82, y=0.745, tone='#efe6d8', edge=0.004, rough=0.7)
    for k, (x, z, w, d, h) in enumerate(((-0.42, -0.2, 0.2, 0.16, 0.16), (-0.42, 0.12, 0.16, 0.24, 0.09), (-0.12, -0.22, 0.14, 0.14, 0.24), (-0.1, 0.16, 0.24, 0.16, 0.07), (0.18, -0.16, 0.2, 0.2, 0.12), (0.2, 0.18, 0.12, 0.12, 0.2), (0.46, 0.0, 0.16, 0.36, 0.1))):
        s.box(w, h, d, x, 0.765, z, mat='oak', edge=0.003, rough=0.6)
        s.box(w * 0.8, 0.012, d * 0.8, x, 0.765 + h, z, tone='#fbf5ea', edge=0, rough=0.7)
    for k in range(s.pick(14, 7)):
        a = 137.5 * k
        s.lathe([(0, 0), (0.022, 0.02), (0.016, 0.045), (0, 0.06)], x=0.58 * math.sin(a), y=0.765, z=0.34 * math.cos(a * 1.7), sides=6, tone='#6d8460', rough=0.9)


# -- shelves ------------------------------------------------------------------------------------------------------------

BOOK = ('x-', 'x+', 'y+', 'z+')  # of what stands in a shelf the back and the foot are never seen
SPINES = ['#5c2f24', '#2c3d4f', '#c7b08a', '#7a4a2c', '#31473f', '#8f7a5c', '#3a2c26', '#a98952', '#d8cab2', '#6b3a34']


def books(s, x1, x2, y, z, deep, seed, tones=SPINES, most=0.27, even=False):
    x, k = x1, seed
    while x < x2 - 0.02:
        w = (0.026 + 0.006 * ((k * 7) % 4)) * s.pick(1, 2.4)
        h = most * (0.94 if even else 0.74 + 0.06 * ((k * 3) % 5))
        if not even and (k * 11) % 13 == 0:
            x += 0.05
        elif x + w < x2:
            s.box(w * 0.93, h, deep * (0.8 + 0.04 * (k % 4)), x + w / 2, y, z, tone=tones[(k * 7 + seed) % len(tones)], edge=0, rough=0.55, shown=BOOK)
        x += w
        k += 1
    if s.fine and even:  # a line of gold runs over the backs
        for q in (0.2, 0.78):
            s.box(x2 - x1 - 0.04, most * 0.94 * 0.022, 0.002, (x1 + x2) / 2 - 0.01, y + most * 0.94 * q, z + deep * 0.46 + 0.001, tone=BRASS, edge=0, **METAL)


def case(s, w, h, levels, posts, doors=0.0, d=0.35):
    """A case of walnut with its boards and a line of light below each."""
    for x in posts:
        s.box(0.034, h, d, x, 0, 0, edge=0.004, **WALNUT)
    s.box(w - 0.04, h - 0.04, 0.012, 0, 0.03, -d / 2 + 0.01, tone='#7d583f', edge=0, rough=0.7)
    s.box(w, 0.045, d + 0.02, 0, h - 0.045, 0, edge=0.005, **WALNUT)
    s.box(w - 0.02, 0.07, d - 0.02, 0, 0, -0.01, tone='#2b1f18', edge=0)
    for n, y in enumerate(levels):
        s.box(w - 0.03, 0.026, d - 0.02, 0, y, 0, edge=0.003, seg=1, **WALNUT)
        if n:
            s.box(w - 0.06, 0.008, 0.016, 0, y - 0.008, d / 2 - 0.05, tone='#ffd08a', glow=0.9, edge=0)
    s.box(w - 0.06, 0.008, 0.016, 0, h - 0.053, d / 2 - 0.05, tone='#ffd08a', glow=0.9, edge=0)
    if doors:
        for a, b in zip(posts, posts[1:]):
            s.box(b - a - 0.044, doors, 0.018, (a + b) / 2, 0.075, d / 2 - 0.006, edge=0.004, **WALNUT)
            s.box(b - a - 0.16, doors - 0.12, 0.01, (a + b) / 2, 0.135, d / 2 + 0.004, edge=0.004, **WALNUT)
            s.box(0.1, 0.009, 0.014, (a + b) / 2, 0.075 + doors - 0.035, d / 2 + 0.01, tone=BRASS, edge=0, **METAL)


POSTS, LEVELS = (-0.783, 0, 0.783), (0.47, 0.85, 1.23, 1.6)


def vase(s, x, y, z=0, k=0):
    s.lathe([(0, 0), (0.05, 0), (0.08, 0.08), (0.05, 0.17), (0.028, 0.2), (0.034, 0.22), (0.026, 0.22), (0, 0.18)], x=x, y=y, z=z, sides=s.pick(20, 8), tone=('#e4d6c0', '#31473f', '#a9713f')[k % 3], rough=0.35)


def bookshelf(s):
    case(s, 1.6, 2.0, LEVELS, POSTS, 0.38)
    plan = ['b', 'v', 'o', 'b', 'b', 'o', 'v', 'b']
    for n, what in enumerate(plan):
        x1, y = (-0.76 if n % 2 == 0 else 0.022), LEVELS[n // 2] + 0.026
        if what == 'b':
            books(s, x1, x1 + 0.74, y, -0.01, 0.24, 3 + 5 * n)
        elif what == 'v':
            books(s, x1, x1 + 0.42, y, -0.01, 0.24, 4 + 3 * n)
            vase(s, x1 + 0.58, y, k=n)
        else:
            books(s, x1 + 0.36, x1 + 0.74, y, -0.01, 0.24, 8 + 3 * n)
            for k in range(3):
                with s.at(x1 + 0.17, y + 0.034 * k, 0, turn=6 - 7 * k):
                    s.box(0.26 - 0.03 * k, 0.032, 0.2, tone=SPINES[(n + 3 * k) % len(SPINES)], edge=0.003, seg=1, rough=0.6)


def law_shelf(s):
    """Rows of bound volumes, all alike, from the floor to the top."""
    levels = (0.09, 0.47, 0.85, 1.23, 1.6)
    case(s, 1.6, 2.0, levels, POSTS)
    for n in range(10):
        x1, y = (-0.76 if n % 2 == 0 else 0.022), levels[n // 2] + 0.026
        books(s, x1, x1 + 0.74, y, -0.01, 0.25, 3 + n, [('#6b2f22', '#6b2f22', '#7a3a2a'), ('#8a6238', '#93693d', '#8a6238'), ('#27382f', '#2c4037', '#27382f')][(n // 2 + n) % 3], 0.3, True)


def binder_shelf(s):
    """Binders with a pale label, box after box."""
    levels = (0.09, 0.47, 0.85, 1.23, 1.6)
    case(s, 1.6, 2.0, levels, POSTS)
    for n in range(10):
        x1, y = (-0.76 if n % 2 == 0 else 0.022), levels[n // 2] + 0.026
        for k in range(9):
            if (k * 5 + n * 3) % 11 == 0:
                continue
            x = x1 + 0.041 + 0.0815 * k
            s.box(0.074, 0.3, 0.26, x, y, -0.02, tone=('#3a4552', '#8d7a62', '#56604f', '#3a4552', '#b9a585')[(k // 3 + n) % 5], edge=0, rough=0.6, shown=BOOK)
            s.painted(0.05, 0.1, 1, 1, lambda p: '#f1e8d8', y=y + 0.15, x=x, z=0.1115, rough=0.9)


def product_shelf(s):
    """Plain jars and boxes, each lit."""
    levels = (0.47, 0.85, 1.23, 1.6)
    case(s, 1.6, 2.0, levels, POSTS, 0.38)
    glaze = ('#f1e8d8', '#b9713f', '#5f7a6b', '#d8b98c', '#3e5560', '#efe0c8')
    for n in range(8):
        x1, y = (-0.76 if n % 2 == 0 else 0.022), levels[n // 2] + 0.026
        for k in range(4):
            x = x1 + 0.1 + 0.18 * k
            tone_ = glaze[(k + n * 2) % 6]
            if (k + n) % 3 == 0:
                s.box(0.12, 0.16 + 0.04 * (k % 3), 0.12, x, y, 0, tone=tone_, edge=0.004, rough=0.6)
            elif (k + n) % 3 == 1:
                s.lathe([(0, 0), (0.055, 0), (0.06, 0.01), (0.06, 0.12), (0.045, 0.14), (0.045, 0.165), (0, 0.165)], x=x, y=y, sides=s.pick(20, 8), tone=tone_, rough=0.25)
            else:
                s.lathe([(0, 0), (0.035, 0), (0.038, 0.17), (0.014, 0.2), (0.014, 0.24), (0, 0.24)], x=x, y=y, sides=s.pick(16, 7), tone=tone_, rough=0.25)


def ledger_shelf(s):
    """A long low case of ledgers and files, a lamp on it."""
    case(s, 1.8, 1.15, (0.09, 0.44, 0.78), (-0.883, -0.3, 0.3, 0.883), d=0.4)
    for n in range(9):
        x1, y = (-0.86, -0.278, 0.322)[n % 3], (0.09, 0.44, 0.78)[n // 3] + 0.026
        books(s, x1, x1 + 0.55, y, -0.01, 0.27, 3 + n, [('#24384f', '#2b425c', '#24384f'), ('#8a6238', '#a5793f', '#8a6238'), ('#6b2f22', '#24384f', '#cbb48c')][n % 3], 0.27, True)
    lamp_table(s, 0.66, 0, 1.15, 1.15)
    for k, tone_ in enumerate(('#24384f', '#a5793f', '#24384f')):
        with s.at(-0.5, 1.15 + 0.045 * k, 0, turn=5 - 6 * k):
            s.box(0.36 - 0.02 * k, 0.044, 0.27, tone=tone_, edge=0.004, rough=0.55)
    pot_small(s, 0.08, 0, y=1.15, tone='#efe7db')


def credenza(s):
    s.box(1.8, 0.62, 0.43, y=0.13, edge=0.005, **WALNUT)
    s.box(1.8, 0.03, 0.45, y=0.75, mat='stone', tone='#f0e7da', edge=0.005, rough=0.22)
    for x in (-0.8, 0.8):
        s.box(0.03, 0.13, 0.36, x, 0, 0, tone=BRASS, edge=0.003, **METAL)
    for k in range(4):
        s.box(0.42, 0.55, 0.014, -0.66 + 0.44 * k, 0.165, 0.22, edge=0.004, **WALNUT)
        s.box(0.01, 0.14, 0.014, -0.47 + 0.44 * k - (0.38 if k % 2 else 0), 0.5, 0.232, tone=BRASS, edge=0, **METAL)
    lamp_table(s, 0.62, 0, 0.78, 1.3)
    flowers(s, -0.62, 0, 0.78, 1.0)
    for k, tone_ in enumerate(('#5c2f24', '#cdbfa8', '#2f4a4d')):
        with s.at(-0.05, 0.78 + 0.03 * k, 0, turn=5 - 8 * k):
            s.box(0.3 - 0.02 * k, 0.029, 0.22, tone=tone_, edge=0.003, rough=0.7)


# -- on the wall --------------------------------------------------------------------------------------------------------

def scene(kind):
    """A landscape of no place: sky, far hills one behind the other, water or a field, in a few warm tones."""
    sky, glow, hills, low = [('#9fb4bd', '#fbe6bd', ['#a9aba6', '#7f8a80', '#586657', '#3c4838'], '#a8946a'), ('#dcb48a', '#fdeac4', ['#c39474', '#97695a', '#66504a', '#443a36'], '#b98e64'), ('#93a7a5', '#efe6d0', ['#9db0ae', '#6f8a8b', '#456066', '#2f4449'], '#8fa6a4')][kind]

    def paint(p):
        x, y = p[0] / 1.42 + 0.5, p[1] / 0.82
        tone_ = mix(glow, sky, (y - 0.42) * 1.9)
        tone_ = mix(tone_, '#fff1d0', max(0, 1 - math.hypot((x - (0.68, 0.3, 0.55)[kind]) * 1.6, (y - 0.56) * 2.4) * 3) * 0.8)
        for k, h in enumerate(hills):
            line = 0.56 - 0.1 * k + 0.07 * math.sin(x * (5 + 2 * k) + k * 2.1 + kind) + 0.03 * math.sin(x * (17 + 5 * k) + k + kind * 2)
            if y < line:
                tone_ = mix(h, glow, max(0, 0.3 - (line - y) * 2.2) * (1 - 0.18 * k))
        if y < 0.2:
            tone_ = mix(low, glow, 0.35 + 0.35 * math.sin(y * 90 + 3 * math.sin(x * 9)) * (1 - y * 4))
        return tone_
    return paint


def picture(kind):
    def make(s):
        for x in (-0.785, 0.785):
            s.box(0.03, 0.98, 0.045, x, 1.0, 0, tone=BRASS, edge=0.004, **METAL)
        for y in (1.0, 1.95):
            s.box(1.6, 0.03, 0.045, 0, y, 0, tone=BRASS, edge=0.004, **METAL)
        s.box(1.54, 0.93, 0.01, 0, 1.025, -0.01, tone='#efe6d6', edge=0, rough=0.9)
        s.painted(1.42, 0.82, s.pick(44, 26), s.pick(26, 16), scene(kind), y=1.08, z=0.002, rough=0.6)
    return make


def relief(s):
    """Curved bands of wood and brass, one over the other."""
    s.box(1.6, 0.95, 0.03, 0, 1.03, -0.018, tone='#d9c8b0', edge=0.006, rough=0.8)
    n = s.pick(26, 12)
    for k in range(n):
        x = -0.76 + 1.52 * (k + 0.5) / n
        h = 0.5 + 0.28 * math.sin(k / n * 6.0) + 0.1 * math.sin(k / n * 15)
        s.box(1.52 / n * 0.7, h, 0.028, x, 1.07 + (0.87 - h) * (0.5 + 0.4 * math.sin(k / n * 4.4)), 0.012, edge=0.004, seg=1, **({'tone': BRASS, **METAL} if k % 6 == 2 else {'mat': 'walnut' if k % 2 else 'oak', 'rough': 0.5}))


def swatches(s):
    """Colours and cloth, pinned in rows."""
    s.box(2.0, 1.05, 0.03, 0, 0.95, -0.022, tone='#e9decd', edge=0.006, rough=0.9)
    tones = ['#b9552f', '#e0a24f', '#f0d9b0', '#8a3b2c', '#2f5d62', '#7fa39a', '#d9b7a0', '#24384f', '#c98a6a', '#efe6d6', '#5b7350', '#a98952', '#d06a48', '#9db4bd', '#6b2f3a', '#e8c987']
    for r in range(3):
        for c in range(7):
            k = r * 7 + c
            w, h = 0.225, 0.27
            x, y = -0.81 + 0.27 * c, 1.0 + 0.33 * r
            s.box(w, h, 0.012, x, y, 0.0, mat='cloth' if k % 3 == 0 else 'plain', tone=tones[(k * 5) % len(tones)], edge=0.003, seg=1, rough=0.9 if k % 3 == 0 else 0.55)


def plan_board(s):
    """A quiet plan: lanes and bars, nothing to read."""
    s.box(2.2, 1.1, 0.03, 0, 0.9, -0.022, tone='#2d3b40', edge=0.006, rough=0.5)
    for y in (0.89, 1.985):
        s.box(2.22, 0.02, 0.045, 0, y, -0.012, tone=BRASS, edge=0.003, **METAL)
    for r in range(6):
        y = 1.02 + 0.155 * r
        s.box(2.04, 0.004, 0.002, 0, y - 0.03, -0.006, tone='#5a6a6c', edge=0)
        x = -0.98 + 0.09 * ((r * 5) % 4)
        for k in range(3):
            w = 0.24 + 0.13 * ((r * 3 + k * 5) % 4)
            if x + w > 1.0:
                break
            s.box(w, 0.07, 0.008, x + w / 2, y, -0.004, tone=('#d8b98c', '#7fa39a', '#e9decd', '#b9713f')[(r + k * 3) % 4], edge=0.002, seg=1, rough=0.6)
            x += w + 0.07 + 0.05 * ((r + k) % 3)


def dark_screens(s):
    """A row of dark screens, a small quiet light on each."""
    s.box(2.2, 1.0, 0.03, 0, 0.98, -0.034, edge=0.006, **WALNUT)
    for r in range(2):
        for c in range(3):
            x, y = -0.72 + 0.72 * c, 1.01 + 0.48 * r
            s.box(0.69, 0.45, 0.04, x, y, -0.002, tone='#15171b', edge=0.006, rough=0.3)
            s.box(0.66, 0.42, 0.002, x, y + 0.015, 0.019, tone='#1b2733', edge=0, rough=0.08)
            for k in range(s.pick(5, 3)):
                s.box(0.1 + 0.09 * ((k * 3 + c + r) % 4), 0.008, 0.001, x - 0.18 + 0.045 * ((k * 3 + c + r) % 4), y + 0.33 - 0.055 * k, 0.0205, tone='#4d7f8c', edge=0, glow=0.35, rough=0.3)


def wall_screen(s):
    """The screen of a meeting room: lit while a meeting is held, with a quiet plate and nothing on it."""
    s.box(2.0, 1.12, 0.05, 0, 0.88, -0.012, tone='#17181b', edge=0.008, rough=0.25)
    if s.fine:
        s.box(2.02, 0.012, 0.03, 0, 0.87, -0.016, tone=BRASS, edge=0, **METAL)

    def quiet(p):
        return mix('#2c6a6c', '#143443', math.hypot(p[0] * 0.7 + 0.25, p[1] - 0.75) * 1.05)
    s.painted(1.94, 1.06, 12, 8, quiet, y=0.91, z=0.0145, metal=1, glow=0.6, rough=0.15)


def green_wall(s):
    """A wall of living green in a frame of walnut."""
    def beds(p):  # the leaves further in: they are green too, in soft patches, and no hole between those in front
        patch = math.sin(p[0] * 7.1 + 1.3) * math.sin(p[1] * 8.3 - p[0] * 2.7) + 0.6 * math.sin(p[0] * 17 + p[1] * 13)
        return mix(mix('#3f6a35', '#527c40', 0.5 + patch * 0.55), '#7f9d58', max(0, patch - 0.8))
    s.box(2.2, 1.7, 0.05, 0, 0.3, -0.07, tone='#3f6a35', edge=0, rough=1)
    s.painted(2.12, 1.68, s.pick(24, 15), s.pick(19, 12), beds, y=0.31, z=-0.044, rough=0.8)
    for x in (-1.08, 1.08):
        s.box(0.045, 1.76, 0.15, x, 0.27, -0.02, edge=0.004, **WALNUT)
    for y in (0.24, 1.95):
        s.box(2.2, 0.045, 0.15, 0, y, -0.02, edge=0.004, **WALNUT)
    n = s.pick(250, 130)
    for k in range(n):
        x = -0.85 + 1.7 * ((k * 0.5698403) % 1)
        y = 0.34 + 1.56 * ((k * 0.7548777 + 0.31) % 1)
        band = math.sin(x * 3.2 + y * 2.1) + math.sin(y * 5 - x * 1.4)
        tone_ = GREENS[k % 4] if band < 0.4 else ('#6f8f4a', '#86a35c', '#5b8048')[k % 3]
        size = (0.19 + 0.07 * ((k * 7) % 5) / 4) * s.pick(1.15, 1.55)
        s.leaf((x, y, -0.045), 137.5 * k % 150 - 75, 14 + 12 * (k % 4), size, size * s.pick(0.58, 0.66), bend=0.62, tone=tone_, rough=0.5)


def curtain(s):
    """Linen in folds, from the ceiling to the floor."""
    n = s.pick(28, 14)

    def at(u, v):
        return (u - 0.5) * (0.42 + 0.03 * v), 0.02 + 2.36 * v, 0.03 * math.sin(u * math.pi * 7) * (1.15 - 0.3 * v)
    s.shell(at, n, s.pick(5, 2), 0.004, mat='cloth', tone='#d9c6ab', rough=0.95)
    s.box(0.44, 0.03, 0.05, y=2.37, tone=BRASS, edge=0.004, **METAL)


def review_wall(s):
    """A board where finished work is looked at together; the cards on it are as many as wait (`cards_…`)."""
    s.box(2.32, 1.24, 0.03, y=0.62, tone='#3b4a4c', edge=0.006, rough=0.75)
    for y in (0.59, 1.86):
        s.box(2.4, 0.04, 0.06, y=y, edge=0.005, **WALNUT)
    for x in (-1.18, 1.18):
        s.box(0.04, 1.9, 0.06, x, 0, 0, edge=0.006, **WALNUT)
        s.box(0.05, 0.03, 0.12, x * 0.985, 0, 0, edge=0.006, **WALNUT)


def display(s):
    for x in (-0.45, 0.45):
        s.box(0.04, 1.1, 0.03, x, 0, -0.022, edge=0.005, **DARK)
    s.box(1.0, 0.03, 0.075, 0, 0, 0, edge=0.006, **DARK)
    s.box(1.8, 1.03, 0.04, y=0.86, z=0.005, tone='#17181b', edge=0.006, rough=0.3)
    s.painted(1.76, 0.99, 10, 6, lambda p: mix('#2c6a6c', '#143443', math.hypot(p[0] * 0.8 + 0.2, p[1] - 0.7)), y=0.88, z=0.0262, metal=1, glow=0.55, rough=0.15)


# -- green --------------------------------------------------------------------------------------------------------------

def tub(s, r, h, tone_='#e6dccd'):
    """A pot that narrows to its foot, with earth in it."""
    s.lathe([(0, 0), (r * 0.72, 0), (r * 0.75, 0.012), (r, h - 0.02), (r, h), (r * 0.9, h), (r * 0.88, h - 0.04), (0, h - 0.04)], sides=s.pick(32, 12), tone=tone_, rough=0.45)
    s.lathe([(0, h - 0.034), (r * 0.885, h - 0.04)], sides=s.pick(18, 8), tone='#33251a', rough=1)


def plant_tall(s):
    """A kentia: long fronds that rise and hang over, leaf beside leaf."""
    tub(s, 0.22, 0.44)
    fronds = s.pick(11, 9)
    for b in range(fronds):
        a = math.radians(137.5 * b + 20)
        up = 1.0 - 0.45 * b / fronds
        reach = 0.3 + 0.24 * b / fronds
        top = 0.62 + 0.8 * up
        line = [(0.04 * math.sin(a), 0.4, 0.04 * math.cos(a)), (reach * 0.3 * math.sin(a), 0.42 + top * 0.62, reach * 0.3 * math.cos(a)), (reach * 1.0 * math.sin(a), 0.4 + top * 0.86, reach * 1.0 * math.cos(a))]
        point = lambda t: [line[0][j] * (1 - t) ** 2 + 2 * line[1][j] * t * (1 - t) + line[2][j] * t * t for j in range(3)]
        s.tube([point(k / 5) for k in range(6)], 0.007, sides=s.pick(5, 3), tone='#6d7f45', rough=0.7)
        n = s.pick(11, 7)
        for k in range(n):
            t = 0.34 + 0.66 * k / (n - 1)
            p = point(t)
            size = (0.36 * math.sin(math.pi * (0.22 + 0.72 * (k + 1) / n)) + 0.06)
            for side in (-1, 1):
                s.leaf(p, math.degrees(a) + side * (62 - 34 * t), 26 - 10 * t, size, 0.05 * s.pick(1, 1.7), bend=0.52, fold=0.2, tone=GREENS[(b + k) % 4] if (b * 3 + k) % 5 else '#5c8a4a', rough=0.42)


def plant_tall_two(s):
    """A fig with broad dark leaves."""
    tub(s, 0.21, 0.4, '#3a3632')
    stems = [((0, 0.36, 0), (0.05, 0.95, 0.02), (0.02, 1.55, 0.0)), ((0.03, 0.36, 0.03), (0.16, 0.8, 0.1), (0.2, 1.24, 0.16)), ((-0.03, 0.36, -0.02), (-0.16, 0.76, -0.08), (-0.2, 1.14, -0.12))]
    for i, line in enumerate(stems):
        s.tube(line, 0.014, sides=s.pick(7, 4), round_=0.3, tone='#6b5743', rough=0.9)
        n = s.pick((20, 14, 13)[i], (13, 9, 8)[i])
        for k in range(n):
            t = 0.24 + 0.76 * k / max(1, n - 1)
            a, b, c = line
            p = [a[j] * (1 - t) ** 2 + 2 * b[j] * t * (1 - t) + c[j] * t * t for j in range(3)]
            size = (0.34 - 0.1 * t) * s.pick(1, 1.18)
            s.leaf(p, 137.5 * k + 70 * i, 14 + 52 * t + 8 * (k % 3), size, size * 0.66, bend=0.42 + 0.1 * (k % 3), fold=0.18, tone=('#23492a', '#2d5a31', '#386b3a', '#4a7a42')[(k + i) % 4], rough=0.32)


def plant_tall_three(s):
    """A dragon tree: three stems, each with a crown of long blades."""
    tub(s, 0.21, 0.42, '#d9c6ab')
    for i, (x, z, h) in enumerate(((0.02, -0.04, 1.32), (-0.09, 0.05, 0.98), (0.1, 0.06, 0.72))):
        s.tube([(x * 0.6, 0.38, z * 0.6), (x, h * 0.6 + 0.1, z), (x * 1.3, h, z * 1.3)], 0.022, sides=s.pick(8, 5), round_=0.2, tone='#8a7355', rough=0.95)
        n = s.pick(28, 15)
        for k in range(n):
            t = k / n
            s.leaf((x * 1.3, h - 0.03 + 0.06 * t, z * 1.3), 137.5 * k + 60 * i, 4 + 78 * t, 0.5 - 0.08 * t, 0.05 * s.pick(1, 1.5), bend=0.48 - 0.25 * t, fold=0.3, tone=('#2f5a30', '#3f6f3a', '#5c8a4a')[k % 3], rough=0.4)


def plant_low(s):
    tub(s, 0.17, 0.28)
    n = s.pick(34, 18)
    for k in range(n):
        s.leaf((0.03 * math.sin(k), 0.25, 0.03 * math.cos(k)), 137.5 * k, 84 - 60 * (k / n), 0.3 + 0.03 * (k % 3), 0.11 * s.pick(1, 1.25), bend=0.55, tone=GREENS[k % 4] if k % 6 else '#5c8a4a', rough=0.4)


def planter(s):
    s.box(1.6, 0.4, 0.35, tone='#e6dccd', edge=0.012, rough=0.45)
    s.box(1.61, 0.03, 0.36, y=0.02, tone=BRASS, edge=0.003, **METAL)
    s.box(1.5, 0.01, 0.27, y=0.395, tone='#33251a', edge=0, rough=1)
    n = s.pick(110, 56)
    for k in range(n):
        x = -0.72 + 1.44 * ((k * 0.7548777) % 1)
        z = -0.08 + 0.16 * ((k * 0.5698403) % 1)
        wide = k % 3 == 0
        s.leaf((x, 0.39, z), 137.5 * k, 80 - 34 * (k % 4) / 3, 0.32 + 0.1 * ((k * 7) % 5) / 4, (0.13 if wide else 0.05) * s.pick(1, 1.35), bend=0.3 + 0.12 * (k % 3), tone=GREENS[(k * 3) % 4] if k % 5 else '#5c8a4a', rough=0.42)


# -- on the floor -------------------------------------------------------------------------------------------------------

def rug(w, d, r=0.05):
    """Wool with a border, and a pattern so quiet that it is felt more than seen."""
    def make(s):
        s.plate(rounded(w, d, r, 6 if r > 0.1 else 3), 0.012, mat='cloth', edge=0.004, dyed=1, rough=0.97)
        inner = lambda by: rounded(w - by, d - by, max(0.02, r - by / 2), 6 if r > 0.1 else 3)
        s.plate(inner(0.22), 0.0134, mat='cloth', edge=0, tone='#8d7a66', dyed=1, rough=0.97)
        s.plate(inner(0.27), 0.0146, mat='cloth', edge=0, tone='#f6efe4', dyed=1, rough=0.97)
        n = max(3, round(w / 0.6))
        m = max(3, round(d / 0.6))
        for i in range(n):
            for j in range(m):
                x, z = (w - 0.5) * ((i + 0.5) / n - 0.5), (d - 0.5) * ((j + 0.5) / m - 0.5)
                if s.fine and (abs(x) * 2 / w) ** 4 + (abs(z) * 2 / d) ** 4 < (0.9 if r < 0.1 else 0.62):
                    s.plate([(x - 0.2, z), (x, z - 0.2), (x + 0.2, z), (x, z + 0.2)], 0.0153, mat='cloth', edge=0, tone='#eee5d7' if (i + j) % 2 else '#f1e9dc', dyed=1, rough=0.97)
    return make


CHAIRS = {'chair_task': chair_task, 'chair_exec': chair_exec, 'chair_meet': chair_meet, 'chair_guest': chair_guest, 'chair_shell': f.chair_shell}
DESKS = {'desk_walnut': desk_walnut, 'desk_panel': desk_panel, 'desk_slim': desk_slim}
SETS = {'reception_set': reception_set, 'set_one': set_one, 'set_two': set_two, 'set_three': set_three, 'set_four': set_four}
COUNTS = {**{f'folders_{n}': folders(n) for n in range(1, 10)}, **{f'cards_{n}': cards(n) for n in range(1, 10)}}
WALL = {
    'picture_one': picture(0), 'picture_two': picture(1), 'picture_three': picture(2), 'relief': relief, 'swatches': swatches, 'plan_board': plan_board,
    'dark_screens': dark_screens, 'green_wall': green_wall, 'wall_screen': wall_screen, 'wall_lamp': wall_lamp, 'curtain': curtain,
}
PIECES = {
    'executive_desk': executive_desk, 'reception_desk': reception_desk, 'table_round_4': f.table_round_4, 'table_8': f.table_8, 'table_12': f.table_12,
    'table_round_6': table_round_6, 'table_oval_10': table_oval(3.9, 1.75, 'table_oval_10', (-0.95, 0, 0.95)), 'table_oval_14': table_oval(5.5, 1.95, 'table_oval_14', (-1.7, 0, 1.7)),
    'sofa': f.sofa, 'armchair': f.armchair, 'coffee_table': coffee_table, 'low_table_round': low_table_round, 'side_table': side_table, 'credenza': credenza, 'model_table': model_table,
    'review_wall': review_wall, 'display': display, 'bookshelf': bookshelf, 'law_shelf': law_shelf, 'binder_shelf': binder_shelf, 'product_shelf': product_shelf, 'ledger_shelf': ledger_shelf,
    'cabinet': f.cabinet, 'divider': f.divider, 'coffee_bar': f.coffee_bar, 'printer': f.printer,
    'plant_tall': plant_tall, 'plant_tall_two': plant_tall_two, 'plant_tall_three': plant_tall_three, 'plant_low': plant_low, 'planter': planter,
    'floor_lamp': floor_lamp, 'rug': rug(2.4, 1.7), 'rug_large': rug(3.6, 2.6), 'rug_wide': rug(5.4, 3.7, 1.0),
}
ALL = {**CHAIRS, **DESKS, **SETS, **COUNTS, **PIECES, **WALL}
FLAT = {*SETS, *COUNTS, *WALL, 'rug', 'rug_large', 'rug_wide'}  # these leave no shade on the floor
