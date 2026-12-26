#!/usr/bin/env python3
"""phone_lists.py: the two files in which the phone names what every piece of the center brings, written out of the files that are there.

Every piece adds one line to each at the same place, so every joining would meet another piece there.
"""
import pathlib
import re

LIB = pathlib.Path(__file__).resolve().parents[3] / 'mobile/lib'
OURS = re.compile(r'^<<<<<<<[^\n]*\n(.*?)^=======\n.*?^>>>>>>>[^\n]*\n', re.S | re.M)


def in_order(names):
    """What stands under all the others first."""
    return sorted(names, key=lambda n: (['acts', 'base'].index(n) if n in ('acts', 'base') else 2, n))


def words():
    here = LIB / 'l10n/enterprise'
    maps = {}
    for f in here.glob('*.dart'):
        if f.name != 'words.dart' and (m := re.search(r'^const (?:Map<String, String> )?(\w+)En = ', f.read_text(encoding='utf-8'), re.M)):
            maps[f.stem] = m[1]
    order = in_order(maps)
    text = OURS.sub(r'\1', (here / 'words.dart').read_text(encoding='utf-8'))
    head = text[:text.index("import '")]
    body = ''.join(f"import '{n}.dart';\n" for n in order)
    for lang in ('En', 'Ar'):
        body += f'\nconst Map<String, String> enterprise{lang} = {{' + ', '.join(f'...{maps[n]}{lang}' for n in order) + '};\n'
    (here / 'words.dart').write_text(head + body, encoding='utf-8')


def pages():
    here = LIB / 'ui/screens/enterprise'
    lists = {}
    for f in (here / 'pages').glob('*.dart'):
        if m := re.search(r'^const (?:List<EnterpriseModule> )?(\w+Pages) = ', f.read_text(encoding='utf-8'), re.M):
            lists[f.stem] = m[1]
    order = in_order(lists)
    path = here / 'enterprise_modules.dart'
    text = OURS.sub(r'\1', path.read_text(encoding='utf-8'))
    text, n = re.subn(r"(?:^import 'pages/\w+\.dart';\n)+", ''.join(f"import 'pages/{p}.dart';\n" for p in order), text, count=1, flags=re.M)
    text, k = re.subn(r'^const _pages = <EnterpriseModule>\[.*?\];', 'const _pages = <EnterpriseModule>[' + ', '.join(f'...{lists[p]}' for p in order) + '];', text, count=1, flags=re.S | re.M)
    assert (n, k) == (1, 1), (n, k)
    path.write_text(text, encoding='utf-8')


words()
pages()
