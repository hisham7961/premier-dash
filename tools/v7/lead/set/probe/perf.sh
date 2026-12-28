#!/bin/bash
# perf.sh LINES : which functions of PHP and of the database cost the processor while a file is taken
cd ${PROBE_AT:-/tmp/premier-v4/wt/gate}/backend || exit 1
P=$(ls /usr/lib/linux-tools-6.8.0-*/perf | head -1); O=/tmp/premier-v4/tmp/perf.data; rm -f $O
python3 /tmp/claude-0/s/917611822860/scratchpad/probe/make.py "$1" && P=$P O=$O python3 - <<'E'
import os
p='tests/Feature/Zz/ProbeTest.php'
s=open(p,encoding='utf8').read()
a="        $began = hrtime(true);\n        $import = $this->takeFile($source, $import);\n"
assert s.count(a)==1
s=s.replace(a,"        $perf = proc_open(['"+os.environ['P']+"', 'record', '-q', '-e', 'cpu-clock', '-F', '997', '-p', getmypid().','.DB::scalar('select pg_backend_pid()'), '-o', '"+os.environ['O']+"'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes); usleep(700000);\n"+a+"        proc_terminate($perf, SIGINT); while (proc_get_status($perf)['running']) { usleep(50000); }\n")
open(p,'w',encoding='utf8').write(s)
E
php -l tests/Feature/Zz/ProbeTest.php | grep -v "^No syn"
DB_DATABASE=${PROBE_DB:-pd_gate} timeout 560 php vendor/bin/phpunit --no-progress --colors=never tests/Feature/Zz/ProbeTest.php > /tmp/premier-v4/tmp/perf.out 2>&1
rm -f tests/Feature/Zz/ProbeTest.php; rmdir tests/Feature/Zz
grep "^took\|^OK\|^Tests\|rror" /tmp/premier-v4/tmp/perf.out | cut -c1-200
$P report -i $O --stdio --sort comm,dso 2>/dev/null | grep -v "^#\|^$" | head -14
echo ---; $P report -i $O --stdio --sort comm,symbol 2>/dev/null | grep -v "^#\|^$" | head -${2:-70}
