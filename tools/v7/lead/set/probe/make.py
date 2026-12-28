# Makes a probe out of the test of the large file: processor time of PHP and of its database process, which a busy machine
# does not change much, the dearest statements, and once each insert explained.
import sys
lines=sys.argv[1] if len(sys.argv)>1 else '30_000'
explain=len(sys.argv)>2
s=open('tests/Feature/Enterprise/Files/ALargeFileTest.php',encoding='utf8').read()
s=s.replace('namespace Tests\\Feature\\Enterprise\\Files;','namespace Tests\\Feature\\Zz;').replace('class ALargeFileTest','class ProbeTest').replace('200_000',lines)
a="        $began = hrtime(true);\n        $import = $this->takeFile($source, $import);\n"
assert s.count(a)==1
s=s.replace(a,"""        $GLOBALS['sql'] = []; $GLOBALS['seen'] = [];
        DB::listen(function ($q) { $k = substr(preg_replace('/\\s+/', ' ', $q->sql), 0, 90); $GLOBALS['sql'][$k] = [($GLOBALS['sql'][$k][0] ?? 0) + 1, ($GLOBALS['sql'][$k][1] ?? 0) + $q->time]; });
"""+("""        DB::beforeExecuting(function ($sql, $bindings, $on) {
            if (! preg_match('/^(insert into (fabric_records|fabric_movements|connect_import_rows)|select r\\.id)/', ltrim($sql), $of) || ($GLOBALS['seen'][$of[1]] = ($GLOBALS['seen'][$of[1]] ?? 0) + 1) !== 40) { return; }
            $pdo = $on->getPdo(); $pdo->exec('savepoint probing');
            $st = $pdo->prepare('explain (analyze, buffers) '.$sql); $st->execute(array_map(fn ($b) => is_bool($b) ? (int) $b : $b, $on->prepareBindings($bindings)));
            fwrite(STDERR, "\\n== {$of[1]}\\n".implode("\\n", array_map(fn ($l) => substr($l, 0, 200), $st->fetchAll(\\PDO::FETCH_COLUMN)))."\\n");
            $pdo->exec('rollback to savepoint probing');
        });
""" if explain else "")+"""        $pid = (int) DB::scalar('select pg_backend_pid()');
        $cpu = fn () => (function () use ($pid) { $r = getrusage(); $f = explode(' ', substr(strrchr(file_get_contents("/proc/{$pid}/stat"), ')'), 2)); return [($r['ru_utime.tv_sec'] + $r['ru_stime.tv_sec']) * 1000 + ($r['ru_utime.tv_usec'] + $r['ru_stime.tv_usec']) / 1000, ((int) $f[11] + (int) $f[12]) * 10]; })();
        $was = $cpu();
"""+a)
b="        self::assertSame([ConnectImport::TAKEN, self::LINES]"
i=s.index(b)
s=s[:i]+"""        $is = $cpu(); uasort($GLOBALS['sql'], fn ($a, $b) => $b[1] <=> $a[1]); $n = array_sum(array_column($GLOBALS['sql'], 0));
        fwrite(STDERR, sprintf("\\ntook %d ms by the clock; processor: php %d ms, database %d ms, together %d ms; %d statements, %d ms\\n", $took, $is[0] - $was[0], $is[1] - $was[1], $is[0] - $was[0] + $is[1] - $was[1], $n, array_sum(array_column($GLOBALS['sql'], 1)))
            .implode("\\n", array_map(fn ($k, $v) => round($v[1])." ms {$v[0]}x {$k}", array_keys(array_slice($GLOBALS['sql'], 0, 16)), array_slice($GLOBALS['sql'], 0, 16)))."\\n");
"""+s[i:]
import os
os.makedirs('tests/Feature/Zz',exist_ok=True)
open('tests/Feature/Zz/ProbeTest.php','w',encoding='utf8').write(s)
