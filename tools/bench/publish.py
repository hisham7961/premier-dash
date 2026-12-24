#!/usr/bin/env python3
"""Write what was measured into the results document.

    python3 tools/bench/publish.py storage/bench
    python3 tools/bench/publish.py storage/bench --document=docs/v4/PERFORMANCE_RESULTS.md
    python3 tools/bench/publish.py storage/bench-against --against=fb44e9e6

Reads from the directory what `all.sh` left there: legal.json, business.json and kept.json from
`api.php`, beside.json from `beside-evaluation.php`, and before.json and kept-before.json where the
release before was asked the same on the same data. What `against.sh` left there is read too: the same of the
release before under names that begin with `before-`, for the legal centre as well. Without a document the
tables go to standard output.
With one, each replaces what stands between its two marks there:

    <!-- measured: legal -->
    <!-- /measured -->

Everything between two marks is written by this script and by nobody else. What the figures mean is
written around them by a person. A file that is missing leaves its table as it was, and says so.
"""
import io
import json
import os
import re
import sys

HOLDS = [
    ('odoo_accounts', 'Odoo accounts'), ('companies', 'companies in Odoo'), ('invoices', 'invoices'),
    ('invoice_items', 'invoice lines'), ('sales_orders', 'orders'), ('accounting_entry_lines', 'ledger lines'),
    ('legal_entities', 'legal entities'), ('legal_obligations', 'duties'), ('legal_documents', 'papers'),
    ('compliance_records', 'entries in the registers'), ('compliance_evidence', 'pieces of evidence'),
]


def load(directory, name):
    path = os.path.join(directory, name + '.json')
    if not os.path.exists(path):
        return None
    with io.open(path, encoding='utf-8') as handle:
        return json.load(handle)


def ms(value):
    if value is None:
        return ''
    return '{:,.0f}'.format(value) if value >= 100 else '{:,.1f}'.format(value)


def busy(machine, runs):
    """How many processes wanted the processors meanwhile. Over their number, somebody waited."""
    seen = [one for run in runs if run for one in run.get('load', [])]
    if not seen:
        return []
    said = '{:.0f} to {:.0f} processes at a time wanted a processor'.format(min(seen), max(seen))
    if max(seen) > 1.5 * machine['processors']:
        said += '. Others used the machine, and every request took longer than it would have alone'
    return ['| How busy it was | {} |'.format(said)]


def names(cases):
    """Cases as json_encode leaves them: a list of names, or a map from the name to what was wrong."""
    return [str(one) for one in cases]


def of_the_run(legal, business, kept, beside, before, against=None):
    first = legal or business or beside
    machine = first['machine']
    commits = sorted({run['commit'][:8] + (' with changes that were not committed' if run.get('changed_since') else '')
                      for run in (legal, business, beside) if run})
    lines = [
        '| | |', '|---|---|',
        '| Measured on | {} |'.format(first['measured_on']),
        '| This release at | {} |'.format(', '.join('`{}`'.format(c) if ' ' not in c else c for c in commits)),
        *(['| The release before | `{}`, asked about the same records in its own tables |'.format(against)] if against else []),
        '| The machine | {processors} processors, {:,.0f} GB of memory, PostgreSQL {version} with {shared_buffers} of shared buffers, PHP {php} |'.format(
            machine['memory_mb'] / 1024, version=machine['postgresql'].split(' ')[0], php=first['php'], **{k: machine[k] for k in ('processors', 'shared_buffers')}),
        *busy(machine, (legal, business, before)),
        '| What the database held | {} |'.format(', '.join('{:,} {}'.format(first['holds'][key], word) for key, word in HOLDS if key in first['holds'])),
        '| Requests for each case | {} |'.format(', '.join('{} for {}'.format(run['runs'], what) for run, what in (
            (legal, 'the legal centre'), (business, 'the business pages'), (before, 'the release before'), (kept, 'the pages with nothing kept'),
            (beside, 'each pass beside the evaluation')) if run)),
    ]
    return lines


def over_budget(legal, business):
    lines = []
    for run, what in ((legal, 'The legal centre'), (business, 'The business pages')):
        if run is None:
            continue
        over = [(case, m) for case, m in run['results'].items() if m['p95'] > m['target']]
        lines += ['**{}: {} of {} cases.**'.format(what, len(over), len(run['results'])), '']
        if over:
            lines += ['| Case | Budget, ms | p50 | p95 | Times its budget | Work |', '|---|---:|---:|---:|---:|---:|']
            for case, m in sorted(over, key=lambda pair: -pair[1]['p95'] / pair[1]['target']):
                lines.append('| {} | {:,} | {} | {} | {:.1f} | {} |'.format(case, m['target'], ms(m['p50']), ms(m['p95']), m['p95'] / m['target'], ms(m.get('work'))))
            lines.append('')
            if all(m.get('work') for _, m in over):
                # On a machine others use the clock says as much about them. The work does not.
                alone = [case for case, m in over if m['work'] > m['target']]
                lines += [('For {} of these the work alone takes longer than the budget, so a machine nobody else uses would not bring them '
                           'inside it: {}.'.format(len(alone), ', '.join(alone)) if alone else
                           'For none of these does the work alone take longer than the budget.'), '']
        for kind, word in (('empty', 'answered with less than there is, and so were not measured'), ('failed', 'failed')):
            if run[kind]:
                lines += ['{} {}: {}.'.format(len(run[kind]), word, ', '.join(names(run[kind]))), '']
    return lines[:-1]


