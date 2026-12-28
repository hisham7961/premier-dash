"""Print only the conflict hunks of a file (or of every unmerged file), with a little context."""
import re, subprocess, sys
files = sys.argv[1:] or subprocess.run(['git','diff','--name-only','--diff-filter=U'],capture_output=True,text=True).stdout.split()
top = subprocess.run(['git','rev-parse','--show-toplevel'],capture_output=True,text=True).stdout.strip()
for f in files:
    lines = open(f'{top}/{f}', encoding='utf8').read().split('\n')
    print(f'##### {f}')
    i = 0; n = 0
    while i < len(lines):
        if lines[i].startswith('<<<<<<< '):
            j = i
            while not lines[j].startswith('>>>>>>> '): j += 1
            print(f'--- hunk {n} @{i+1}'); print('\n'.join(lines[max(0,i-3):j+4])); n += 1; i = j
        i += 1
