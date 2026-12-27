"""after_round.py LOGS SHA DAY RUN — the rows written by hand after the full round, as a file for record.py.

LOGS is the folder of the round's logs. Nothing is written about a figure that is not read here.
"""
import glob, json, os, re, sys

logs, sha, day, run = sys.argv[1:5]
strip = lambda text: re.sub(r'\x1b\[[0-9;]*m', '', text)
read = lambda name: strip(open(os.path.join(logs, name), encoding='utf-8', errors='replace').read())

parts = sorted(glob.glob(os.path.join(logs, 'Backend-tests-part-*-of-8.log')))
assert len(parts) == 8, parts
tests = assertions = skipped = 0
for part in parts:
    text = strip(open(part, encoding='utf-8', errors='replace').read())
    clean = re.findall(r'OK \((\d+) tests?, (\d+) assertions?\)', text)
    if clean:
        t, a, s = int(clean[-1][0]), int(clean[-1][1]), 0
    else:
        line = re.findall(r'Tests: (\d+), Assertions: (\d+)(.*)', text)[-1]
        assert 'Failures' not in line[2] and 'Errors' not in line[2], (part, line)
        t, a, s = int(line[0]), int(line[1]), int((re.search(r'Skipped: (\d+)', line[2]) or [0, 0])[1])
    tests, assertions, skipped = tests + t, assertions + a, skipped + s
web = read('Dashboard-Vue-3.log')
web = {k: int(re.findall(rf'(?:ℹ|#) {k} (\d+)', web)[-1]) for k in ('tests', 'pass', 'fail', 'skipped')}
assert web['fail'] == 0
phone = re.findall(r'(\d+) tests? passed(?:, (\d+) skipped)?', read('Mobile-Flutter.log'))[-1]
phone = {'passed': int(phone[0]), 'skipped': int(phone[1] or 0)}
n = lambda value: f'{value:,}'
out = {'sha': sha, 'day': day, 'run': run, 'server': {'tests': tests, 'assertions': assertions, 'skipped': skipped}, 'web': web, 'phone': phone}
json.dump(out, open('/tmp/premier-v4/bg/round.json', 'w'), indent=1)
print(json.dumps(out))
