#!/usr/bin/env python3
"""
What the release before gave somebody, and this one does not.

    python3 tools/release/compare.py BEFORE.json NOW.json [--values]
    python3 tools/release/compare.py BEFORE.json NOW.json --exact [REASONS.json …]

Both files are written by `ask.php`, over one installation: by the release before, and by this one after
it was brought here. Five things are named, each with whom it was seen by:

    shut       an address that answered a reader, and refuses them or breaks now
    refused    an address that turned them away before as well, and says something else now
    missing    a field that was in an answer, and is in none now
    withheld   a field that said something, and says nothing now, or a figure that is less sure
    english    a refusal that was said in Arabic, and is said in English now

What was changed on purpose stands in `on_purpose.json`, by its address, with the reason. It is printed at
the end, and this ends with 1 only where something else is shut, missing, withheld or said in the wrong
language.

`--values` adds what the owner was told and is told otherwise now. Some of that is right: a time, a
figure that was wrong before. It is for a person to read, and changes nothing about how this ends.

`--exact` is for what `ask.php --as=…` wrote down: each answer whole, held against the other word by word.
What came besides under a name of its own is no difference, and is counted. Everything else is named, but for what
stands in a REASONS.json, written as `on_purpose.json` is, and ends this with 1. Beside the workforce center those are
`workforce_off.json`, for the release before against this one with the center off, and `workforce_on.json` besides,
for the center off against its offices at work.

A reader who holds only what an address asked for is written `only …`; `ask.php` says who the others are.
"""
import json
import os
import re
import sys
from fnmatch import fnmatchcase

#: From the surest to the least: a figure that moves down this list is withheld from somebody.
SURE = ['ok', 'range', 'estimated', 'unavailable']


def of_whom(readers, everybody):
    """The readers in few words: everybody it was asked for, or their names."""
    if len(readers) == len(everybody):
        return 'everybody who asked'
    return ', '.join(sorted(readers))


def sentence(answer):
    """What a refusal said, or what broke."""
    said = answer.get('said')
    return said.get('message') if isinstance(said, dict) else said


def in_arabic(answer):
    return re.search(r'[\u0600-\u06ff]', sentence(answer) or '') is not None


def less(before, now):
    """Whether a field says less than it did. What was a list or a record is the same where it is one."""
    had, has = set(before.split(', ')), set(now.split(', '))
    if had == has:
        return False
    if had & set(SURE):
        worst = lambda said: max((SURE.index(word) for word in said if word in SURE), default=-1)
        return worst(has) > worst(had)
    return bool(had - {'nothing', 'empty'}) and not has - {'nothing', 'empty'}


def why(address, what, on_purpose):
    """Why this is different, where that was decided: `*` in an address stands for the rest of it."""
    return next((reason for of, changes in on_purpose.items() if fnmatchcase(address, of.replace('[', '[[]'))
                 for begins, reason in changes.items() if what.startswith(begins)), None)


def apart(was, has, at=''):
    """Where two answers say something else, by the way that leads there: gone, more, or other words."""
    if isinstance(was, dict) and isinstance(has, dict):
        for key in was:
            way = f'{at}.{key}'.lstrip('.')
            yield from apart(was[key], has[key], way) if key in has else [(way, 'gone', was[key], None)]
        yield from ((f'{at}.{key}'.lstrip('.'), 'more', None, has[key]) for key in has if key not in was)
    elif isinstance(was, list) and isinstance(has, list):
        if len(was) != len(has):
            yield at, 'lines', len(was), len(has)
        for one, other in zip(was, has):
            yield from apart(one, other, at + '[]')
    elif was != has:
        yield at, 'said', was, has


