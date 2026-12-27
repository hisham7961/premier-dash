#!/bin/bash
# bg.sh NAME COPY PATHS… : run server tests from a test copy, detached; the short result lands in S/bg/NAME.
S=/tmp/premier-v4; N=$1; C=$2; shift 2; mkdir -p $S/bg
{ T_DIR=$S/wt/$C/backend T_LIMIT=${T_LIMIT:-7200} $S/tools/t.sh pd_$C "$@"; echo "exit $? $(date +%T)"; } > $S/bg/$N.part 2>&1
cp $S/t-pd_$C.log $S/bg/$N.log; mv $S/bg/$N.part $S/bg/$N
