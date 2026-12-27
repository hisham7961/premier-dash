"""sheet.py FOLDER OUT WIDTH HEIGHT COLUMNS NAME… — pages side by side in one picture, each cut at HEIGHT."""
import os, sys
from PIL import Image
base,out,w,h,cols=sys.argv[1],sys.argv[2],int(sys.argv[3]),int(sys.argv[4]),int(sys.argv[5])
tiles=[]
for n in sys.argv[6:]:
    p=os.path.join(base,n)
    if not os.path.exists(p): print('missing',n); continue
    im=Image.open(p).convert('RGB'); s=w/im.width; im=im.resize((w,int(im.height*s)))
    im=im.crop((0,0,w,min(im.height,h))); t=Image.new('RGB',(w,h),(120,120,120)); t.paste(im,(0,0)); tiles.append(t)
rows=(len(tiles)+cols-1)//cols
S=Image.new('RGB',(cols*(w+8),rows*(h+8)),(60,60,60))
for i,t in enumerate(tiles): S.paste(t,((i%cols)*(w+8),(i//cols)*(h+8)))
S.save(out,quality=82); print(out,S.size)
