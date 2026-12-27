#!/bin/bash
# split.sh TREE PARTS PATHS… : backend tests of a tree (wt/TREE) in PARTS that run beside each other, each on a copy of the
# migrated database pd_TREE and with made-up files of its own (TEST_TOKEN). Prints failures and one line for each part. T_LIMIT is the limit of a part in seconds.
S=/tmp/premier-v4; TREE=$1; P=$2; shift 2; W=$S/wt/$TREE/backend; O=$(mktemp -d $S/tmp/split.XXXX); cd $W || exit 1
for p in "$@"; do [ -d "$p" ] && find "$p" -name '*Test.php' || echo "$p"; done | sort -u > $O/files
python3 - $O $P <<'PY'
import sys,os,json
o,p=sys.argv[1],int(sys.argv[2]); known={}
try: known=json.load(open('/tmp/premier-v4/tmp/split-times.json'))
except Exception: pass
f=[x.strip() for x in open(o+'/files') if x.strip()]; parts=[[0,[]] for _ in range(p)]
for x in sorted(f,key=lambda x:-known.get(x,os.path.getsize(x)/4000)):
    q=min(parts,key=lambda q:q[0]); q[0]+=known.get(x,os.path.getsize(x)/4000); q[1].append(x)
for i,q in enumerate(parts): open(f'{o}/part{i+1}','w').write(' '.join(q[1]))
PY
for n in $(seq 1 $P); do
  [ -s $O/part$n ] || continue
  psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists pd_${TREE}_$n with (force)" -c "create database pd_${TREE}_$n template pd_$TREE owner premier" 2>/dev/null
  ( export TEST_TOKEN=$TREE$n; T_DIR=$W T_LIMIT=${T_LIMIT:-560} TEST_SCHEMA_KEPT=1 bash $S/tools/t.sh pd_${TREE}_$n --log-junit $O/junit$n.xml $(cat $O/part$n) > $O/out$n 2>&1; psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists pd_${TREE}_$n with (force)" ) &
done
wait
python3 - $O <<'PY'
import sys,glob,json,re,xml.etree.ElementTree as E
o=sys.argv[1]; k='/tmp/premier-v4/tmp/split-times.json'
try: known=json.load(open(k))
except Exception: known={}
for j in glob.glob(o+'/junit*.xml'):
    try:
        for s in E.parse(j).iter('testsuite'):
            f=s.get('file')
            if f and f.endswith('Test.php'): known[re.sub(r'^.*/backend/','',f)]=max(float(s.get('time',0)),0.1)
    except Exception: pass
json.dump(known,open(k,'w'))
PY
for n in $(seq 1 $P); do [ -f $O/out$n ] && { echo "== part $n"; tail -c 6000 $O/out$n; }; done
