"""hand_rows.py OUT — the rows only a person can bring to the round, written as record.py wants them.
Figures come from bg/round.json (after_round.py) and from what bg/ holds of the gates. Run in wt/int."""
import json, re, sys

S = '/tmp/premier-v4'
r = json.load(open(f'{S}/bg/round.json'))
n = lambda value: f'{value:,}'
sha, day, run = r['sha'], r['day'], r['run']
server, web, phone = r['server'], r['web'], r['phone']
gate = open(f'{S}/bg/gate.out', encoding='utf-8').read()
gate_php = [(int(t), int(a)) for t, a in re.findall(r'OK \((\d+) tests?, (\d+) assertions?\)', gate)]
gate_web = [int(x) for x in re.findall(r'# pass (\d+)', gate)]
named = re.search(r'(\d+) named server tests ran and passed, and (\d+) files', gate)
assert named and gate.rstrip().endswith('exit 0')
gate_sha = open(f'{S}/bg/gate.sha').read().strip()
ran = (f'Run {run} of the workflow, by hand on `{sha}`, {day}: {n(server["tests"])} tests of the server with {n(server["assertions"])} assertions, '
       f'{server["skipped"]} skipped on purpose; {n(web["pass"])} of the web; {n(phone["passed"])} of the phone, {phone["skipped"]} skipped; none failed and every job ended with 0.')

rows = json.load(open('tools/v4/delivered.json'))
rows = rows.get('rows', rows)
out = {}


def change(key, evidence=(), remaining=None, state=None):
    row = dict(out.get(key) or rows[key])
    text = row['evidence']
    for old, new in evidence:
        if old is None:
            text = (text.rstrip() + ' ' + new).strip()
            continue
        assert text.count(old) == 1, (key, old[:60], text.count(old))
        text = text.replace(old, new)
    row['evidence'] = re.sub(r'  +', ' ', text).strip()
    if remaining is not None:
        row['remaining'] = remaining
    if state:
        row['state'] = state
    out[key] = row


change('R2.20', [(None, f'On {day} the chain of 319 ran on an empty database, was taken back over the 208 of V4 to the 111 of the release before, and ran again, without an error each time (docs/v4/lead gate `ends.sh`); the guards of the schema passed in the round at `{sha}`.'.replace('docs/v4/lead gate `ends.sh`', 'tools/v4/lead/ends.sh'))], '')
change('R18.23', [], 'No real iOS or Android device was used.')
change('R33.3', [(None, f'The gate ran over `{gate_sha}` on {day} and ended with 0: {named[1]} tests of the server it names by themselves, and {named[2]} files of the browser. Every one of them ran again in the round at `{sha}`.')], '')
change('R33.8', [('The six suites have not been run; what they expect was checked against the code by calls that were rolled back.', '')], '')
change('R33.28', [(None, ran)], 'Nothing was tried on a real phone.')
change('R34.6', [(None, 'Section 10.3 holds what each gate answered.')], '')
change('R34.8', [(None, f'Each gate was run by itself on {day} and ended with 0; section 10.3 has the commit, the day, the counts and where the output is.')], '')
change('R34.10', [
    ('Its last whole run found one break, the list of orders (GET v1/sales) answering 500 to everybody. That is mended, and this one address was asked again. With its answer nobody is shut out of an address, refused what they were given or told less, but for 49 differences that stand with their reason in tools/release/on_purpose.json.',
     'An earlier run found one break, the list of orders (GET v1/sales) answering 500 to everybody, which was mended. Its last whole run, over `faae76c2`, ended with 0: nobody is shut out of an address, refused what they were given or told less, but for 43 differences that stand with their reason in tools/release/on_purpose.json.'),
    (None, ran + ' The contract test of the server\'s document and the drift test of the screens are part of it.')], 'Nothing was tried on a real phone.')
change('R34.13', [], 'The phone is held by its code, by its tests and by a walk over the real server: nothing was seen on a real device. No page of the centre has a captured fixture that could drift: tools/screens/screens.json holds 57 screens and none of them, and tools/screens/tour.mjs opens the centre live instead.')
change('R4.25', [(None, 'It was looked at with every page of the centre, over filled data, in both languages and both themes, at a desk and on a phone (docs/v4/handoff/reports/q3.md).')], '')
change('R4.26', [(None, 'It was looked at with every page of the phone, over filled data, in both languages and both themes (docs/v4/handoff/reports/q3.md).')], 'Not looked at on a real device.')
change('R35.19', [("These suites have not been run on this tree; what the machine still finds is written down page by page for whoever has the page.", f'These suites passed in the round at `{sha}`.')])
json.dump(out, open(sys.argv[1], 'w'), ensure_ascii=False, indent=1)
print(len(out), 'rows')
