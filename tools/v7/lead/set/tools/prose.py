# prose.py FILE : the text of the performance document without its measured tables
import re,sys
t=open(sys.argv[1],encoding='utf-8').read()
t=re.sub(r'(<!-- measured: (\w+) -->\n).*?(<!-- /measured -->)',r'<<\2>>',t,flags=re.S)
a=t.index('## 3.'); b=t.index('## 7.')
print(t[a:b])
