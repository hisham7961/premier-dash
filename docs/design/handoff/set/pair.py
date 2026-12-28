# pair.py KEY CENTER OUT NAME... — the picture before and the one after beside each other, cut at a height, several pages under one another
import sys, os
from PIL import Image, ImageDraw
key, center, out, *names = sys.argv[1:]
P='/tmp/premier-v4/tmp/design/pairs'
W=760; H=int(os.environ.get('H','1000'))
rows=[]
for n in names:
    pics=[]
    for d in (f'{P}/before/pictures', f'{P}/after-{key}/{center}/pictures'):
        f=f'{d}/{n}.jpg'
        if not os.path.exists(f): pics.append(None); print('not there', f); continue
        im=Image.open(f).convert('RGB'); r=W/im.width; im=im.resize((W,int(im.height*r)), Image.LANCZOS); pics.append(im.crop((0,0,W,min(im.height,H))))
    h=max([p.height for p in pics if p] or [60])
    row=Image.new('RGB',(2*W+16,h+22),(120,120,120)); d=ImageDraw.Draw(row); d.text((6,5),n.encode('ascii','ignore').decode(),fill=(255,255,255))
    for i,p in enumerate(pics):
        if p: row.paste(p,(i*(W+16),22))
    rows.append(row)
sheet=Image.new('RGB',(2*W+16,sum(r.height+10 for r in rows)),(60,60,60)); y=0
for r in rows: sheet.paste(r,(0,y)); y+=r.height+10
sheet.save(out,quality=82); print(out,sheet.size)
