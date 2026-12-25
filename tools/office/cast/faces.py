"""
Last step: the portraits of `faces.mjs` as `backend/resources/office/faces/<key>.webp`, 320 square, at most 25 KB each.

    CAST_WORK=/somewhere/outside/the/repository  python faces.py
"""
import glob
import os

from PIL import Image

OUT = os.path.join(os.path.dirname(__file__), '../../../backend/resources/office/faces')
os.makedirs(OUT, exist_ok=True)
for path in sorted(glob.glob(f"{os.environ['CAST_WORK']}/faces/*.png")):
    to = f'{OUT}/{os.path.basename(path)[:-4]}.webp'
    for quality in (90, 84, 78, 70):
        Image.open(path).convert('RGB').resize((320, 320), Image.LANCZOS).save(to, quality=quality, method=6)
        if os.path.getsize(to) <= 25 * 1024:
            break
    print(os.path.basename(to), os.path.getsize(to), quality)
