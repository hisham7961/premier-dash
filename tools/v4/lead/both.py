#!/usr/bin/env python3
"""both.py FILE… : settles the conflicts of a list by keeping both sides, ours first.

A class that both sides name (`use …;`) or a line of a list (`'key' => …,`) that stands on both sides is kept once.
Where ours is left open because the closing line behind the conflict was shared, that line is put between the two."""
import re, sys

LIST = re.compile(r"\s*(use [A-Z].*;|'[^']+' => .*,|- .*|\| .*)$")
CLOSING = re.compile(r"^\s*[}\])]+[,;]?$")


def open_ones(lines):
    n = 0
    for x in lines:
        x = re.sub(r"'(?:\\.|[^'\\])*'|\"(?:\\.|[^\"\\])*\"|`(?:\\.|[^`\\])*`|//.*$", "", x)
        n += sum(x.count(c) for c in "{[(") - sum(x.count(c) for c in "}])")
    return n


for p in sys.argv[1:]:
    lines = open(p, encoding="utf-8").read().split("\n")
    out, i, n = [], 0, 0
    while i < len(lines):
        if not lines[i].startswith("<<<<<<< "):
            out.append(lines[i]); i += 1; continue
        n += 1; ours, theirs = [], []; i += 1
        while not lines[i].startswith(("=======", "||||||| ")): ours.append(lines[i]); i += 1
        while not lines[i].startswith("======="): i += 1
        i += 1
        while not lines[i].startswith(">>>>>>> "): theirs.append(lines[i]); i += 1
        i += 1
        have = {x for x in ours if LIST.match(x)}
        between = []
        for k in range(max(0, open_ones(ours))):
            if i + k < len(lines) and CLOSING.match(lines[i + k]): between.append(lines[i + k])
        out += ours + between + [x for x in theirs if x not in have]
    open(p, "w", encoding="utf-8").write("\n".join(out))
    print(p.split("/")[-1], n)