def missed(before, case):
    """Why the release before has no figure for a case."""
    failed = before['failed'] if isinstance(before['failed'], dict) else {}
    return 'no answer' if str(failed.get(case, '')).startswith('no answer') else 'not measured'


def of_the_cases(business, before):
    if before is None:
        lines = ['| Case | Budget, ms | p50 | p95 | Work | Statements |', '|---|---:|---:|---:|---:|---:|']
    else:
        lines = ['| Case | Budget, ms | p50 before | now | p95 before | now | Work before | now | Statements before | now |', '|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|']
    for case, m in business['results'].items():
        over = ' **over**' if m['p95'] > m['target'] else ''
        name = re.sub('^legal: ', '', case)
        if before is None:
            lines.append('| {} | {:,} | {} | {}{} | {} | {:,} |'.format(name, m['target'], ms(m['p50']), ms(m['p95']), over, ms(m.get('work')), m['queries']))
            continue
        was = before['results'].get(case)
        lines.append('| {} | {:,} | {} | {} | {}{} | {}{} | {} | {} | {} | {:,} |'.format(
            name, m['target'], ms(was['p50']) if was else missed(before, case), ms(m['p50']),
            ms(was['p95']) if was else missed(before, case), ' **over**' if was and was['p95'] > was['target'] else '', ms(m['p95']), over,
            ms(was.get('work')) if was else '', ms(m.get('work')), '{:,}'.format(was['queries']) if was else '', m['queries']))
    return lines


def of_the_pages_with_nothing_kept(kept, before):
    if before is None:
        lines = ['| Case | p50 | p95 | Work | Statements |', '|---|---:|---:|---:|---:|']
    else:
        lines = ['| Case | p50 before | now | p95 before | now | Work before | now | Statements before | now |', '|---|---:|---:|---:|---:|---:|---:|---:|---:|']
    for case, m in kept['results'].items():
        now = [ms(m['p50']), ms(m['p95']), ms(m.get('work')), '{:,}'.format(m['queries'])]
        if before is not None:
            was = before['results'].get(case)
            then = [ms(was['p50']), ms(was['p95']), ms(was.get('work')), '{:,}'.format(was['queries'])] if was else [missed(before, case)] * 2 + [''] * 2
            now = [one for pair in zip(then, now) for one in pair]
        lines.append('| {} | {} |'.format(case, ' | '.join(now)))
    for kind, word in (('empty', 'answered with less than there is'), ('failed', 'failed')):
        if kept[kind]:
            lines += ['', '{} {}: {}.'.format(len(kept[kind]), word, ', '.join(names(kept[kind])))]
    return lines


def together(*runs):
    """Several runs of one release as one: whoever compares them looks at each case, whatever part asked it."""
    runs = [run for run in runs if run]
    if not runs:
        return None
    of = lambda key: {str(case): said for run in runs if isinstance(run[key], dict) for case, said in run[key].items()}  # noqa: E731
    return {**runs[0], 'results': of('results'), 'failed': of('failed'), 'empty': of('empty')}


def of_what_is_written_later(later, legal, before):
    lines = ['| File | Until it was there, before | Until its reader is told, now: p50 | p95 | Budget, ms | Work of the worker, now |', '|---|---:|---:|---:|---:|---:|']
    for case, m in later['results'].items():
        was = before['results'].get(case) if before else None
        worker = legal['results'].get(case) if legal else None
        lines.append('| {} | {} | {} | {}{} | {:,} | {} |'.format(
            re.sub('^legal: ', '', case), ms(was['p50']) if was else 'not measured', ms(m['p50']), ms(m['p95']), ' **over**' if m['p95'] > m['target'] else '',
            m['target'], ms(worker.get('work')) if worker else 'not measured'))
    return lines


