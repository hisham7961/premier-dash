G=/tmp/premier-v4/tmp/shots/mn1/give; mkdir -p $G; cd $(dirname $0)
all=""
one(){ node give.mjs "$1" "$2" $G/$3.json >/dev/null 2>$G/err || { echo "$3 failed"; tail -2 $G/err; }; all="$all,$4=$G/$3.json"; }
P=${PRE:-/enterprise/companies/1}
one imp-approval $P/improvements/2 i-approval /improvements/2
one imp-verify $P/improvements/5 i-verify /improvements/5
one imp-verified $P/improvements/6 i-verified /improvements/6
one imp-lost $P/improvements/7 i-lost /improvements/7
one imp-dropped $P/improvements/8 i-dropped /improvements/8
one leak-open $P/leaks/9 l-open /leaks/9
one leak-followed $P/leaks/8 l-followed /leaks/8
one leak-grace $P/leaks/7 l-grace /leaks/7
one leak-settled $P/leaks/6 l-settled /leaks/6
one price-many $P/price-rules p-many /price-rules
one kp:tried $P/continuity/plans/4 k-tried /plans/4
one kp:failed $P/continuity/plans/5 k-failed /plans/5
one kp:draft $P/continuity/plans/2 k-draft /plans/2
# the procedures: on their numbers here, and on the numbers of nobody (80 on), where the state is another
for its in 1:flow 2:due 4:flowdraft 5:kept 6:rule 8:paper 9:long 10:withheld 11:none 12:then 13:waits 14:read; do
  one pc:${its#*:} $P/procedures/1 pc-${its#*:} /procedures/${its%%:*}
done
echo "${all#,}"
