#!/bin/bash
# counts.sh: how many questions each view asks in the contract test when nothing is kept, most first (a copy of the test, removed afterwards)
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
open('tests/Feature/Zz/CountsTest.php','w',encoding='utf8').write(s)
P
DB_DATABASE=${PROBE_DB:-pd_int} timeout 560 php vendor/bin/phpunit --no-progress --colors=never --filter two_companies_and_every_day tests/Feature/Zz/CountsTest.php > /tmp/premier-v4/tmp/counts.out 2>&1
rm -f tests/Feature/Zz/CountsTest.php; rmdir tests/Feature/Zz
grep "^#" /tmp/premier-v4/tmp/counts.out | sort -r
