"""uses.py ROOT CLASS[,CLASS…] [PAGE…]: which pages (screens) take in a file that constructs one of these classes, with the file:line."""
import re,sys,os,glob
root=sys.argv[1]; classes=sys.argv[2].split(','); 
L=root+'/mobile/lib/ui'
for f in sorted(glob.glob(L+'/**/*.dart',recursive=True)):
    s=open(f,encoding='utf8').read()
    for m in re.finditer(r'(?<![\w.])(?:const\s+)?('+'|'.join(classes)+r')\(',s):
        line=s.count('\n',0,m.start())+1
        t=s.split('\n')[line-1].strip()
        if re.match(r'(const )?'+m.group(1)+r'\((this\.|\{|super|[\w.]+, \{)',t) and '{super.key' in s[m.start():m.start()+200].split(')')[0]: continue
        print(f[len(L)+1:],line,t[:120])
