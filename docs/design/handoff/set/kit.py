#!/usr/bin/env python3
"""kit.py [CENTRE] [NAME…] — the parts a screen of the app is built of, so that nobody has to read their sources first. Run in the root of a tree.
   kit.py                     the kit (`mobile/lib/ui/kit`): each part with the first line of what is said of it and how it is made
   kit.py - Gripping Tile     only the parts called so, with all that is said of them
   kit.py legal               the frame of the centres and what the screens of one share (`screens/center`, `screens/legal` without its screens): names, file by file
   kit.py legal LegalPage     how these are made, with all that is said of them"""
import glob, os, re, signal, sys
signal.signal(signal.SIGPIPE, signal.SIG_DFL)
args = sys.argv[1:]; where = args[0] if args and args[0] != '-' else None; names = set(args[1:])
ui = 'mobile/lib/ui/'
files = sorted(glob.glob(ui + 'kit/**/*.dart', recursive=True)) if not where else \
    sorted(glob.glob(ui + 'screens/center/*.dart')) + sorted(f for f in glob.glob(f'{ui}screens/{where}/**/*.dart', recursive=True) if not re.search(r'_screens?\.dart$', f))
OWN = re.compile(r'^(?:abstract |final |sealed |base )*(class|enum|mixin|extension|typedef) ([A-Z]\w*)')
CALL = re.compile(r'^(?:[A-Z][\w<>?, ]*|void|bool|String|double|int) ([a-z]\w*)(?:<[^>]*>)?\(')
SKIP = re.compile(r'\b(super\.key|Key\? key|this\.key)\b,?\s*')
def made(lines, at):
    """What stands from here to the bracket that closes it, in one line."""
    out, open_ = [], 0
    for line in lines[at:at + 60]:
        line = re.sub(r'//.*$', '', line).strip(); out.append(line); open_ += line.count('(') - line.count(')')
        if open_ <= 0 and '(' in ''.join(out): break
    said = SKIP.sub('', ' '.join(out))
    depth = 0
    for i, c in enumerate(said):
        depth += c == '('; depth -= c == ')'
        if c == ')' and depth == 0: said = said[:i + 1]; break
    return re.sub(r'\s+', ' ', said).replace('( ', '(').replace(', }', '}').replace('{ ', '{')
def said_of(lines, at):
    """The words over it."""
    out = []
    i = at - 1
    while i >= 0 and (lines[i].startswith('///') or lines[i].startswith('@')):
        if lines[i].startswith('///'): out.insert(0, lines[i][3:].strip())
        i -= 1
    return ' '.join(w for w in out if w)
for f in files:
    lines = open(f, encoding='utf8').read().split('\n'); told = []; short = f[len(ui):].removeprefix('screens/')
    for at, line in enumerate(lines):
        own = OWN.match(line); call = CALL.match(line)
        name = own.group(2) if own else call.group(1) if call else None
        if not name or name.startswith('_') or (names and name not in names): continue
        if own and own.group(1) == 'class' and re.search(r'extends (State|StatefulElement|CustomPainter|CustomClipper|RenderBox)\b', line): continue
        if where and not names: told.append(name); continue
        words = said_of(lines, at); first = words if names else re.split(r'(?<=[.;]) ', words)[0][:150]
        ways = []
        if own and own.group(1) in ('class',):
            for j in range(at + 1, len(lines)):
                if lines[j].startswith('}'): break
                if re.match(r'^  (?:const |factory )*' + name + r'(?:\.\w+)?\(', lines[j]) and '._' not in lines[j]: ways.append(made(lines, j).replace('const ', '').replace('required ', '*').replace('this.', ''))
        elif call: ways.append(made(lines, at).replace('required ', '*'))
        elif own.group(1) == 'enum': ways.append(re.sub(r'\s+', ' ', ' '.join(re.sub(r'//.*$', '', l) for l in lines[at:at + 14])).split('{')[1].split('}')[0].split(';')[0].strip() if '{' in line else '')
        told.append(f"{name}  {first}" + ''.join(f"\n    {w[:420 if not names else 2000]}" for w in ways if w))
    if told: print(short + ': ' + ', '.join(told) if where and not names else '## ' + short + '\n' + '\n'.join(told))
