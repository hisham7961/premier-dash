<?php
// How long each address takes for somebody of the invented world. TOK file, WHO, ASKS: addresses with a blank between, ROUNDS, SLOW ms of a statement to print.
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
$t = json_decode(file_get_contents(getenv('TOK')), true);
$kernel = app(Illuminate\Contracts\Http\Kernel::class);
$asked = [];
DB::listen(function ($q) use (&$asked) { $asked[] = [$q->time, $q->sql, $q->bindings]; });
$slow = (float) (getenv('SLOW') ?: 0);
foreach (explode(' ', getenv('ASKS')) as $ask) {
    $took = [];
    for ($i = 0; $i < (int) (getenv('ROUNDS') ?: 2); $i++) {
        app()->forgetScopedInstances();
        app('auth')->forgetGuards();
        $asked = [];
        $r = Request::create('/api/v1'.$ask, 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$t[getenv('WHO') ?: 'enterprise_chief'], 'HTTP_ACCEPT' => 'application/json']);
        $began = hrtime(true);
        $a = $kernel->handle($r);
        $took[] = (hrtime(true) - $began) / 1e6;
        $kernel->terminate($r, $a);
    }
    printf("%s %6.0f ms (first %5.0f), %3d questions %6.0f ms, %7d signs  %s\n", $a->getStatusCode(), end($took), $took[0], count($asked), array_sum(array_column($asked, 0)), strlen($a->getContent()), $ask);
    if (getenv('SAY')) { echo substr($a->getContent(), 0, (int) getenv('SAY')), "\n"; }
    if ($slow > 0) {
        usort($asked, fn ($x, $y) => $y[0] <=> $x[0]);
        foreach (array_slice($asked, 0, 6) as [$ms, $sql, $with]) { if ($ms >= $slow) { printf("    %5.0f ms %s\n", $ms, substr(preg_replace('/\s+/', ' ', $sql), 0, (int) (getenv('SQL') ?: 260))); } }
    }
}
