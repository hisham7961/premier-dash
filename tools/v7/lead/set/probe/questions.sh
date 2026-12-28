#!/bin/bash
# questions.sh VIEW : what one view asks the database in the contract test, grouped (a copy of the test, removed afterwards)
cd /tmp/premier-v4/wt/int/backend || exit 1
mkdir -p tests/Feature/Zz
python3 - "$1" <<'P'
import sys
v=sys.argv[1]
s=open('tests/Feature/Enterprise/Views/EveryViewKeepsTheContractTest.php',encoding='utf8').read()
s=s.replace('namespace Tests\\Feature\\Enterprise\\Views;','namespace Tests\\Feature\\Zz;').replace('class EveryViewKeepsTheContractTest','class QTest')
a='            [$asked, $took] = [count(DB::getQueryLog()), microtime(true) - $began];'
assert s.count(a)==1
s=s.replace(a,"""            if ($key === '%s' && count(DB::getQueryLog()) > (int) (getenv('OVER') ?: 0)) { $by = []; foreach (DB::getQueryLog() as $q) { $k = substr(preg_replace(['/\\\\s+/', '/\\\\(\\\\?(, \\\\?)+\\\\)/', '/\\\\d+/'], [' ', '(?..)', '9'], $q['query']), 0, 210); $by[$k] = ($by[$k] ?? 0) + 1; } arsort($by); fwrite(STDERR, "\\n== ".array_sum($by)."\\n".implode("\\n", array_map(fn ($k, $n) => $n.'x '.$k, array_keys($by), $by))."\\n"); throw new \\RuntimeException('enough'); }
"""%v+a)
open('tests/Feature/Zz/QTest.php','w',encoding='utf8').write(s)
P
DB_DATABASE=pd_int timeout 560 php vendor/bin/phpunit --no-progress --colors=never --filter two_companies_and_every_day tests/Feature/Zz/QTest.php > /tmp/premier-v4/tmp/q.out 2>&1
rm -f tests/Feature/Zz/QTest.php; rmdir tests/Feature/Zz
sed -n '/^== /,/^$/p' /tmp/premier-v4/tmp/q.out | cut -c1-230
