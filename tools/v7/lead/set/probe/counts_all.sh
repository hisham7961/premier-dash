#!/bin/bash
# counts_all.sh: as counts.sh, for a reader who holds every right there is
cd ${PROBE_AT:-/tmp/premier-v4/wt/int}/backend || exit 1
mkdir -p tests/Feature/Zz
python3 - <<'P'
s=open('tests/Feature/Enterprise/Views/EveryViewKeepsTheContractTest.php',encoding='utf8').read()
s=s.replace('namespace Tests\\Feature\\Enterprise\\Views;','namespace Tests\\Feature\\Zz;').replace('class EveryViewKeepsTheContractTest','class CountsTest')
a='            [$asked, $took] = [count(DB::getQueryLog()), microtime(true) - $began];'
assert s.count(a)==1
s=s.replace(a,a+"""
            fwrite(STDERR, "\\n#".str_pad((string) $asked, 4, ' ', STR_PAD_LEFT).' '.number_format($took * 1000).' ms '.$key); $asked = 0;
""")
s=s.replace('QUESTIONS = 90','QUESTIONS = 900').replace('SECONDS = 3.0','SECONDS = 30.0')
b="array_unique([...$needed, "
assert s.count(b)==1
s=s.replace(b,"array_unique([...array_diff(P::all(), [P::STRATEGY_VIEW, P::REPORTS_VIEW_COMBINED]), ...$needed, ")
open('tests/Feature/Zz/CountsTest.php','w',encoding='utf8').write(s)
P
DB_DATABASE=${PROBE_DB:-pd_int} timeout 560 php vendor/bin/phpunit --no-progress --colors=never --filter two_companies_and_every_day tests/Feature/Zz/CountsTest.php > /tmp/premier-v4/tmp/counts.out 2>&1
rm -f tests/Feature/Zz/CountsTest.php; rmdir tests/Feature/Zz
grep "^#" /tmp/premier-v4/tmp/counts.out | sort -r
grep -E "^OK|^Tests|^[0-9]+\) |Error" /tmp/premier-v4/tmp/counts.out | cut -c1-300 | head -5
