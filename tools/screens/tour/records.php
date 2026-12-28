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
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;

$backend = (getenv('TOUR_TREE') ?: dirname(__DIR__, 3)).'/backend';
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

/*
 * What the AI Workforce Center has a page for is asked of its own lists, as this person and office by office: who may
 * open what is decided there, and by nobody else. An answer of another kind than a list means that it is not theirs.
 */
$asks = static function (string $path) use ($reader): array {
    $asked = Request::create('/api/v1/workforce/'.$path, server: ['HTTP_ACCEPT' => 'application/json']);
    $asked->setUserResolver(static fn (): User => $reader);
    Auth::guard('sanctum')->setUser($reader);
    $answer = app()->handle($asked);
    $said = $answer->getStatusCode() === 200 ? json_decode((string) $answer->getContent(), true) : null;

    return is_array($said) ? $said : [];
};
/** The coded words an answer says about one thing, a few levels down. */
$words = static function (array $row, string $of = '') use (&$words): array {
    $all = [];
    foreach ($row as $name => $value) {
        $all = [...$all, ...match (true) {
            $value === null, $value === '', $value === [], $value === false => [],
            is_array($value) => array_is_list($value) || substr_count($of, '.') > 1 ? ["{$of}{$name}"] : $words($value, "{$of}{$name}."),
            is_string($value) && preg_match('/^[a-z][a-z_]{1,40}$/', $value) === 1 => ["{$of}{$name}={$value}"],
            default => ["{$of}{$name}"],
        }];
    }

    return $all;
};
$lists = [
    'employees' => ['WorkforceDeployment', ['employees/{id}', 'employees/{id}/look', 'performance/{id}', 'academy/employees/{id}']],
    'people' => ['WorkforcePerson', ['people/{id}']],
    'orders?per_page=50' => ['WorkforceOrder', ['work/{id}']],
    'results?per_page=50' => ['WorkforceDeliverable', ['results/{id}']],
    'projects?per_page=50' => ['WorkforceProject', ['projects/{id}']],
    'quality/reviews?per_page=50' => ['WorkforceReview', ['quality/reviews/{id}']],
    'approvals?per_page=50' => ['Approval', ['approvals/{id}']],
    'knowledge?per_page=50' => ['WorkforceKnowledge', ['memory/{id}']],
    'messages?box=all&per_page=50' => ['WorkforceMessage', ['messages/{id}']],
    'meetings?per_page=50' => ['WorkforceMeeting', ['meetings/{id}']],
    'schedules' => ['WorkforceSchedule', ['schedules/{id}']],
    'academy/trials?per_page=50' => ['WorkforceTrial', ['academy/trials/{id}']],
    'academy/materials?per_page=50' => ['WorkforceMaterial', ['academy/materials/{id}']],
    'academy/lessons?per_page=50' => ['WorkforceLesson', ['lessons/{id}']],
    'studio/templates' => ['WorkforceTemplate', ['studio/templates/{id}']],
    'studio' => ['WorkforceDeploymentVersion', ['studio/versions/{id}', 'studio/versions/{id}/preview', 'studio/versions/{id}/compare']],
];

foreach (array_filter(array_column($asks('center/offices')['data']['offices'] ?? [], 'id')) as $office) {
    $found[] = ['path' => '/workforce?office='.$office, 'is' => 'WorkforceOffice', 'id' => $office, 'entity' => null, 'office' => $office, 'shows' => []];

    foreach ($lists as $list => [$is, $pages]) {
        $said = $asks("offices/{$office}/{$list}")['data'] ?? [];
        // Some say more than a list. What is in it lies under a word of its own, and in the studio by how far it is.
        $rows = array_is_list($said) ? $said : ($said['people'] ?? array_merge(...array_column($said['stages'] ?? [], 'versions')));

        foreach ($rows as $row) {
            // What is decided in another center has its page there.
            $row['id'] = $row['person']['id'] ?? $row['id'] ?? null; // a colleague has the page of the person
            if ($row['id'] === null || (isset($row['to']) && is_string($row['to']) && ! str_starts_with($row['to'], '/workforce/'))) {
                continue;
            }

            foreach ($pages as $page) {
                $found[] = [
                    'path' => '/workforce/'.str_replace('{id}', (string) $row['id'], $page).'?office='.$office, 'is' => $is, 'id' => $row['id'], 'entity' => null, 'office' => $office, 'shows' => $words($row),
                ];
            }
        }
    }
}

echo json_encode($found, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
