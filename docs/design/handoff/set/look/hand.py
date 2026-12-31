#!/usr/bin/env python3
"""hand.py OUT COLS WIDTH FILES… : the first window (390 x 844) of pictures taken in a hand, beside each other"""
import sys
from PIL import Image, ImageDraw
out, cols, wide = sys.argv[1], int(sys.argv[2]), int(sys.argv[3]); files = sys.argv[4:]
tall = round(wide * 844 / 390); rows = -(-len(files) // cols)
sheet = Image.new('RGB', (cols * (wide + 8), rows * (tall + 22)), '#606060'); draw = ImageDraw.Draw(sheet)
for n, f in enumerate(files):
    try: i = Image.open(f).convert('RGB')
    except Exception: continue
    s = i.width / 390; i = i.crop((0, 0, i.width, min(i.height, round(844 * s)))).resize((wide, round(min(i.height / s, 844) * wide / 390)))
    x, y = (n % cols) * (wide + 8), (n // cols) * (tall + 22); sheet.paste(i, (x, y + 16)); draw.text((x + 2, y + 2), f.split('/')[-1].split('.')[0][-38:], fill='white')
sheet.save(out, quality=80)
