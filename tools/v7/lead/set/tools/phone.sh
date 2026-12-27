#!/bin/bash
# phone.sh NAME MOBILE_DIR [TESTS…] : phone tests, to be started detached; the log grows in S/bg/phone-NAME.log,
# failures and the count land in S/bg/phone-NAME when it is done.
S=/tmp/premier-v4; N=$1; D=$2; shift 2; mkdir -p $S/bg; rm -f $S/bg/phone-$N
cd $D && nice -n ${NICE:--3} timeout ${T_LIMIT:-7200} /opt/flutter/bin/flutter test --no-pub --reporter expanded "$@" > $S/bg/phone-$N.log 2>&1
E=$?
{ grep -A14 "\[E\]" $S/bg/phone-$N.log | cut -c1-300 | head -400; tail -1 $S/bg/phone-$N.log | cut -c1-200; sed -n '/^Failing tests:/,$p' $S/bg/phone-$N.log | cut -c1-300; echo "exit $E $(date +%T)"; } > $S/bg/phone-$N.part
mv $S/bg/phone-$N.part $S/bg/phone-$N
