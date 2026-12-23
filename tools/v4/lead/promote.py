#!/usr/bin/env python3
"""Mark what the full round has shown.

    python3 tools/v4/lead/promote.py --day 2026-12-24 --sha 1a2b3c4d --logs DIR [--write]

A row is `implemented` while its tests are written and nobody has run them all over one tree. This reads the
logs of the round over that tree and marks a row `tested` once every test it names has run and passed there.
Without --write it only says what it would do.

What it asks of the logs, one file for each part of the round:
  * every part of the server suite ends with OK, and none of its skipped tests is named by the row;
  * a test of the web or of the phone stands among those the log says passed.
What it changes in a row besides its state: the sentences that say its tests have not been run go, and one that
says where they passed comes in. A sentence it does not know and that speaks of a run is listed, for a person.
"""
import argparse
import glob
import json
import os
import re
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.normpath(os.path.join(HERE, '..', '..', '..'))
ROWS = os.path.join(ROOT, 'tools', 'v4', 'delivered.json')

# Written while the suites waited for the end of the work. Each says only that, so it goes once they have run.
WAITED = [
    'Its tests are written and have not been run.',
    'Its tests are written and have not been run, and the pages have not been looked at.',
    'Its tests are written and not run, and nobody has seen the pages of it.',
    'Its tests wait for the round over the last tree.',
    'Its tests wait for the full run at the end of V4.',
    'Its new tests are written and have not been run.',
    'The new tests are written and have not been run.',
    'The new tests are written and have not run.',
    'The tests are written and have not run.',
    'The tests have not been run.',
    'The tests named here that came with this have not been run.',
    'The phone page that shows it is built and has not been run: its tests are left for the full run.',
    'The architecture tests named here that only read files were each run by themselves on the joined tree and passed; the guarantee of the transport is in the full run.',
    'This was tried over filled data by hand, and its test is written and not run.',
]
ALONE = 'The architecture tests named here that only read files were each run by themselves on the joined tree and passed; '
# The same said in the words of one row. What stands on the right is what is left of it.
IN_ONE_ROW = {
    ('R1.7', 'evidence'): [(' The test about the offer of a draft has not been run.', '')],
    ('R2.4', 'remaining'): [(ALONE + 'the comparison of the tables needs a database: test written, not run.', '')],
    ('R2.9', 'remaining'): [(ALONE + 'the tests of the register, of the tools and of what may leave are in the full run.', '')],
    ('R2.10', 'remaining'): [(ALONE + 'the tests of custody and of the download are in the full run.', '')],
    ('R2.12', 'remaining'): [(ALONE + 'that no superseded class is left needs a database and is in the full run, as are the suites of the services that were extended.', '')],
    ('R2.19', 'remaining'): [('The run of its test in the round over the last tree.', '')],
    ('R3.1', 'evidence'): [('Tried by hand on the server; the tests about contracts and drafts have not been run.', 'Tried by hand on the server as well.')],
    ('R3.9', 'evidence'): [(' The two tests about contracts have not been run.', '')],
    ('R6.5', 'evidence'): [(' The tests of this row were not run after that was added.', '')],
    ('R6.23', 'evidence'): [(' The tests named here have not been run.', '')],
    ('R7.2', 'evidence'): [(' Its test is written and has not run.', '')],
    ('R7.12', 'evidence'): [(' The new test is written and has not run.', '')],
    ('R9.27', 'evidence'): [(" The tests are written and have not run, and the phone's pages have been analysed and never drawn.", '')],
    ('R10.33', 'remaining'): [('The round over the last tree.', '')],
    ('R11.19', 'remaining'): [('The tests have not been run, and no real Odoo has been asked for its attachments.', 'No real Odoo has been asked for its attachments.')],
    ('R13.31', 'evidence'): [("; the taxonomy's half and the three tests have not been run.", ".")],
    ('R19.13', 'evidence'): [('; the test of that, a_company_to_be_opened_later_is_compared_by_the_rules_of_that_day, is written and has not been run.', '.')],
    ('R19.16', 'evidence'): [(' The first two tests named are written and have not been run.', '')],
    ('R19.17', 'evidence'): [(' The first three tests named are written and have not been run.', '')],
    ('R21.5', 'evidence'): [('The tests named are written and have not been run; the act was looked at', 'The act was looked at')],
    ('R22.22', 'evidence'): [("its web pages driven over the server's own code; its tests have not been run.", "its web pages driven over the server's own code.")],
    ('R31.3', 'remaining'): [(ALONE + 'the guarantee of the provider is in the full run.', '')],
    ('R31.6', 'remaining'): [('The two that need a database are written, not run; the one that reads the code was run by itself and passed. ', '')],
    ('R31.7', 'remaining'): [(ALONE + 'the comparison of the tables is written, not run.', '')],
    ('R31.9', 'remaining'): [(ALONE + 'the others are in the full run. ', '')],
    ('R31.21', 'remaining'): [(ALONE + 'the tests of the upload are in the full run.', '')],
    ('R31.22', 'remaining'): [(ALONE + 'the tests of the register and of what may leave are in the full run.', '')],
    ('R33.20', 'remaining'): [('These tests were written by others and were not run again here.', '')],
    ('R33.30', 'remaining'): [(' The tests named hold what was made faster on the way and have not been run.', ' The tests named hold what was made faster on the way.')],
    ('R34.14', 'remaining'): [(' The tests named have not been run.', '')],
    ('R35.8', 'evidence'): [(' Written and not run.', '')],
}
# Words of a sentence that may be about a run. Whatever still has them is read by a person.
SPEAKS_OF_A_RUN = re.compile(r'\b(not (?:been )?run\b|have not run|has not run|not yet run|full run|full round|the round\b|wait(?:s|ing)? for (?:the|a) (?:full|last|run))', re.I)
STAMP = re.compile(r'^\d{4}-\d\d-\d\dT[\d:.]+Z ')
COLOUR = re.compile(r'\x1b\[[\d;]*m')


