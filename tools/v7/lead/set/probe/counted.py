"""counted.py FOLDER : what the tests of a run counted, read out of its logs"""
import re,sys,pathlib
def clean(p): return re.sub(r'\x1b\[[0-9;]*m','',p.read_text(errors='replace'))
tot=bad=skip=parts=0
for p in sorted(pathlib.Path(sys.argv[1]).glob('Backend-tests*')):
    t=clean(p)
    ok=re.findall(r'OK \((\d+) tests?, \d+ assertions\)',t); ko=re.findall(r'Tests: (\d+), Assertions: \d+((?:, [A-Za-z ]+: \d+)*)',t)
    if ok: tot+=int(ok[-1]); parts+=1
    elif ko:
        a,rest=ko[-1]; tot+=int(a); parts+=1; m=dict(re.findall(r', ([A-Za-z ]+): (\d+)',rest)); bad+=int(m.get('Errors',0))+int(m.get('Failures',0)); skip+=int(m.get('Skipped',0))
print(f'server: {parts} parts, {tot} tests, {bad} red, {skip} skipped, {tot-bad-skip} passed')
for p in pathlib.Path(sys.argv[1]).iterdir():
    t=clean(p)
    if 'Vue' in p.name or 'Dashboard' in p.name:
        print('web:',re.findall(r'(?:#|ℹ) (tests|pass|fail|skipped) (\d+)',t)[-4:])
    if 'Flutter' in p.name:
        print('phone:',re.findall(r'\+(\d+)(?: ~(\d+))?(?: -(\d+))?: (All tests passed!|Some tests failed)',t)[-1:], re.findall(r'\d+ tests? passed[^\n]*|🎉[^\n]*',t)[-2:])
