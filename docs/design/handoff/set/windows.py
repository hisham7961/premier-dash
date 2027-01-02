"""windows.py OUT COLS WIDTH PICTURE…   the first window (1440 by 900) of many pictures on one sheet, each with its name"""
import sys
from PIL import Image, ImageDraw
out, cols, width, *files = sys.argv[1:]
cols, width = int(cols), int(width); high = round(width * 900 / 1440)
rows = -(-len(files) // cols)
sheet = Image.new('RGB', (cols * (width + 8) + 8, rows * (high + 26) + 8), (120, 120, 120)); draw = ImageDraw.Draw(sheet)
for i, name in enumerate(files):
    x, y = 8 + (i % cols) * (width + 8), 8 + (i // cols) * (high + 26)
    draw.text((x + 4, y + 2), '/'.join(name.split('/')[-2:]), fill=(255, 255, 255))
    try: sheet.paste(Image.open(name).convert('RGB').resize((width, high), Image.LANCZOS), (x, y + 18))
    except Exception as e: draw.text((x + 4, y + 40), str(e)[:60], fill=(255, 0, 0))
sheet.save(out, quality=82); print(sheet.size)
