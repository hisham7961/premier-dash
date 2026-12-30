#!/usr/bin/env python3
"""seen.py RUN OUT.jpg [PATTERN] [--corner=ar.dark.desktop] [--cols=5] [--w=420] [--h=560] [--side=after|both] [--fetch-only]
The pictures a proof on GitHub took, on one sheet: every page of it in one corner. They are kept in tmp/seen/RUN until it is deleted."""
import sys,subprocess,json,os,zipfile,re,glob
from PIL import Image,ImageDraw
a=[x for x in sys.argv[1:] if not x.startswith('--')]; o=dict((x[2:].split('=',1)+[''])[:2] for x in sys.argv[1:] if x.startswith('--'))
run,out=a[0],a[1]; pat=re.compile(a[2] if len(a)>2 else '.'); R='repos/hisham7961/premier-dash'; D=f'/tmp/premier-v4/tmp/seen/{run}'
if not os.path.isdir(D):
    os.makedirs(D)
    for x in json.loads(subprocess.run(['gh','api',f'{R}/actions/runs/{run}/artifacts?per_page=100'],capture_output=True,text=True).stdout)['artifacts']:
        if not x['name'].startswith('seen'): continue
        z=f'{D}/a.zip'; open(z,'wb').write(subprocess.run(['gh','api',f"{R}/actions/artifacts/{x['id']}/zip"],capture_output=True).stdout)
        with zipfile.ZipFile(z) as f:
            for i in f.infolist():
                p=os.path.realpath(os.path.join(D,i.filename))
                if p.startswith(D+'/'): f.extract(i,D)
        os.remove(z)
P=[p for p in glob.glob(D+'/**/*.*',recursive=True) if re.search(r'\.(jpg|png|webp)$',p)]
print(len(P),'pictures; as',P[0].replace(D,'') if P else '')
if 'fetch-only' in o: sys.exit()
c=o.get('corner','ar.dark.desktop'); side=o.get('side','after')
some=sorted(p for p in P if c in p and pat.search(os.path.basename(p)) and ('/before' not in p if side=='after' else True) and 'is-' not in os.path.basename(p) and os.path.basename(p).startswith('owner'))
if 'all' not in o:
    one={}
    for p in some:
        k=re.sub(r'-(entity|companies|company|range|office|state|view|tab|page|q|from|sort)-.*$','',re.sub(r'^owner\.','',os.path.basename(p)).split('.')[0]); k=re.sub(r'-\d+','-N',k)
        if k not in one or len(p)<len(one[k]): one[k]=p
    some=sorted(one.values())[:int(o.get('most',30))]
W,H,n=int(o.get('w',420)),int(o.get('h',560)),int(o.get('cols',5)); rows=-(-len(some)//n); print(len(some),'on the sheet')
S=Image.new('RGB',(n*(W+8),max(1,rows)*(H+20)),(96,96,96)); d=ImageDraw.Draw(S)
for i,p in enumerate(some):
    im=Image.open(p).convert('RGB'); im=im.resize((W,round(im.height*W/im.width))).crop((0,0,W,H)); x,y=(i%n)*(W+8),(i//n)*(H+20); S.paste(im,(x,y+16)); d.text((x+2,y+2),re.sub(r'^owner\.','',os.path.basename(p))[:60],fill=(255,255,255))
S.save(out,quality=80); print(out,S.size)
