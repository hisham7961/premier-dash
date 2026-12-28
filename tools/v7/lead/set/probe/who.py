import sys,os
v,needle,over=sys.argv[1],sys.argv[2],sys.argv[3]
s=open('tests/Feature/Enterprise/Views/EveryViewKeepsTheContractTest.php',encoding='utf8').read()
s=s.replace('namespace Tests\\Feature\\Enterprise\\Views;','namespace Tests\\Feature\\Zz;').replace('class EveryViewKeepsTheContractTest','class QTest')
a='            [$asked, $began] = [0, microtime(true)];'
assert s.count(a)==1
s=s.replace(a,a+"""
            $GLOBALS['who'] = [];
            isset($GLOBALS['heard']) || ($GLOBALS['heard'] = true) && DB::listen(function ($q) { if (str_contains($q->sql, '%s')) { $GLOBALS['who'][] = implode(' < ', array_slice(array_values(array_map(fn ($f) => basename(str_replace('\\\\', '/', $f['class'])).'::'.$f['function'].':'.($f['line'] ?? ''), array_filter(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), fn ($f) => str_starts_with($f['class'] ?? '', 'App\\\\') && ! str_contains($f['function'], '{closure}') && ! str_contains($f['class'], 'ReadOnce') && ! str_contains($f['class'], 'QuietPostgres')))), 0, 9)); } });
"""%needle)
a='            [$asked, $took] = [count(DB::getQueryLog()), microtime(true) - $began];'
assert s.count(a)==1
s=s.replace(a,"""            if ($key === '%s' && count(DB::getQueryLog()) > %s) { fwrite(STDERR, "\\n== \\n".implode("\\n", $GLOBALS['who'])."\\n\\n"); throw new \\RuntimeException('enough'); }
"""%(v,over)+a)
os.makedirs('tests/Feature/Zz',exist_ok=True)
open('tests/Feature/Zz/QTest.php','w',encoding='utf8').write(s)
