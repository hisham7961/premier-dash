#!/bin/bash
# suite.sh COPY [PARTS] [AT_ONCE] [ONLY…] — the whole server suite from a test copy (see snap.sh), in the
# parts tests/shard.php deals out, each with an empty database of its own. Start it detached.
# Every part leaves $S/bg/suite-N (failures, short) and $S/bg/suite-N.log; the sum lands in $S/bg/suite when all are over.
S=/tmp/premier-v4; C=$1; P=${2:-8}; A=${3:-4}; shift 3 2>/dev/null; T=$S/wt/$C/backend; mkdir -p $S/bg
rm -f $S/bg/suite; [ $# -gt 0 ] || set -- $(seq 1 $P)
one() {
  n=$1; db=pd_part$n; rm -f $S/bg/suite-$n
  psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists $db with (force)" -c "create database $db owner premier" 2>/dev/null
  cd $T; php tests/shard.php $n/$P > $S/bg/suite-$n.files
  t0=$(date +%s)
  T_DIR=$T T_LIMIT=5400 $S/tools/t.sh $db $(cat $S/bg/suite-$n.files) > $S/bg/suite-$n.part 2>&1; e=$?
  cp $S/t-$db.log $S/bg/suite-$n.log; echo "part $n: exit $e, $(( $(date +%s) - t0 )) s, $(wc -l < $S/bg/suite-$n.files) files" >> $S/bg/suite-$n.part
  mv $S/bg/suite-$n.part $S/bg/suite-$n
}
export -f one; export S P T
printf '%s\n' "$@" | xargs -P $A -I{} bash -c 'one {}'
{ for n in "$@"; do tail -4 $S/bg/suite-$n | tr '\n' ' '; echo; done; date -u +%T; } > $S/bg/suite.part; mv $S/bg/suite.part $S/bg/suite
