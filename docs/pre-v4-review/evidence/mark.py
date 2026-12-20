import json, sys
P = '/home/user/premier-dash/docs/pre-v4-review/evidence/remediation-status.json'
st = json.load(open(P))
state = sys.argv[1]
note = sys.argv[2]
for fid in sys.argv[3:]:
    st[fid] = {'state': state, 'note': note}
json.dump(st, open(P, 'w'), indent=1, sort_keys=True)
print(f'{state}: {len(sys.argv) - 3} finding(s)')
