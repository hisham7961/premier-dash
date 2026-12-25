"""Makes the pictures of the furniture small: `pictures.mjs` calls it with the folder it took them into and the one they are kept in."""
import io
import sys
from pathlib import Path

from PIL import Image

LIMIT = 6000  # bytes, so that a catalogue of fifty weighs no more than one photograph


def small(picture):
    """As good as the limit allows: the colours give way first, then the edge, then the size."""
    for wide, edges in ((320, (90, 70)), (288, (90, 70)), (256, (90, 70, 40)), (224, (70, 40)), (208, (40, 25)), (192, (40, 25))):
        sized = picture if picture.width == wide else picture.resize((wide, wide * 3 // 4), Image.LANCZOS)
        for quality in (82, 74, 66, 58):
            for edge in edges:
                out = io.BytesIO()
                sized.save(out, 'WEBP', quality=quality, alpha_quality=edge, method=6)
                if out.tell() < LIMIT:
                    return out.getvalue(), wide, quality, edge
    raise SystemExit('a picture does not get small enough')


for path in sorted(Path(sys.argv[1]).glob('*.png')):
    data, *how = small(Image.open(path).convert('RGBA'))
    (Path(sys.argv[2]) / f'{path.stem}.webp').write_bytes(data)
    print(path.stem, len(data), *how)
