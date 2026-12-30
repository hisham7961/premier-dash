#!/bin/bash
# t.sh DB PATHS… : run backend tests against one database, print failures short.
[ $# -ge 2 ] || { echo "t.sh DB PATHS…"; exit 2; }
db=$1; shift
# The worlds everybody's pictures are held against are no place for a test, which begins by emptying its database.
case $db in pd_world*|pd_dcover*|pd_guide|pd_before|pd_design|pd_lead|pd_first|pd_second) echo "$db is a world the pictures need; take another database, as pd_red"; exit 2;; esac
cd "${T_DIR:-/home/user/premier-dash/backend}" || exit 1
case $db in pd_*) bash /tmp/premier-v4/tools/ready.sh $db >/dev/null 2>&1 && set -- "$@" --bootstrap /tmp/premier-v4/tools/ready.php;; esac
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
