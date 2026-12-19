import json, glob

RUNS = ['wf_cfd7f2ee-389', 'wf_204013cf-200', 'wf_2e35dc6a-17b', 'wf_bef4e5fe-3d5']
BASE = '/root/.claude/projects/-home-user-premier-dash/bd74c377-1e2c-5dd8-ac36-e58b8af53f4a/subagents/workflows/'

def load():
    out = []
    for r in RUNS:
        for line in open(BASE + r + '/journal.jsonl'):
            try: e = json.loads(line)
            except: continue
            if e.get('type') != 'result': continue
            v = e.get('value') or e.get('result') or {}
            if isinstance(v, dict) and 'findings' in v:
                out.append((r, v))
    return out

if __name__ == '__main__':
    reports = load()
    seen, rows = set(), []
    for run, v in reports:
        role = v.get('role', '?')
        for f in v.get('findings', []):
            if f.get('id') in seen: continue
            seen.add(f.get('id')); rows.append((role, f))
    by = {}
    for role, f in rows: by.setdefault(f.get('severity','??'), []).append((role, f))
    for s in ['P0','P1','P2','P3','??']:
        if s not in by: continue
        print('=' * 70)
        print(s, len(by[s]))
        for role, f in by[s]:
            print('  [' + f['id'] + ']')
            print('     ' + f['title'][:240])
    print()
    print('reports:', len(reports), ' findings:', len(rows))

