<?php

declare(strict_types=1);

/*
 * The records of the demonstration world that have a page, as one of its people may read them:
 *
 *   DB_DATABASE=pd_demo php tools/screens/tour/records.php /somewhere/tokens.json owner
 *
 * Which record has which page is asked of `RecordPage`, where the server keeps it for the links it
 * sends, so a kind of record that is given a page is found here without a word being added. Each comes
 * with the coded words of its row, by which `pages.mjs` chooses those that differ most from each other.
 *
 * It only reads, and only a database whose name starts with `pd_`.
 */

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\RecordPage;
use App\Models\Company;
use App\Models\LegalEntity;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;

$backend = dirname(__DIR__, 3).'/backend';
require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (app()->isProduction() || ! str_starts_with(DB::connection()->getDatabaseName(), 'pd_')) {
    fwrite(STDERR, "Refused: this looks at demonstration databases, whose names start with pd_.\n");
    exit(2);
}

[, $file, $who] = $argv + [2 => 'owner'];
$token = json_decode((string) file_get_contents($file), true)[$who] ?? null;
$reader = is_string($token) ? PersonalAccessToken::findToken($token)?->tokenable : null;

if ($reader === null) {
    fwrite(STDERR, "The file of tokens has nobody called {$who} who is signed in to this database.\n");
    exit(2);
}

app(CompanyContext::class)->resolve($reader);
app(LegalEntityContext::class)->resolveAll($reader);
// A page is named from what its record belongs to, one row at a time.
Model::preventLazyLoading(false);

// What is kept of a company's books opens on the entity whose books they are.
$whose = [];
foreach (Company::query()->get() as $book) {
    $entity = EntityBooks::entityOf($book);
    $whose[$book->id] = $entity instanceof LegalEntity ? (int) $entity->id : null;
}
$at = static function (Model $record) use ($whose): ?int {
    $row = $record->getAttributes();

    return is_numeric($row['legal_entity_id'] ?? null) ? (int) $row['legal_entity_id'] : ($whose[$row['company_id'] ?? 0] ?? null);
};
$found = [];

foreach (glob($backend.'/app/Models/*.php') ?: [] as $path) {
    $class = 'App\\Models\\'.basename($path, '.php');

    if (! is_subclass_of($class, Model::class) || (new ReflectionClass($class))->isAbstract()) {
        continue;
    }

    $model = new $class;

    if ($model->getKeyName() === null || ! Schema::hasTable($model->getTable())) {
        continue;
    }

    foreach ($class::query()->orderByDesc($model->getKeyName())->limit(400)->get() as $record) {
        try {
            $page = RecordPage::of(RecordPage::about($record), $at($record));
        } catch (Throwable) {
            continue; // It is read on the page of something this reader may not see.
        }

        if ($page === null) {
            continue;
        }

        $shows = [];
        foreach ($record->getAttributes() as $name => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $shows[] = is_string($value) && preg_match('/^[a-z][a-z_]{1,40}$/', $value) === 1 ? "{$name}={$value}" : $name;
        }

        $found[] = ['path' => $page, 'is' => class_basename($class), 'id' => $record->getKey(), 'entity' => $at($record), 'shows' => $shows];
    }
}

echo json_encode($found, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
