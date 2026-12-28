#!/bin/bash
# twice.sh VIEW [LEAST]: who asks each question a view asks LEAST times or more (a copy of the contract test, removed afterwards)
cd ${PROBE_AT:-/tmp/premier-v4/wt/int}/backend || exit 1
mkdir -p tests/Feature/Zz
python3 - "$1" "${2:-2}" <<'P'
import sys,os
v,least=sys.argv[1],sys.argv[2]
s=open('tests/Feature/Enterprise/Views/EveryViewKeepsTheContractTest.php',encoding='utf8').read()
s=s.replace('namespace Tests\\Feature\\Enterprise\\Views;','namespace Tests\\Feature\\Zz;').replace('class EveryViewKeepsTheContractTest','class TwiceTest')
s=s.replace('QUESTIONS = 90;','QUESTIONS = 900;')
a='            [$asked, $began] = [0, microtime(true)];'
assert s.count(a)==1
s=s.replace(a,a+"""
            $GLOBALS['who'] = []; $GLOBALS['of'] = $key;
            isset($GLOBALS['heard']) || ($GLOBALS['heard'] = true) && DB::listen(function ($q) { if (($GLOBALS['of'] ?? '') !== '%s') { return; } $k = substr(preg_replace(['/\\\\s+/', '/\\\\(\\\\?(, \\\\?)+\\\\)/', '/\\\\d+/'], [' ', '(?..)', '9'], $q->sql), 0, 170);
                $GLOBALS['who'][$k][] = json_encode(array_slice($q->bindings, 0, 4), JSON_UNESCAPED_UNICODE).'  '.implode(' < ', array_slice(array_values(array_map(fn ($f) => basename(str_replace('\\\\', '/', $f['class'])).'::'.$f['function'].':'.($f['line'] ?? ''), array_filter(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), fn ($f) => str_starts_with($f['class'] ?? '', 'App\\\\') && ! str_contains($f['function'], '{closure') && ! str_contains($f['class'], 'ReadOnce') && ! str_contains($f['class'], 'QuietPostgres')))), 0, 6)); });
"""%v)
a='            [$asked, $took] = [count(DB::getQueryLog()), microtime(true) - $began];'
assert s.count(a)==1
s=s.replace(a,"""            if ($key === '%s') { fwrite(STDERR, "\\n== ".array_sum(array_map('count', $GLOBALS['who']))."\\n"); foreach ($GLOBALS['who'] as $k => $by) { if (count($by) >= %s) { fwrite(STDERR, count($by).'x '.$k."\\n    ".implode("\\n    ", $by)."\\n"); } } fwrite(STDERR, "\\n"); throw new \\RuntimeException('enough'); }
"""%(v,least)+a)
open('tests/Feature/Zz/TwiceTest.php','w',encoding='utf8').write(s)
P
php -l tests/Feature/Zz/TwiceTest.php | grep -v "^No syntax"
DB_DATABASE=${PROBE_DB:-pd_int} timeout 560 php vendor/bin/phpunit --no-progress --colors=never --filter two_companies_and_every_day tests/Feature/Zz/TwiceTest.php > /tmp/premier-v4/tmp/twice.out 2>&1
rm -f tests/Feature/Zz/TwiceTest.php; rmdir tests/Feature/Zz
sed -n '/^== /,/^$/p' /tmp/premier-v4/tmp/twice.out
