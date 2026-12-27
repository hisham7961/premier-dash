#!/bin/bash
# reds.sh LISTFILE PARTS : the classes of a list over wt/gate, in parts, each on a copy of pd_int; prints failures short.
S=/tmp/premier-v4; L=$1; P=${2:-2}; O=$(mktemp -d $S/tmp/reds.XXXX)
tr ' ' '\n' < $L | grep -v '^$' | while read f; do [ -f $S/wt/gate/backend/$f ] && echo $f || echo "gone: $f" >&2; done > $O/files
split -n r/$P -d $O/files $O/part
for p in $O/part*; do n=$(basename $p); d=pd_reds_$n
  psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists $d with (force)" -c "create database $d template pd_int owner premier" 2>/dev/null
  ( TEST_TOKEN=reds$n T_DIR=$S/wt/gate/backend T_LIMIT=${T_LIMIT:-1500} TEST_SCHEMA_KEPT=1 bash $S/tools/t.sh $d $(cat $p) > $O/out$n 2>&1; psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists $d with (force)" ) &
done; wait
for p in $O/part*; do echo "== $(basename $p)"; tail -c 9000 $O/out$(basename $p); done
