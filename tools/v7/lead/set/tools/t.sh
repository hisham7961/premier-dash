#!/bin/bash
# t.sh DB PATHS… : run backend tests against one database, print failures short.
[ $# -ge 2 ] || { echo "t.sh DB PATHS…"; exit 2; }
db=$1; shift
cd "${T_DIR:-/home/user/premier-dash/backend}" || exit 1
DB_DATABASE=$db timeout "${T_LIMIT:-1500}" php vendor/bin/phpunit --no-progress --colors=never "$@" > /tmp/premier-v4/t-$db.log 2>&1
code=$?
python3 - "$db" <<'PY'
import re,sys
t=open('/tmp/premier-v4/t-%s.log'%sys.argv[1],encoding='utf-8',errors='replace').read()
i=[m.start() for m in re.finditer(r'(?m)^There (was|were) \d+ (failure|error|risky|warning)s?',t)]
if i:
    body=t[i[0]:]
    for block in re.split(r'(?m)^(?=\d+\) )',body)[1:]:
        lines=block.split('\n')
        head=lines[:9]
        trace=[l for l in lines if '/tests/' in l or '/app/' in l][:3]
        print('\n'.join(x[:260] for x in head)); print('   …', *[x.replace('/home/user/premier-dash/backend/','') for x in trace], sep='\n   ')
        print('-'*60)
print('\n'.join(t.strip().split('\n')[-4:]))
PY
exit $code