def lines_of(path):
    with open(path, encoding='utf-8', errors='replace') as log:
        return [COLOUR.sub('', STAMP.sub('', line.rstrip('\n').lstrip('\ufeff'))) for line in log]


def read(folder):
    """What the logs say: the server's parts, whatever did not pass or was skipped, and the names the clients printed."""
    parts, bad, skipped, named = [], set(), set(), set()

    for path in sorted(glob.glob(os.path.join(folder, '*.log'))):
        lines, listing = lines_of(path), None

        for line in lines:
            if re.match(r'^OK \(\d+ tests?|^OK, but |^(FAILURES|ERRORS|WARNINGS)!', line):
                parts.append((os.path.basename(path), line))
            elif parts and parts[-1][0] == os.path.basename(path) and re.match(r'^Tests: \d+, Assertions', line):
                parts[-1] = (parts[-1][0], f'{parts[-1][1]} {line}')
            if (heading := re.match(r'^There (?:was|were) \d+ (failure|error|skipped test|incomplete test|risky test)', line)):
                listing = skipped if 'skipped' in heading[1] or 'incomplete' in heading[1] else bad if heading[1] != 'risky test' else None
            if listing is not None and (one := re.match(r'^\d+\) (?:[\w\\]+)::(\w+)', line)):
                listing.add(one[1])
            if (one := re.match(r'^\s*(not )?ok \d+ - (.*?)(?: # (SKIP|TODO).*)?$', line)):
                (bad if one[1] else skipped if one[3] else named).add(one[2].replace('\\#', '#'))
            if (one := re.match(r'^(✅|❌|❎|⏭️?) \S+?_test\.dart: (.*)$', line)):
                {'✅': named, '❌': bad}.get(one[1], skipped).add(re.sub(r' \((?:failed|skipped)\)$', '', one[2]))

    return parts, bad, skipped, named


def called(test):
    """The name as a log has it: a row may put the class before it, and a title may carry the marks of its source."""
    return re.sub(r'^\w+::(?=\w+$)', '', test).replace("\\'", "'").replace('\\"', '"')


