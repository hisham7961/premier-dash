<?php
// take.php < JOBS.json : asks the server for papers and reports as its owner (AS=number for another), each inside a transaction that is taken back, and writes the files into the folder OUT.
//   TREE=/tmp/premier-v4/wt/dp0 OUT=/tmp/papers CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync php take.php < jobs.json        one order is [locale, name of the file, address under /api/v1, body]
// A tax working comes as a zip: its reading-copy.pdf is the paper. `each.sh JOBS.json OUT` asks one by one, so that a fault of one leaves the others, and says how many pages each has.
chdir((getenv('TREE') ?: '/tmp/premier-v4/wt/dp0').'/backend'); require 'vendor/autoload.php';
$app = require 'bootstrap/app.php'; $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$jobs = json_decode(stream_get_contents(STDIN), true); $out = getenv('OUT');
foreach ($jobs as [$locale, $name, $path, $body]) {
    DB::beginTransaction();
    try { DB::table('legal_guardrail_policy_versions')->where('state', 'live')->update(['state' => 'superseded', 'in_force_until' => now()]); } catch (Throwable $e) { echo 'policy: ', substr($e->getMessage(), 0, 200), "\n"; DB::rollBack(); DB::beginTransaction(); }
    $user = App\Models\User::findOrFail((int) (getenv('AS') ?: 1)); $app['auth']->forgetGuards(); $app['auth']->guard('sanctum')->setUser($user); $app['auth']->shouldUse('sanctum');
    $ask = function (string $method, string $path, array $body = []) use ($kernel, $locale) {
        $r = Illuminate\Http\Request::create('/api/v1/'.$path, $method, [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => $locale, 'HTTP_X_LOCALE' => $locale], json_encode($body)); return $kernel->handle($r); };
    if (isset($body['make'])) { $ids = []; foreach ($body['make'] as $one) { $m = $ask('POST', 'analytics/what-if/scenarios?range=custom&start=2026-09-01&end=2026-12-31', $one); $ids[] = json_decode($m->getContent(), true)['data']['id'] ?? exit($m->getContent()); } unset($body['make']); $body['ids'] = $ids; }
    $a = $ask('POST', $path, $body); $said = json_decode($a->getContent(), true);
    if ($a->getStatusCode() >= 300) { echo $name, ' ', $a->getStatusCode(), ' ', substr($a->getContent(), 0, 1500), "\n"; DB::rollBack(); continue; }
    if (str_contains($path, 'legal/filings')) { $d = $ask('GET', 'legal/filings/documents/'.$said['data']['id'].'/download'); if ($d->getStatusCode()>=300) { echo $name,' dl ',$d->getStatusCode(),' ',substr((string)$d->getContent(),0,200),"\n"; DB::rollBack(); continue; } ob_start(); $d->sendContent(); $bytes = ob_get_clean(); $ext = $body['format']; } elseif (str_contains($path, 'closing/periods')) { $at = $said['data']; $d = $ask('GET', 'legal/closing/packages/'.$at['id'].'/download'); ob_start(); $d->sendContent(); $bytes = ob_get_clean(); $ext = 'zip'; }
    else { $e = App\Models\ReportExport::query()->latest('id')->first(); $bytes = $e->file()?->contents(); $ext = $e->format; if ($bytes === null) { echo $name, ' no file: ', $e->status, ' ', $e->error ?? '', "\n"; DB::rollBack(); continue; } Illuminate\Support\Facades\Storage::disk(App\Models\ReportExport::disk())->delete($e->file_path); }
    file_put_contents("$out/$name.$ext", $bytes); echo $name, '.', $ext, ' ', strlen($bytes), "\n";
    DB::rollBack();
}
