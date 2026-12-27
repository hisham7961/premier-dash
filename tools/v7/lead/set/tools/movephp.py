"""movephp.py BACKEND NEW_NAMESPACE Class=old/path.php … : moves classes to another namespace and puts every reference right."""
import pathlib,re,subprocess,sys
B=pathlib.Path(sys.argv[1]); new=sys.argv[2]; to='app/'+new.replace('App\\','').replace('\\','/')
moves={}
for a in sys.argv[3:]:
    c,f=a.split('='); s=(B/f).read_text(); moves[c]=(re.search(r'^namespace ([^;]+);',s,re.M).group(1),f)
(B/to).mkdir(parents=True,exist_ok=True)
for c,(ns,f) in moves.items(): subprocess.check_call(['git','mv',f,f'{to}/{c}.php'],cwd=B)
n=0
for p in [p for d in ('app','tests','database','routes','config') for p in (B/d).rglob('*.php')]:
    s=o=p.read_text(); m=re.search(r'^namespace ([^;]+);',s,re.M); ns=m.group(1) if m else ''
    own=p.parent==B/to and p.stem in moves
    if own:
        s=s.replace(f'namespace {moves[p.stem][0]};',f'namespace {new};',1)
        old=moves[p.stem][0]
        # what stood beside it before and stays there is named in full now
        for q in (B/moves[p.stem][1]).parent.glob('*.php'):
            if q.stem not in moves and re.search(rf'(?<![\\\w$>]){q.stem}\b',s) and f'\\{q.stem};' not in s:
                s=re.sub(r'(^namespace [^;]+;\n\n)',lambda k:k.group(1)+f'use {old}\\{q.stem};\n'+('' if re.search(r'^use ',s,re.M) else '\n'),s,count=1,flags=re.M)
    body=re.sub(r'^use .*$','',s,flags=re.M)
    for c,(old,_) in moves.items():
        s=re.sub(re.escape(f'{old}\\{c}')+r'(?!\w)',lambda _:f'{new}\\{c}',s)
        if own: s=s.replace(f'use {new}\\{c};\n','')
        elif ns==old and re.search(rf'(?<![\\\w$>]){c}\b',body) and f'use {new}\\{c};' not in s:
            s=re.sub(r'(^namespace [^;]+;\n\n)',lambda k:k.group(1)+f'use {new}\\{c};\n'+('' if re.search(r'^use ',s,re.M) else '\n'),s,count=1,flags=re.M)
        elif ns==new and not own and f'use {new}\\{c};' in s: s=s.replace(f'use {new}\\{c};\n','')
    if s!=o: p.write_text(s); n+=1
W=B.parent
for p in list((W/'docs').rglob('*.md'))+list((W/'tools').rglob('*.json'))+[W/'ARCHITECTURE.md']:
    s=o=p.read_text()
    for c,(_,f) in moves.items(): s=s.replace(f,f'{to}/{c}.php')
    if s!=o: p.write_text(s); print('doc',p.relative_to(W))
print(n,'files')