def of_what_moved(business, before):
    """Which cases ask more or less of the machine than they did.

    By the work the processors had with a request, because the two releases are asked one after the other and
    not in the same minutes. Where that was not measured, by the time the middle request took.
    """
    both = [(case, before['results'][case], m) for case, m in business['results'].items() if case in before['results']]
    worked = all(x.get('work') for _, was, m in both for x in (was, m))
    by = 'work' if worked else 'p50'
    middle = lambda key: sorted(m[key] / was[key] for _, was, m in both)[len(both) // 2]  # noqa: E731
    moved = [(case, was, m) for case, was, m in both if abs(m[by] - was[by]) > 50 and not 0.75 <= m[by] / was[by] <= 4 / 3]
    crossed = [(case, was, m) for case, was, m in both if was['p95'] <= was['target'] < m['p95']]
    back = [(case, was, m) for case, was, m in both if m['p95'] <= m['target'] < was['p95']]
    lines = ['{} cases were measured on both. The middle one takes {:.2f} times as long as it did{}.'.format(
        len(both), middle('p50'), ', and {:.2f} times the work'.format(middle('work')) if worked else ''), '']
    silent = [case for case in business['results'] if case not in before['results'] and missed(before, case) == 'no answer']
    if silent:
        lines.append('- No answer from the release before, because a statement of it found no end: {}.'.format('; '.join(silent)))
    for title, found in (('Inside its budget before and over it now', crossed), ('Over its budget before and inside it now', back)):
        lines.append('- {}: {}.'.format(title, '; '.join('{} ({} ms, then {})'.format(c, ms(w['p95']), ms(m['p95'])) for c, w, m in found) or 'none'))
    for title, found in (
        ('Over a third more work, and over 50 ms of it' if worked else 'More than a third slower, and by over 50 ms', [x for x in moved if x[2][by] > x[1][by]]),
        ('Over a quarter less work, and over 50 ms of it' if worked else 'More than a quarter faster, and by over 50 ms', [x for x in moved if x[2][by] < x[1][by]]),
    ):
        lines.append('- {}: {}.'.format(title, '; '.join('{} ({} ms, then {})'.format(c, ms(w[by]), ms(m[by])) for c, w, m in found) or 'none'))
    return lines


def of_beside(beside):
    what = beside['evaluation']
    lines = [
        '{} evaluations of {} legal entities came to their end while the pages were asked, {} failed, by {} workers at the priority production gives them. '
        'They were at work for {}% of that time.'.format(what['finished'], what['companies'], what['broke'], what['workers'], what['share_of_the_time']), '',
        '| Case | Budget, ms | p50 alone | p50 beside | p95 alone | p95 beside | |', '|---|---:|---:|---:|---:|---:|---|',
    ]
    for case, m in beside['results'].items():
        lines.append('| {} | {:,} | {} | {} | {} | {} | {} |'.format(
            case, m['target'], ms(max(m['p50_alone'])), ms(m['p50_beside']), ms(max(m['p95_alone'])), ms(m['p95_beside']),
            m['slowed'] or ('its two passes alone differ' if m.get('unsteady') else '')))
    slowed = [case for case, m in beside['results'].items() if m['slowed']]
    lines += ['', '{} of {} cases were slowed{}.'.format(len(slowed), len(beside['results']), ': ' + ', '.join(slowed) if slowed else '')]
    return lines


def main(arguments):
    document = next((a.split('=', 1)[1] for a in arguments if a.startswith('--document=')), None)
    directory = next((a for a in arguments if not a.startswith('--')), 'storage/bench')
    legal, business, beside, later = (load(directory, name) for name in ('legal', 'business', 'beside', 'later'))
    before = load(directory, 'before') or load(directory, 'before-business')
    legal_before = load(directory, 'before-legal')
    kept = together(load(directory, 'kept-legal'), load(directory, 'kept'))
    kept_before = load(directory, 'kept-before') or together(load(directory, 'before-kept-legal'), load(directory, 'before-kept'))

    if not (legal or business or beside):
        sys.exit('Nothing was measured into {}.'.format(directory))

    tables = {
        'run': of_the_run(legal, business, kept, beside, before, next((a.split('=', 1)[1] for a in arguments if a.startswith('--against=')), None)),
        'over': over_budget(legal, business) if legal or business else None,
        'legal': of_the_cases(legal, legal_before) if legal else None,
        'business': of_the_cases(business, before) if business else None,
        'kept': of_the_pages_with_nothing_kept(kept, kept_before) if kept else None,
        'later': of_what_is_written_later(later, legal, legal_before) if later else None,
        'moved': of_what_moved(together(legal if legal_before else None, business), together(legal_before, before)) if business and before else None,
        'beside': of_beside(beside) if beside else None,
    }

    if document is None:
        for name, lines in tables.items():
            if lines:
                print('## {}\n\n{}\n'.format(name, '\n'.join(lines)))
        return

    with io.open(document, encoding='utf-8') as handle:
        text = handle.read()

    for name, lines in tables.items():
        # Never past the next table, or a pair of marks with nothing between them would take that one too.
        between = re.compile('(<!-- measured: {} -->\n)(?:(?!<!-- measured).)*?(<!-- /measured -->)'.format(name), re.S)
        if lines is None:
            if between.search(text):
                print('{}: nothing measured, left as it was'.format(name))
            continue
        if not between.search(text):
            sys.exit('{} has no place for the table "{}".'.format(document, name))
        text = between.sub(lambda found: '{}{}\n{}'.format(found.group(1), '\n'.join(lines), found.group(2)), text)

    with io.open(document, 'w', encoding='utf-8') as handle:
        handle.write(text)
    print('Written to {}'.format(document))


if __name__ == '__main__':
    main(sys.argv[1:])
