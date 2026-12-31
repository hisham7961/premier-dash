#!/usr/bin/env python3
# checks.py [BEFORE] [AFTER] > FILE    what every test that stood in BEFORE checks otherwise in AFTER, for whoever reads that nothing was weakened (run anywhere in the repository).
#    One block a test: its file and name, `-` the lines with a check that are not in the file any more nor in any other test, `+` those that are new in the same test,
#    and how many checks it had and has. A test that is called otherwise now is found through tools/release/tests_renamed.json or by what it holds.
import subprocess, re, sys, collections, json, difflib
A = sys.argv[1] if len(sys.argv) > 1 else '96e71f59f'; B = sys.argv[2] if len(sys.argv) > 2 else 'HEAD'
def git(*a): return subprocess.run(['git', *a], capture_output=True, text=True).stdout
def files(rev): return [f for f in git('ls-tree', '-r', '--name-only', rev, '--full-tree').splitlines() if re.search(r'(\.test\.mjs|_test\.dart|Test\.php)$', f)]
IS = re.compile(r'\bassert[.(A-Za-z]|\bexpect\(|\bexpectLater\(|->assert[A-Z]|self::assert')
norm = lambda l: re.sub(r'\s+', ' ', l.strip()).rstrip(',;')
HEAD = re.compile(r"^\s*(?:test|testWidgets|it)\(\s*(['\"`])(.*?)(?<!\\)\1|^\s*public function (test\w*|\w+)\(|^\s*(?:for|describe)\b.*?\btest\((`.*?`)")
def tests(text):
    out, name = collections.OrderedDict(), '(before the first test)'
    lines = text.splitlines()
    for i, l in enumerate(lines):
        m = HEAD.match(l) or (re.match(r'^\s*(?:test|testWidgets)\(\s*$', l) and i + 1 < len(lines) and re.match(r"^\s*(['\"`])(.*?)(?<!\\)\1", lines[i + 1]))
        if m: name = next((g for g in m.groups() if g and g not in '\'"`'), '?')
        if IS.search(l): out.setdefault(name, []).append(norm(l))
        else: out.setdefault(name, [])
    return out
root = git('rev-parse', '--show-toplevel').strip()
fa, fb = files(A), files(B); changed = set(git('diff', '--name-only', A, B).splitlines())
text = {f: git('show', f'{B}:{f}') for f in fb if f in changed or f not in fa}
everywhere = collections.Counter(norm(l) for t in text.values() for l in t.splitlines() if IS.search(l))
n = blocks = 0
for f in sorted(x for x in fa if x in changed):
    a, b = tests(git('show', f'{A}:{f}')), tests(text.get(f, ''))
    held = {l for ls in b.values() for l in ls}
    for name, ls in a.items():
        gone = [l for l in ls if l not in held and everywhere[l] == 0]
        if not gone: continue
        now, at = b.get(name), name
        if now is None:
            close = max(b.items(), key=lambda x: difflib.SequenceMatcher(None, ' '.join(ls)[:3000], ' '.join(x[1])[:3000]).ratio(), default=(None, []))
            at, now = close
        fresh = [l for l in now if l not in set(ls)]
        blocks += 1; n += len(gone)
        print(f'\n## {f}\n{name}' + ('' if at == name else f'\n   now: {at}') + f'\n   checks {len(ls)} -> {len(now)}')
        for l in gone: print(f'- {l[:400]}')
        for l in fresh: print(f'+ {l[:400]}')
print(f'\n{n} lines in {blocks} tests of {len(changed & set(fa))} files that changed')
