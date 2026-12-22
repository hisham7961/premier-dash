"""pack.py DIR SUFFIX OUTPREFIX [CUT] [NAMES…] — the content of many page pictures, cropped and set in columns to be read by eye."""
import glob, os, sys
from PIL import Image, ImageDraw, ImageFont
d, suffix, out, *rest = sys.argv[1:]
cut = int(rest[0]) if rest else 2800
names = rest[1:] or [os.path.basename(f)[:-len(suffix) - 5] for f in sorted(glob.glob(f'{d}/*-{suffix}.png'))]
COL, H, SCALE, PER = 640, 1960, 0.665, 4
if 'phone' in suffix: COL, SCALE, PER = 420, 1.0, 6
font = ImageFont.truetype('/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', 15)
columns, col, y = [], Image.new('RGB', (COL, H), '#777'), 0
def push():
    global col, y
    columns.append(col); col = Image.new('RGB', (COL, H), '#777'); y = 0
for n in names:
    im = Image.open(f'{d}/{n}-{suffix}.png').convert('RGB')
    if 'desktop' in suffix: im = im.crop((0, 48, 968, im.height) if suffix.startswith('ar') else (472, 48, 1440, im.height))
    im = im.crop((0, 0, im.width, min(im.height, cut)))
    # The empty foot of a short page says nothing.
    px = im.load(); bottom = im.height - 1
    while bottom > 120 and all(px[x, bottom] == px[2, bottom] for x in range(0, im.width, 9)): bottom -= 4
    im = im.crop((0, 0, im.width, min(im.height, bottom + 20)))
    im = im.resize((int(im.width * SCALE), int(im.height * SCALE)), Image.LANCZOS)
    at = 0
    while at < im.height:
        room = H - y - 22
        if room < min(260, im.height - at): push(); room = H - 22
        part = im.crop((0, at, im.width, min(im.height, at + room)))
        ImageDraw.Draw(col).text((4, y + 2), n + ('' if at == 0 else ' …'), fill='#ff0', font=font)
        col.paste(part, (0, y + 20)); y += part.height + 26; at += part.height
        if H - y < 200: push()
if y: push()
for i in range(0, len(columns), PER):
    sheet = Image.new('RGB', (PER * (COL + 8), H), '#333')
    for j, c in enumerate(columns[i:i + PER]): sheet.paste(c, (j * (COL + 8), 0))
    sheet.save(f'{out}{i // PER + 1:02d}.png')
print(len(columns), 'columns', (len(columns) + PER - 1) // PER, 'sheets')
