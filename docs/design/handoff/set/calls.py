#!/usr/bin/env python3
"""calls.py [BEFORE AFTER]   every call of the server that the app could make in the release before, by its method and address, and those that nothing in the app names now.
A function that was lost with its page is seen here at once: an address nobody calls. BEFORE and AFTER are trees; without them wt/before and the tree this is run in.
31 December, 16:54: 1004 calls before, 1009 now, none gone."""
import glob, os, re, subprocess, sys
CALL = re.compile(r"\.(get|post|put|patch|delete|send|fetch|getList|read|write|download|upload)\w*(?:<[^>]*>)?\(\s*(?:'(?:GET|POST|PUT|PATCH|DELETE)',\s*)?((?:'[^'\n]*'\s*)+)")
def named(root):
    calls = {}
    for file in glob.glob(root + '/mobile/lib/**/*.dart', recursive=True):
        if '/l10n/' in file: continue
        for one in CALL.finditer(open(file, encoding='utf8').read()):
            path = re.sub(r"\$\{[^}]*\}|\$\w+", '*', ''.join(re.findall(r"'([^']*)'", one[2])))
            if '/' in path: calls.setdefault((one[1], re.sub(r'\?.*', '', path).strip('/')), set()).add(os.path.basename(file))
    return calls
here = subprocess.run(['git', 'rev-parse', '--show-toplevel'], capture_output=True, text=True).stdout.strip()
before, after = sys.argv[1:3] if len(sys.argv) > 2 else ('/tmp/premier-v4/wt/before', here)
was, now = named(before), named(after)
gone = sorted(set(was) - set(now))
print(f'{len(was)} calls before, {len(now)} now, {len(gone)} gone')
for one in gone: print('GONE', *one, 'from', *sorted(was[one])[:3])
sys.exit(bool(gone))