def exact(before, now, reasons):
    """Whether every answer is word by word what it was."""
    found, more, asked, alike = {}, {}, 0, 0
    for address, readers in before.items():
        for reader, had in readers.items():
            has = now.get(address, {}).get(reader, {'status': 'not asked', 'body': None})
            asked += 1
            all_of_it = list(apart({'status': had['status'], 'body': had['body']}, {'status': has['status'], 'body': has['body']}))
            others = [one for one in all_of_it if one[1] != 'more']
            alike += not others
            for way, _, _, _ in (one for one in all_of_it if one[1] == 'more'):
                more.setdefault((address, way), set()).add(reader)
            for way, kind, said, says in others:
                found.setdefault((address, way, kind), (said, says, set()))[2].add(reader)
    left = {one: seen for one, seen in found.items() if not why(one[0], one[1], reasons)}
    answered = sum(had['status'] == 200 for readers in before.values() for had in readers.values())
    print(f'{asked} answers of {len(before)} addresses, {answered} of them with something in it; {alike} are the same word by word')
    for (address, way, kind), (said, says, readers) in left.items():
        print(f'  {address}  {way} {kind}: {json.dumps(said, ensure_ascii=False)[:110]} is now {json.dumps(says, ensure_ascii=False)[:110]}  [{of_whom(readers, before[address])}]')
    print(f'\ncame besides, under a name of its own: {len(more)}')
    print('\n'.join(f'  {address}  {way}' for address, way in more))
    meant = {one: why(one[0], one[1], reasons) for one in found if one not in left}
    print(f'\nwith a reason: {len(meant)}')
    print('\n'.join(f'  {address}  {way}\n      {reason}' for (address, way, _), reason in meant.items()))
    return 1 if left else 0


def main():
    if '--exact' in sys.argv:
        named = sys.argv[sys.argv.index('--exact') + 1:]
        meant = {}
        for path in named:
            for address, ways in json.load(open(path)).items():
                meant.setdefault(address, {}).update(ways)
        return exact(*(json.load(open(path)) for path in sys.argv[1:3]), meant)
    before, now = (json.load(open(path)) for path in sys.argv[1:3])
    on_purpose = json.load(open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'on_purpose.json')))
    shut, refused, missing, withheld, english, values = {}, {}, {}, {}, {}, []

    for address, was in before.items():
        stands = now.get(address, {'gone': True})
        if was.get('gone'):
            continue
        if stands.get('gone'):
            shut[address, 'it is not there any more'] = set(was)
            continue
        for reader, had in was.items():
            has = stands.get(reader, {'status': 'not asked'})
            if in_arabic(had) and has.get('said') and not in_arabic(has):
                english.setdefault((address, sentence(has)), set()).add(reader)
            if had['status'] != has['status']:
                line = f"{had['status']} is now {has['status']}: {sentence(has) or has.get('error') or ''}"
                (shut if had['status'] < 400 else refused).setdefault((address, line), set()).add(reader)
                continue
            for way, kinds in had.get('fields', {}).items():
                at = has.get('fields', {}).get(way)
                # One line names a whole branch: what hangs below a field that is gone is gone with it.
                above = way.rsplit('.', 1)[0] if '.' in way else None
                if at is None:
                    if above is None or above in has['fields'] and has['fields'][above] not in ('nothing', 'empty'):
                        missing.setdefault((address, way), set()).add(reader)
                elif less(kinds, at):
                    withheld.setdefault((address, f'{way}: {kinds} is now {at}'), set()).add(reader)
        if '--values' in sys.argv:
            told, tells = (one.get('the owner', {}).get('values', {}) for one in (was, stands))
            values += [f'{address}  {way}: {json.dumps(told[way], ensure_ascii=False)} is now {json.dumps(tells[way], ensure_ascii=False)}'
                       for way in told if way in tells and told[way] != tells[way] and not re.search(r'(_at|generated|synced|age|seconds|url)$', way)]

    meant, lost = [], 0

    for name, found in (('shut', shut), ('refused', refused), ('missing', missing), ('withheld', withheld), ('english', english)):
        reasons = {one: why(*one, on_purpose) for one in found}
        meant += [f'{address}  {name}: {what}\n      {reason}' for (address, what), reason in reasons.items() if reason]
        left = {one: readers for one, readers in found.items() if not reasons[one]}
        lost += len(left) if name != 'refused' else 0
        print(f'\n{name}: {len(left)}')
        for (address, what), readers in left.items():
            print(f'  {address}  {what}  [{of_whom(readers, before[address])}]')

    if '--values' in sys.argv:
        print(f'\nsaid otherwise: {len(values)}')
        print('\n'.join('  ' + line for line in values))

    print(f'\non purpose: {len(meant)}')
    print('\n'.join('  ' + line for line in meant))

    return 1 if lost else 0


if __name__ == '__main__':
    sys.exit(main())
