import json, collect, re, os

def norm(f):
    return {
        'id': f.get('id'),
        'severity': f.get('severity'),
        'subsystem': f.get('subsystem'),
        'title': f.get('title'),
        'files': f.get('files') or [],
        'reproduction': f.get('reproduction'),
        'expected': f.get('expected'),
        'observed': f.get('observed'),
        'evidence': f.get('evidence'),
        'impact': f.get('impact'),
        'proposed_correction': f.get('proposed_correction'),
        'regression_test': f.get('regression_test'),
        'needs_owner_authorization': f.get('needs_owner_authorization'),
    }

if __name__ == '__main__':
    reps = collect.load()
    out, seen = [], set()
    for run, v in reps:
        role = v.get('role', '?')
        for f in v.get('findings') or []:
            if f.get('id') in seen: continue
            seen.add(f.get('id'))
            d = norm(f); d['reviewer'] = role; d['run'] = run
            out.append(d)
    json.dump(out, open('findings.json', 'w'), indent=1)
    # compact index
    with open('index.txt', 'w') as fh:
        for d in sorted(out, key=lambda x: (x['severity'] or 'Z', x['id'] or '')):
            files = ' '.join(sorted({os.path.basename(p.split(':')[0]) for p in d['files']}))[:140]
            fh.write(f"{d['severity']}\t{d['id']}\t{files}\n")
    print('findings:', len(out))