def is_of_the_server(test):
    return re.fullmatch(r'\w+', called(test)) is not None


def stands_in(test, passed):
    """Whether the clients printed it as passed. A title with a value in it is printed with the value."""
    parts = re.split(r'\$\{[^}]*\}|\$\w+', called(test))
    return re.search('.*'.join(re.escape(part) for part in parts), passed) is not None


def without(text, sentences):
    for sentence in sentences:
        text = text.replace(sentence, '')
    return re.sub(r'\s{2,}', ' ', text).strip()


def main():
    ask = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ask.add_argument('--day', required=True)
    ask.add_argument('--sha', required=True)
    ask.add_argument('--logs')
    ask.add_argument('--parts', type=int, default=8, help='into how many parts the server suite was dealt')
    ask.add_argument('--write', action='store_true')
    said = ask.parse_args()

    with open(ROWS, encoding='utf-8') as file:
        delivered = json.load(file)
    rows = {name: row for name, row in delivered.get('rows', delivered).items() if isinstance(row, dict)}
    parts, bad, skipped, named = read(said.logs) if said.logs else ([], set(), set(), set())
    passed = '\n'.join(sorted(named))
    good = [line for _, line in parts if line.startswith('OK')]
    print(f'{len(parts)} parts of the server suite, {len(good)} of them OK; {len(named)} tests of the clients passed; {len(skipped)} skipped, {len(bad)} did not pass')
    left_out = sum(int(count[1]) for _, line in parts if (count := re.search(r'Skipped: (\d+)', line)))
    print(f'{left_out} of the server were skipped' + (f": {', '.join(sorted(skipped))}" if skipped else ''))
    if said.write and (len(good) != said.parts or len(parts) != said.parts or not named or bad):
        sys.exit('The round is not over or not green: nothing was changed.')

    promoted, kept, left = [], [], []
    for name, row in rows.items():
        if row.get('state') != 'implemented' or not row.get('tests'):
            continue
        missing = [
            test for test in row['tests']
            if called(test) in skipped or called(test) in bad or (not is_of_the_server(test) and said.logs and not stands_in(test, passed))
        ]
        if missing:
            kept.append((name, missing))
            continue
        promoted.append(name)
        row['state'] = 'tested'
        row['evidence'] = f"{without(row.get('evidence', ''), WAITED)} Passed in the full round of {said.day} at `{said.sha}`.".strip()
        row['remaining'] = without(row.get('remaining') or '', WAITED)

    for (name, field), changes in IN_ONE_ROW.items():
        for old, new in changes:
            if old not in (rows[name].get(field) or ''):
                print(f'  {name} {field} no longer says: {old.strip()[:90]}')
            rows[name][field] = (rows[name].get(field) or '').replace(old, new).strip()

    # A row that was finished before may still say of a part of it that it was not run.
    for name, row in rows.items():
        if row.get('state') in ('tested', 'verified') and name not in promoted:
            for field in ('evidence', 'remaining'):
                if row.get(field):
                    row[field] = without(row[field], WAITED)
        for field in ('evidence', 'remaining'):
            for sentence in re.split(r'(?<=[.:;])\s+', row.get(field) or ''):
                if SPEAKS_OF_A_RUN.search(sentence) and 'Passed in the full round' not in sentence:
                    left.append((name, row['state'], field, sentence))
        if not row.get('remaining'):
            row.pop('remaining', None)

    print(f'{len(promoted)} rows become tested; {len(kept)} do not')
    for name, missing in kept:
        print('  stays:', name, '|', '; '.join(missing)[:220])
    print(f'{len(left)} sentences to be read by a person')
    for name, state, field, sentence in left:
        print(f'  {name} [{state}] {field}: {sentence[:260]}')

    if said.write:
        with open(ROWS, 'w', encoding='utf-8') as file:
            json.dump(delivered, file, ensure_ascii=False, indent=1)
            file.write('\n')
        print('Written. Now: python3 tools/v4/record.py --all, and build the matrix again.')


if __name__ == '__main__':
    main()
