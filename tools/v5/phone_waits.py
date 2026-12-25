#!/usr/bin/env python3
"""Writes the lists of pages that the server and the web have and the phone has not, one for each center made of
pieces: mobile/test/strategy_still_to_come.dart and mobile/test/workforce_still_to_come.dart. Run by the lead after
pages were joined. Once the phone has them all the lists are empty, and `--none` fails for as long as one is not."""
import pathlib
import re
import sys

here = pathlib.Path(__file__).resolve().parents[2]
CENTERS = {
    'strategy': 'the strategic center',
    'workforce': 'the workforce center',
}


def ids(path, pattern):
    return re.findall(pattern, (here / path).read_text())


def as_set(name, pages):
    inside = '\n' + ''.join(f"  '{page}',\n" for page in pages) if pages else ''
    return f'const {name} = <String>{{{inside}}};\n'


left = 0
for center, called in CENTERS.items():
    there = ids(f'backend/app/Domain/Navigation/Pages/{center.capitalize()}Pages.php', rf"new Page\('({center}(?:\.[\w.]+)?)'")
    phone = ids(f'mobile/lib/models/{center}_pages.dart', rf"'({center}(?:\.[\w.]+)?)':")
    waits = [page for page in there if page not in phone]
    ahead = [page for page in phone if page not in there]
    words = (
        f'/// Pages of {called} that the web has and this app has not yet. Written by `tools/v5/phone_waits.py`.\n'
        '/// None is left when the center is finished.\n'
        'library;\n\n' + as_set(f'{center}StillToCome', waits)
    )
    if center == 'workforce':
        words += (
            '\n/// Pages this app has and the table of the server names not yet, while the pieces of the center are joined one\n'
            '/// after another. Nobody can open one of them before it does. A page that has arrived there and still stands\n'
            '/// here fails `reader_pages_test.dart`.\n' + as_set(f'{center}AheadOfTheServer', ahead)
        )
    (here / f'mobile/test/{center}_still_to_come.dart').write_text(words)
    left += len(waits)
    print(f'{len(waits)} pages of {called} are not on the phone yet')

sys.exit(1 if left and '--none' in sys.argv else 0)
