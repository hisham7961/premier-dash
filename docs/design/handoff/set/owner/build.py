#!/usr/bin/env python3
"""build.py [OUT]   the page of before and after for the owner: OUT/index.html with OUT/img/{before,after}/NAME.webp and OUT/films/*.mp4.
Reads beside it final.txt (name|address|corner|section|caption), final-app.txt (the same for the app), films.txt (name|before.mp4|after.mp4|caption),
numbers.json ([{"label","before","after","unit"}]) and before|after/NAME.jpg. A pair without both pictures is left out and named."""
import html,json,os,sys
from PIL import Image
H=os.path.dirname(os.path.abspath(__file__)); OUT=sys.argv[1] if len(sys.argv)>1 else H+'/gallery'
SECTIONS=[('الرئيسية والمال','home'),('التجارة','trade'),('القانون والامتثال','law'),('الاستراتيجية','strategy'),('القوى العاملة','workforce'),('التكاملات','connected'),('الدخول والإعدادات','entry'),('في اليد','hand'),('التطبيق','app')]
HUE={'home':'lime','trade':'violet','law':'coral','strategy':'azure','workforce':'orchid','connected':'aqua','entry':'sky','hand':'teal','app':'amber'}
def rows(f): return [l.rstrip('\n').split('|') for l in open(f'{H}/{f}',encoding='utf8') if l.strip() and not l.startswith('#')] if os.path.exists(f'{H}/{f}') else []
pairs=[]; left=[]
for f in ('final.txt','final-app.txt'):
    for name,address,corner,section,caption in rows(f):
        both=[f'{H}/{side}/{name}.jpg' for side in ('before','after')]
        if not all(map(os.path.exists,both)): left.append(name); continue
        size=None
        for side,src in zip(('before','after'),both):
            d=f'{OUT}/img/{side}'; os.makedirs(d,exist_ok=True); im=Image.open(src).convert('RGB'); most=1760 if im.width>im.height else 720
            if im.width>most: im=im.resize((most,round(im.height*most/im.width)),Image.LANCZOS)
            size=size or im.size; im.save(f'{d}/{name}.webp','WEBP',quality=80,method=5)
        lang,theme,_=corner.split('-')[:3]
        pairs.append(dict(name=name,address=address,section=section,caption=caption,w=size[0],h=size[1],says=('بالعربية' if lang=='ar' else 'بالإنجليزية')+('، ليلًا' if theme=='dark' else '، نهارًا')))
E=html.escape
def pair(p,first=False):
    tall=p['h']>p['w']; lazy='' if first else ' loading="lazy"'
    return f'''<figure class="pair{' tall' if tall else ''}" id="p-{p['name']}"><div class="cmp" style="aspect-ratio:{p['w']}/{p['h']}"><img src="img/before/{p['name']}.webp" alt="{E(p['caption'])}، قبل"{lazy} width="{p['w']}" height="{p['h']}"><img class="now" src="img/after/{p['name']}.webp" alt="{E(p['caption'])}، بعد"{lazy} width="{p['w']}" height="{p['h']}"><i></i><b class="was">قبل</b><b class="is">بعد</b><input type="range" min="0" max="100" value="50" dir="ltr" id="r-{p['name']}" aria-label="{E(p['caption'])}: من قبل إلى بعد"></div><figcaption><strong>{E(p['caption'])}</strong><span>{p['says']}</span><button type="button" data-big="{p['name']}">كبّرها</button></figcaption></figure>'''
parts=[]
for title,key in SECTIONS:
    some=[p for p in pairs if p['section']==title]
    if some: parts.append((title,key,some))
films=rows('films.txt'); numbers=json.load(open(H+'/numbers.json',encoding='utf8')) if os.path.exists(H+'/numbers.json') else []
lead=pairs[0]
chips=''.join(f'<a href="#{k}">{t} <small>{len(s)}</small></a>' for t,k,s in parts)+('<a href="#films">الحركة</a>' if films else '')+('<a href="#speed">السرعة</a>' if numbers else '')
body=''.join(f'<section id="{k}" class="part {HUE[k]}"><h2>{t}</h2><div class="pairs{" hands" if all(p["h"]>p["w"] for p in s) else ""}">'+''.join(pair(p) for p in s if p is not lead)+'</div></section>' for t,k,s in parts if any(p is not lead for p in s))
if films: body+='<section id="films" class="part lime"><h2>الحركة</h2><div class="films">'+''.join(f'<figure><div class="two">'+''.join(f'<div><b>{w}</b><video src="films/{E(v)}" controls muted loop playsinline preload="metadata"></video></div>' for w,v in (('قبل',b),('بعد',a)) if v)+f'</div><figcaption><strong>{E(c)}</strong></figcaption></figure>' for n,b,a,c in films)+'</div></section>'
if numbers:
    body+='<section id="speed" class="part teal"><h2>السرعة</h2><div class="speed">'
    for n in numbers:
        top=max(n['before'],n['after']) or 1
        body+=f'<div class="n"><h3>{E(n["label"])}</h3>'+''.join(f'<p class="{c}"><span>{w}</span><i style="width:{max(4,100*v/top):.1f}%"></i><b>{E(str(v))} {E(n["unit"])}</b></p>' for w,c,v in (('قبل','was',n['before']),('بعد','is',n['after'])))+'</div>'
    body+='</div></section>'
page=open(H+'/page.html',encoding='utf8').read()
for k,v in dict(LEAD=pair(lead,True),CHIPS=chips,BODY=body,COUNT=str(len(pairs))).items(): page=page.replace('{{'+k+'}}',v)
os.makedirs(OUT,exist_ok=True); open(OUT+'/index.html','w',encoding='utf8').write(page)
size=sum(os.path.getsize(os.path.join(r,f)) for r,_,fs in os.walk(OUT) for f in fs); n=sum(len(fs) for _,_,fs in os.walk(OUT))
print(f'{len(pairs)} pairs, {n} files, {size/1048576:.1f} MB; without both pictures: {" ".join(left) or "none"}')
