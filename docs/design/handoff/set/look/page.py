import re,sys
# page.py FILE PAGE [WIDTH] [FROM] [TO] : the lines of one page out of a still file, the same ones of two languages or widths beside each other
f,page=sys.argv[1:3]; w=int(sys.argv[3]) if len(sys.argv)>3 else 230; a=int(sys.argv[4]) if len(sys.argv)>4 else 0; b=int(sys.argv[5]) if len(sys.argv)>5 else 999
on=False; out=[]
for l in open(f,encoding='utf8'):
    if l.startswith('## '): on=l[3:].rsplit(':',1)[0].split(': ')[0].strip()==page or l[3:].startswith(page+':'); continue
    if on and l.strip(): out.append(l.rstrip())
print(len(out))
for l in out[a:b]:
    head,_,who=l.partition(' || '); print(head.strip()[:w]+'  ['+who.strip()[:60]+']')
