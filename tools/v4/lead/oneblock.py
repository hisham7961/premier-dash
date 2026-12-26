#!/usr/bin/env python3
"""oneblock.py FILE… KEY : where two pieces wrote the same object (`enterprise: {`) beside each other in a list of words, make one of them, nested ones too."""
import pathlib, re, sys

*files, key = sys.argv[1:]


def blocks(lines, header):
    out, i = [], 0
    while i < len(lines):
        if lines[i] == header:
            n = len(header) - len(header.lstrip(' '))
            j = next(k for k in range(i + 1, len(lines)) if lines[k].startswith(' ' * n + '}'))
            out.append((i, j)); i = j
        i += 1
    return out


def merged(lines):
    """Inner lines in which no object stands twice."""
    i = 0
    while i < len(lines):
        if re.fullmatch(r' *[\w$\'"-]+: \{', lines[i]):
            n = len(lines[i]) - len(lines[i].lstrip(' '))
            j = next(k for k in range(i + 1, len(lines)) if lines[k].startswith(' ' * n + '}'))
            again = [k for k in range(j + 1, len(lines)) if lines[k] == lines[i]]
            if again:
                a = again[0]; b = next(k for k in range(a + 1, len(lines)) if lines[k].startswith(' ' * n + '}'))
                inner = lines[i + 1:j] + lines[a + 1:b]
                lines = lines[:i + 1] + inner + [lines[j]] + lines[j + 1:a] + lines[b + 1:]
                continue
            inner = merged(lines[i + 1:j])
            lines = lines[:i + 1] + inner + lines[j:]
            i += len(inner) + 2
            continue
        i += 1
    return lines


for name in files:
    p = pathlib.Path(name); lines = p.read_text(encoding='utf-8').split('\n'); done = 0
    for header in sorted({l for l in lines if re.fullmatch(rf' *{key}: \{{', l)}):
        while True:
            all_ = blocks(lines, header); n = len(header) - len(header.lstrip(' '))
            # Two of them are the same object only under the same parent: no line of a smaller depth between them.
            pair = next(((x, y) for x, y in zip(all_, all_[1:]) if all(len(l) - len(l.lstrip(' ')) >= n for l in lines[x[1]:y[0]] if l.strip())), None)
            if not pair: break
            (a, b), (c, d) = pair
            lines = lines[:a + 1] + merged(lines[a + 1:b] + lines[c + 1:d]) + lines[b:c] + lines[d + 1:]; done += 1
    p.write_text('\n'.join(lines), encoding='utf-8'); print(name, done, 'joined')
