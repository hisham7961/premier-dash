"""Writes a file out of a heredoc of an earlier command of this session: from-record.py MARK OUT (MARK is the path after `cat > `)."""
import json,sys
mark="cat > "+sys.argv[1]+" <<'EOF'\n"
for l in open('/root/.claude/projects/-home-user-premier-dash/d38f1dfa-be70-533d-867c-bf97f8e0772d.jsonl',encoding='utf-8'):
    if sys.argv[1] not in l: continue
    for b in ((json.loads(l).get('message') or {}).get('content') or []):
        c=b['input'].get('command','') if isinstance(b,dict) and b.get('type')=='tool_use' and isinstance(b.get('input'),dict) else ''
        if mark in c:
            a=c.index(mark)+len(mark); t=c[a:c.index("\nEOF\n",a)+1]
            open(sys.argv[2],'w',encoding='utf-8').write(t); print(len(t)); sys.exit()
sys.exit('not found')
