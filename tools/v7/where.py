#!/usr/bin/env python3
"""Where everything of V7 stands: docs/v7/WHERE_IT_STANDS.md, written out of the code and not by hand.

    python3 tools/v7/where.py            write it
    python3 tools/v7/where.py --check    fail when it is behind
"""
import json
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent.parent
PAGE = ROOT / 'docs/v7/WHERE_IT_STANDS.md'
B = ROOT / 'backend'


def first_line(path):
    return path.read_text().split('\n', 1)[0].lstrip('# ').strip()


def tables():
    rows = []
    for one in sorted((B / 'database/migrations').glob('2027_08*.php')):
        text = one.read_text()
        made = re.findall(r"Schema::create\('([a-z_0-9]+)'", text) + re.findall(r'(?i)create table (?:if not exists )?([a-z_0-9]+)', text)
        touched = [t for t in dict.fromkeys(re.findall(r"Schema::table\('([a-z_0-9]+)'", text) + re.findall(r'(?i)alter table ([a-z_0-9]+)', text)) if t not in made]
        day, what = one.stem[:10].replace('_', '-'), one.stem[18:].replace('_', ' ')
        rows.append(f"| {day} | {what} | {', '.join(f'`{t}`' for t in dict.fromkeys(made)) or 'none'} | {', '.join(f'`{t}`' for t in touched) or 'none'} |")
    return rows


def addresses():
    api = json.loads((ROOT / 'docs/openapi.json').read_text())
    ways, groups = 0, {}
    for path, methods in api['paths'].items():
        if '/enterprise' not in path:
            continue
        part = path.split('/enterprise', 1)[1].strip('/').split('/')
        if part[0] == 'companies' or part[0].startswith('{'):
            part = [p for p in part if not p.startswith('{') and p != 'companies'] or ['']
        verbs = [m.upper() for m in methods if m in ('get', 'post', 'put', 'patch', 'delete')]
        ways += len(verbs)
        g = groups.setdefault(part[0] or '/', {'GET': 0, 'other': 0})
        for v in verbs:
            g['GET' if v == 'GET' else 'other'] += 1
    return ways, [f"| {name} | {g['GET']} | {g['other']} |" for name, g in sorted(groups.items())]


def views():
    ask = 'foreach (app(App\\Domain\\Enterprise\\Views\\Views::class)->all() as $one) { $d = $one->definition(); echo $d->area, " ", $d->key, "\n"; }'
    told = subprocess.run(['php', 'artisan', 'tinker', '--execute', ask], cwd=B, capture_output=True, text=True, check=True).stdout
    found = {}
    for area, key in re.findall(r'^([a-z]+) ([a-z_.0-9]+)$', told, re.M):
        found.setdefault(area, []).append(key)
    return [f"| {area} | {len(keys)} | {', '.join(sorted(keys))} |" for area, keys in found.items()]


def pages():
    rows = []
    for one in sorted((B / 'resources/js/lib/enterprise/pages').glob('*.js')):
        for to, vue in re.findall(r"to: '([^']+)'.*?import\('(?:\.\./)+pages/([^']+)'\)", one.read_text()):
            rows.append((to, vue, one.stem))
    return [f'| {to.replace("|", chr(92) + "|")} | {vue} | {piece} |' for to, vue, piece in sorted(set(rows))]


def folders():
    rows = []
    for module in ('Connect', 'Fabric', 'Enterprise'):
        for one in sorted(p for p in (B / 'app/Domain' / module).iterdir() if p.is_dir()):
            rows.append(f"| {module} | {one.name} | {sum(1 for _ in one.rglob('*.php'))} |")
    return rows


def page():
    ways, of = addresses()
    docs = [f"- [{first_line(p)}](data/{p.name})" for p in sorted((ROOT / 'docs/v7/data').glob('*.md'))]
    return '\n'.join([
        '# Where everything of V7 stands', '',
        'Written by `python3 tools/v7/where.py` out of the code. How the parts belong together and why stands in [the architecture](ARCHITECTURE_AND_REUSE.md).', '',
        '## The way of a fact', '',
        '1. A source answers a question its manifest names (`Connect`), or somebody brings in its file. Nothing else leaves the platform.',
        '2. `Fabric\\Intake\\Intake` takes the page in whole or not at all: every state once, with who said it, when, and under which mapping.',
        '3. What is one thing is linked, what follows from what is tied, who is believed is asked, and what happened is told once (`Fabric`).',
        '4. `Intelligence` counts figures of the facts and of the books, with how sure each is. The older figures read nothing new.',
        '5. `Enterprise` makes views, cases, findings, plans and scenarios of them, for the reader who asks and the companies they hold.',
        '6. Guardians and employees read the same views, propose, and wait for a person. What came of a decision is written beside it.', '',
        '## Folders of `app/Domain`', '', '| Module | Folder | Files |', '|---|---|---|', *folders(), '',
        '## Tables, by migration', '', 'Each belongs to one legal entity unless the page about it says why not.', '', '| Day | What | New | Changed |', '|---|---|---|---|', *tables(), '',
        '## Addresses', '', f'{ways} ways in under `/api/v1/enterprise`, each with its permission in `docs/openapi.json`. By the first word after the company:', '', '| Word | Reading | Changing something here |', '|---|---|---|', *of, '',
        '## Views the server tells and both clients draw', '', '| Area | Views | Which |', '|---|---|---|', *views(), '',
        '## Pages of their own on the web', '', 'The phone has the same under `mobile/lib/ui/screens/enterprise`; `docs/v7/data/phone.md` says what is another there.', '', '| Address | Page | Piece |', '|---|---|---|', *pages(), '',
        '## What is described where', '', *docs, '',
    ])


if __name__ == '__main__':
    text = page()
    if '--check' in sys.argv:
        sys.exit(0 if PAGE.exists() and PAGE.read_text() == text else 'docs/v7/WHERE_IT_STANDS.md is behind. Run: python3 tools/v7/where.py')
    PAGE.write_text(text)
    print(len(text.split('\n')), 'lines')
