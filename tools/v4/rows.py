#!/usr/bin/env python3
"""Print a section's requirements as they stand, so nobody has to page through the whole matrix.

    python3 tools/v4/rows.py 12 13              every row of owner sections 12 and 13
    python3 tools/v4/rows.py 12 --open          only the ones still planned or partial
    python3 tools/v4/rows.py 12 --brief         one line each: id, state, requirement
    python3 tools/v4/rows.py 12 --prohibitions  what the section forbids, and what blocks it
"""
import json
import pathlib
import sys

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
# The generator reads the extraction's path from the first argument, and ours is a section number.
ARGUMENTS, sys.argv = sys.argv[1:], sys.argv[:1]
import build_requirement_matrix as matrix  # noqa: E402


def main():
    flags = {a for a in ARGUMENTS if a.startswith('--')}
    wanted = [int(a) for a in ARGUMENTS if not a.startswith('--')]
    if not wanted:
        raise SystemExit(__doc__)

    extracts, verdicts = matrix.load()
    overlay = json.loads(matrix.OVERLAY.read_text(encoding='utf-8'))

    for section in wanted:
        extract = extracts[section]
        print(f"\n§{section} {extract.get('section_title_en') or ''}\n")
        if '--prohibitions' in flags:
            for line in extract.get('prohibitions') or []:
                print(f'  forbidden: {line}')
            for line in extract.get('external_blockers') or []:
                print(f'  external:  {line}')
            continue
        for cap in extract.get('capabilities') or []:
            row = overlay.get(cap['id']) or {}
            verdict = verdicts.get(cap['id']) or {}
            state = row.get('state') or verdict.get('corrected_state') or cap.get('state') or 'planned'
            if '--open' in flags and state not in ('planned', 'partial'):
                continue
            print(f"{cap['id']} [{state}] {cap.get('requirement') or ''}")
            if '--brief' in flags:
                continue
            for label, text in (('accept', cap.get('acceptance')), ('so far', row.get('evidence')),
                                ('remains', row.get('remaining')), ('notes', cap.get('notes'))):
                if str(text or '').strip():
                    print(f'    {label}: {str(text).strip()}')


if __name__ == '__main__':
    main()
