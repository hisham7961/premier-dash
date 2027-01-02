"""sheet2.py DIR OUT.jpg COLS WIDE [CROP]: pictures of a folder on one sheet, the narrow ones at a third of the width."""
import sys,glob
from PIL import Image,ImageDraw
d,out,cols,w=sys.argv[1],sys.argv[2],int(sys.argv[3]),int(sys.argv[4]); crop=int(sys.argv[5]) if len(sys.argv)>5 else 900
ims=[]
for f in sorted(glob.glob(d+'/*.png')):
    i=Image.open(f).convert('RGB'); i=i.crop((0,0,i.width,min(i.height,crop))); k=w if i.width>700 else int(w*0.46)
    i=i.resize((k,int(i.height*k/i.width)),Image.LANCZOS); ImageDraw.Draw(i).text((6,3),f.split('/')[-1][:-4],fill=(220,0,0)); ims.append(i)
rows,x,y,h,at=[],0,0,0,[]
W=cols*w+10*(cols-1)
for i in ims:
    if x+i.width>W: x=0; y+=h+10; h=0
    at.append((x,y)); x+=i.width+10; h=max(h,i.height)
s=Image.new('RGB',(W,y+h),(90,90,90))
for i,p in zip(ims,at): s.paste(i,p)
s.save(out,quality=84); print(len(ims),s.size)
