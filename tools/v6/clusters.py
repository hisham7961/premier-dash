#!/usr/bin/env python3
"""The fourteen clusters of tests of §28, sentence by sentence, with the tests that hold them.

    python3 tools/v6/clusters.py              write docs/v6/TEST_CLUSTERS.md
    python3 tools/v6/clusters.py --check [N…] what is wrong with these clusters, or with all that are there
    python3 tools/v6/clusters.py --asked N    the words of a cluster

`clusters/NN.json` holds one of them. `says` are the words of the specification as they stand there, and together
they are all of its words. A test is named by its file and its own name, and both have to be there. Whether it proves
the sentence is for whoever writes it down: they read it, and ran it.

    {"cluster": 4, "held": [
        {"says": "same event replay", "tests": {"backend/tests/Feature/Workforce/X/YTest.php": ["what_is_told_twice_is_done_once"]},
         "not_shown": "what these tests do not say, if anything"}]}
"""
import json
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent.parent
HELD = ROOT / 'tools/v6/clusters'
PAGE = ROOT / 'docs/v6/TEST_CLUSTERS.md'
# What may stand between two sentences without anybody holding it.
BETWEEN = re.compile(r'^(?:[\s,.;:()&]|\b(?:and|or|with|the|a|an|of|to|for|in|as|also|etc)\b)*$', re.I)


def asked():
    text = (ROOT / 'docs/specifications/MASTER_V6.md').read_text(encoding='utf-8')
    part = text[text.index('\n## 28. '):text.index('\n## 29. ')]
    return {int(n): (title.strip(), words.strip()) for n, title, words in re.findall(r'^(\d+)\. \*\*(.+?):\*\* (.+)$', part, re.M)}


def wrong_with(number, words, held):
    """Every fault of one cluster, in words."""
    covered = [False] * len(words)
    for one in held:
        at, says = -1, one.get('says', '')
        while says and (at := words.find(says, at + 1)) != -1:
            covered[at:at + len(says)] = [True] * len(says)
        if not says or says not in words:
            yield f'{number}: these are not its words: "{says[:90]}"'
        if not one.get('tests') and not one.get('not_shown'):
            yield f'{number}: nothing holds "{says[:90]}", and nobody says why'
        for name, titles in (one.get('tests') or {}).items():
            path = ROOT / name
            source = path.read_text(encoding='utf-8') if path.is_file() else None
            if source is None:
                yield f'{number}: no such file: {name}'
            for title in titles if source is not None else []:
                if not re.search(rf'function {re.escape(title)}\(' if name.endswith('.php') else re.escape(title), source):
                    yield f'{number}: {name} has no test "{title}"'
    for left in re.findall(r'\x00+', ''.join('\x00' if not c else ' ' for c in covered)):
        at = ''.join('\x00' if not c else ' ' for c in covered).index(left)
        if not BETWEEN.match(words[at:at + len(left)]):
            yield f'{number}: nobody answers for "{words[at:at + len(left)].strip()[:160]}"'
        covered[at:at + len(left)] = [True] * len(left)


def cell(text):
    return str(text or '').replace('|', '\\|').replace('\n', ' ').strip()


def page(clusters):
    lines = ['# The clusters of tests of V6', '',
             'Written by `python3 tools/v6/clusters.py` from `tools/v6/clusters/*.json`. Never edit it by hand.', '',
             'Paragraph 28 of `docs/specifications/MASTER_V6.md`, in its own words, with the tests that hold each part of it. A name leads to its file; where a test shows less than the words ask for, it stands beside it.', '']
    for number, (title, _) in asked().items():
        held = clusters.get(number)
        lines += [f'## {number}. {title}', '']
        if held is None:
            lines += ['Not written down yet.', '']
            continue
        files = sorted({name for one in held for name in one.get('tests') or {}})
        place = {name: n for n, name in enumerate(files, 1)}
        lines += ['| What is asked | Held by | What this does not show |', '|---|---|---|']
        for one in held:
            by = '<br>'.join(f'`{cell(title)}` ({place[name]})' for name, titles in (one.get('tests') or {}).items() for title in titles)
            lines.append(f"| {cell(one['says'])} | {by} | {cell(one.get('not_shown'))} |")
        lines += ['', *[f'{n}. `{name}`' for name, n in place.items()], '']
    PAGE.write_text('\n'.join(lines), encoding='utf-8')


def main():
    names = [int(a) for a in sys.argv[1:] if a.isdigit()]
    words = asked()
    if '--asked' in sys.argv:
        print('\n'.join(f'{n}. {words[n][0]}: {words[n][1]}' for n in names))
        return
    clusters = {}
    for file in sorted(HELD.glob('*.json')):
        one = json.loads(file.read_text(encoding='utf-8'))
        clusters[one['cluster']] = one['held']
    faults = [fault for n in (names or sorted(clusters)) for fault in (wrong_with(n, words[n][1], clusters[n]) if n in clusters else [f'{n}: not written down yet'])]
    print('\n'.join(faults) or f"{', '.join(map(str, names or sorted(clusters)))}: nothing wrong.")
    if faults:
        raise SystemExit(1)
    if '--check' not in sys.argv:
        page(clusters)


if __name__ == '__main__':
    main()
