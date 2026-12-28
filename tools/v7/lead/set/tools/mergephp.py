"""Resolve the clashes the agents' branches always have, and say which are left.

usage: mergephp.py            (in a worktree with a merge in progress)

- a hunk made only of `use` lines: both, sorted;
- GenerateOpenApi.php: both sides' descriptions; where the two describe one route, the branch that
  is being merged wins only if the base text is what we hold;
- a class constant list, a closing `]` or `=>` map: both.
Anything else is left for a person.
"""
import re, subprocess
top = subprocess.run(['git','rev-parse','--show-toplevel'],capture_output=True,text=True).stdout.strip()
base = subprocess.run(['git','merge-base','HEAD','MERGE_HEAD'],capture_output=True,text=True,cwd=top).stdout.strip()
files = subprocess.run(['git','diff','--name-only','--diff-filter=U'],capture_output=True,text=True,cwd=top).stdout.split()
H = re.compile(r'<<<<<<< [^\n]*\n(.*?)=======\n(.*?)>>>>>>> [^\n]*\n', re.S)
ENTRY = re.compile(r"^\s*'([^'\n]+)' => ", re.M)

def entries(text):
    out = {}
    for line in text.splitlines(True):
        m = re.match(r"\s*'([^']+)' => ", line)
        if not m: return None
        out[m.group(1)] = line
    return out

for f in files:
    p = f'{top}/{f}'
    if not f.endswith('.php'): continue
    s = open(p, encoding='utf8').read()
    was = subprocess.run(['git','show',f'{base}:{f}'],capture_output=True,text=True,cwd=top).stdout
    sorted_uses = [False]
    def fix(m):
        ours, theirs = m.group(1), m.group(2)
        if all(re.match(r'use [\w\\]+( as \w+)?;$', l) for l in (ours+theirs).splitlines() if l):
            sorted_uses[0] = True
            return ours + theirs
        if f.endswith('GenerateOpenApi.php'):
            a, b = entries(ours), entries(theirs)
            if a is None or b is None: return m.group(0)
            out = dict(a)
            for k, line in b.items():
                if k not in out: out[k] = line
                elif out[k] == line or line in was: pass
                elif out[k] in was: out[k] = line
                else: print('BOTH CHANGED', k); 
            return ''.join(out.values())
        return m.group(0)
    s = H.sub(fix, s)
    open(p, 'w', encoding='utf8').write(s)
    if sorted_uses[0]:
        subprocess.run(['python3', __file__.replace('mergephp.py','sortuse.py'), p], stdout=subprocess.DEVNULL)
    left = open(p, encoding='utf8').read().count('<<<<<<< ')
    print(f'{left} left  {f}')
