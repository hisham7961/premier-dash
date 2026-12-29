# sheet.py OUT.jpg PICTURE… [H=1200] : several pictures on one, to be looked at with one glance: wide ones two in a row, narrow ones four.
# Its text is half its size: it shows the layout, the rhythm and the colours. Open the one picture whose words you want to read.
import os, sys
from PIL import Image, ImageDraw
out, *files = [a for a in sys.argv[1:] if not a.startswith('H=')]
H = int(next((a[2:] for a in sys.argv[1:] if a.startswith('H=')), '1200')); W, GAP = 1560, 12
rows, now, room = [], [], 0
def close():
    global now, room
    if now: rows.append(now)
    now, room = [], 0
for f in files:
    im = Image.open(f).convert('RGB'); ratio = im.width / max(1, min(im.height, im.width * 6))
    name = os.path.basename(f).rsplit('.', 1)[0]
    logical = int(next((p for p in reversed(name.replace('.', '-').split('-')) if p.isdigit() and 300 <= int(p) <= 2000), im.width))
    share = 4 if logical < 600 else 2 if logical >= 1000 else 3
    w = (W - GAP * (share - 1)) // share
    if room + 1 / share > 1.001 or (now and now[0][2] != share): close()
    im = im.resize((w, max(1, round(im.height * w / im.width))), Image.LANCZOS); im = im.crop((0, 0, w, min(im.height, H)))
    now.append((im, name, share)); room += 1 / share
close()
tall = sum(max(i.height for i, *_ in r) + 20 for r in rows)
sheet = Image.new('RGB', (W, tall), (96, 96, 96)); d = ImageDraw.Draw(sheet); y = 0
for r in rows:
    x = 0
    for im, name, _ in r:
        d.text((x + 4, y + 4), name.encode('ascii', 'ignore').decode()[-70:], fill=(255, 255, 255)); sheet.paste(im, (x, y + 18)); x += im.width + GAP
    y += max(i.height for i, *_ in r) + 20
os.makedirs(os.path.dirname(os.path.abspath(out)), exist_ok=True); sheet.save(out, quality=84); print(out, f'{sheet.width}x{sheet.height}')
