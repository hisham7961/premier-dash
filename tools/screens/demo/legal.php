<?php

declare(strict_types=1);

/*
 * A synthetic legal world, so the Legal Center's screens can be looked at with real answers behind
 * them rather than captured ones.
 *
 *   cd backend
 *   createdb pd_demo_base                               # the name must start with pd_
 *   export DB_DATABASE=pd_demo_base
 *   php artisan migrate --force && php artisan db:seed --force
 *   php artisan premier:generate-demo && php artisan odoo:sync --mode=initial
 *   createdb -T pd_demo_base pd_demo                    # the mirror is slow to build; copy it
 *   export DB_DATABASE=pd_demo
 *   php ../tools/screens/demo/legal.php > /somewhere/tokens.json
 *   php artisan serve --port=8099 &
 *   SHOT_TOKENS=/somewhere/tokens.json node ../tools/screens/live.mjs '["entities","/legal/entities"]'
 *
 * The workforce alone, over a world that stands without it, takes some minutes instead of all of them: give
 * `DEMO_PART=w_`, and in `DEMO_TOKENS` the file of tokens that world came with.
 *
 * EVERY RULE HERE IS INVENTED. The figures are round on purpose, every title says "example", and
 * the source they cite is an example.gov address. Nothing in this file is the law of any country,
 * and none of it can reach a real database: the script refuses any name that does not start with
 * `pd_`, and refuses production outright.
 *
 * Rules are approved through the same registries a person uses, by two people, because the schema
 * accepts nothing less. A section of the Legal Center adds its own records in `sections/`, one file
 * each, returning a closure that takes the world and extends it.
 *
 * There is one pack for a topic in a place, and it takes no more rules once it is published. Two
 * sections with rules on one topic share its pack: the first leaves it open and does the rest of its
 * work `afterwards`, and the last one closes it.
 */

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\BuildsAnApprovedRule;

$backend = dirname(__DIR__, 3).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// Laravel's own prints what broke and lets the script end with 0, as if nothing had.
restore_exception_handler();

if (app()->isProduction() || ! str_starts_with(DB::connection()->getDatabaseName(), 'pd_')) {
    fwrite(STDERR, "Refused: this writes invented law, and only into a database whose name starts with pd_.\n");
    exit(1);
}

// What is written down once an hour is remembered in the cache. In the shared one, a second world
// built within that hour would lack those entries. And nothing is left in a queue: a worker that reads
// it works for another database. A section carries out itself what it needs done.
config(['cache.default' => 'array', 'queue.default' => 'null']);

final class LegalDemoWorld
{
    use BuildsAnApprovedRule;

    public User $owner;

    /** Holds `legal.view` and `finance.view` and nothing more: what a narrower reader sees. */
    public User $reader;

    public Jurisdiction $kuwait;

    public Jurisdiction $emirates;

    public Jurisdiction $dubai;

    /** @var array<string, LegalEntity> trading, emirates, holding, planned */
    public array $entities = [];

    /** @var list<Closure(): void> what a section does once every section has written its rules */
    public array $afterwards = [];

    /** @var array<string, mixed> tokens of whoever else a page is looked at as, and links that were made */
    public array $tokens = [];

    /** @var array<string, true> the sections that have been run */
    private array $written = [];

    /** Runs a section, once. One that stands on what another writes asks for that one first. */
    public function section(string $name): void
    {
        if (! isset($this->written[$name])) {
            $this->written[$name] = true;
            (require __DIR__.'/sections/'.$name.'.php')($this);
        }
    }

    /** The world as an earlier start left it, for a part that is made on top of it. */
    public function again(): void
    {
        $this->owner = User::query()->where('email', 'owner@example.test')->firstOrFail();
        $this->reader = User::query()->where('email', 'reader@example.test')->firstOrFail();

        foreach (['trading' => 'EXAMPLE-1001', 'emirates' => 'EXAMPLE-2002', 'holding' => 'EXAMPLE-0001', 'planned' => null] as $name => $number) {
            $found = LegalEntity::query()->withoutLegalEntityScope()->where('registration_number', $number);
            $this->entities[$name] = $number === null ? $found->where('name', 'like', 'Cedarline Levant%')->firstOrFail() : $found->firstOrFail();
        }
    }

    public function build(): void
    {
        $this->owner = $this->person('Owner', 'owner@example.test', owner: true);
        $this->reader = $this->person('Reader', 'reader@example.test', [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW]);

        $this->kuwait = $this->place('KW', 'country', 'KW', 'Kuwait', 'الكويت');
        $this->emirates = $this->place('AE', 'country', 'AE', 'United Arab Emirates', 'الإمارات العربية المتحدة');
        $this->dubai = $this->place('AE-DU', 'emirate', 'AE', 'Dubai', 'دبي', $this->emirates);

        [$first, $second] = Company::query()->orderBy('id')->get()->all();

        $this->entities['trading'] = $this->entity([
            'name' => 'Cedarline Medical Supplies Trading Company W.L.L.',
            'name_ar' => 'شركة خط الأرز لتجارة المستلزمات الطبية ذ.م.م',
            'country_code' => 'KW', 'jurisdiction_id' => $this->kuwait->id, 'entity_form' => 'WLL',
            'registration_number' => 'EXAMPLE-1001', 'formation_date' => '2015-03-01',
            'functional_currency' => 'KWD', 'tax_residency_country' => 'KW',
        ], $first);
        $this->entities['emirates'] = $this->entity([
            'name' => 'Cedarline Trading FZ-LLC',
            'name_ar' => 'خط الأرز للتجارة م.م.ح',
            'country_code' => 'AE', 'jurisdiction_id' => $this->dubai->id, 'entity_form' => 'FZ-LLC',
            'registration_number' => 'EXAMPLE-2002', 'formation_date' => '2019-09-15',
            'functional_currency' => 'AED', 'tax_residency_country' => 'AE',
        ], $second);
        $this->entities['holding'] = $this->entity([
            'name' => 'Cedarline Holding Company K.S.C.C.',
            'name_ar' => 'شركة خط الأرز القابضة ش.م.ك.م',
            'country_code' => 'KW', 'jurisdiction_id' => $this->kuwait->id, 'entity_form' => 'KSCC',
            'registration_number' => 'EXAMPLE-0001', 'formation_date' => '2012-01-10',
            'functional_currency' => 'KWD', 'tax_residency_country' => 'KW',
        ]);
        $this->entities['planned'] = $this->entity([
            'kind' => 'planned', 'name' => 'Cedarline Levant (planned)', 'name_ar' => 'خط الأرز بلاد الشام (مخطَّط)',
            'country_code' => 'AE', 'jurisdiction_id' => $this->emirates->id, 'functional_currency' => 'AED',
        ]);

        // An unlinked company is reached by a direct grant or not at all.
        foreach ([$this->reader, $this->second()] as $person) {
            $person->legalEntities()->sync(array_map(static fn (LegalEntity $e): int => (int) $e->id, array_values($this->entities)));
        }

        $trading = $this->entities['trading'];
        $this->fact($trading, LegalFactKey::SHAREHOLDER, ['name' => 'Example Shareholder One', 'percentage' => 60]);
        $this->fact($trading, LegalFactKey::SHAREHOLDER, ['name' => 'Example Shareholder Two', 'percentage' => 25]);
        $this->fact($trading, LegalFactKey::LICENSED_ACTIVITY, ['label' => 'General trading and contracting']);
        $this->fact($this->entities['emirates'], LegalFactKey::LICENSED_ACTIVITY, ['label' => 'Wholesale of medical supplies']);

        $this->rules();

        // Queued in the product; there is no worker behind a demo.
        foreach (['trading', 'emirates', 'holding'] as $name) {
            app(ObligationEngine::class)->evaluateEntity($this->entities[$name]);
        }
    }

    /** One pack per topic and place, each closed by its last rule. */
    private function rules(): void
    {
        foreach ([[$this->emirates, 'AE', 'AED', '150000'], [$this->kuwait, 'KW', 'KWD', '20000']] as [$place, $code, $currency, $limit]) {
            $turnover = ['sold' => [
                'type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_DERIVED, 'unit' => 'currency:'.$currency,
                'period' => 'rolling_12_months', 'derived_key' => DerivedFigure::TAXABLE_TURNOVER,
            ]];

            $this->approvedRule($place, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent'],
                key: 'vat.standard', packCode: $code.'.vat', publish: false);
            $this->approvedRule($place, RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_days' => 30, 'recurs' => 'quarter'],
                key: 'vat.return.due', packCode: $code.'.vat', publish: false);
            $this->approvedRule($place, RuleOutcome::FILING_REQUIREMENT,
                ['form' => 'EXAMPLE-VAT-RETURN', 'frequency' => 'quarter', 'dated_by' => 'vat.return.due', 'tax' => 'vat'],
                key: 'vat.return', packCode: $code.'.vat', publish: false);
            $this->approvedRule($place, RuleOutcome::REGISTRATION_THRESHOLD,
                ['amount' => $limit, 'unit' => 'currency:'.$currency, 'measured_over' => 'rolling_12_months', 'measures' => DerivedFigure::TAXABLE_TURNOVER],
                key: 'vat.registration', packCode: $code.'.vat',
                expression: ['compare' => ['input' => 'sold', 'op' => '>=', 'value' => $limit]], inputs: $turnover);

            $this->approvedRule($place, RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => 'withholding'],
                key: 'withholding.services', packCode: $code.'.withholding', topic: 'withholding_tax');
            $this->approvedRule($place, RuleOutcome::FILING_REQUIREMENT, ['form' => 'EXAMPLE-LICENCE-RENEWAL', 'frequency' => 'year'],
                key: 'licence.renewal', packCode: $code.'.corporate', topic: 'licensing');
        }
    }

    /**
     * An API call as a person, through the whole stack, so a section seeds the way a client writes.
     *
     * @param  array<string, mixed>  $body  an `UploadedFile` in it is sent as a file
     * @return array<string, mixed>
     */
    public function call(User $as, string $method, string $path, array $body = []): array
    {
        $this->forgetTheCallBefore();
        Auth::guard('sanctum')->setUser($as);
        // Unnamed, a request is about one company; this world has two. An adviser is held to one entity, and
        // the strategic center and the one of connections name their company in the address, the workforce its office.
        $path .= $as->isFromOutside() || str_starts_with($path, '/strategy/') || str_starts_with($path, '/workforce/') || str_starts_with($path, '/enterprise/') ? '' : (str_contains($path, '?') ? '&' : '?').'companies='.ScopeSelection::ALL;
        $files = array_filter($body, static fn (mixed $value): bool => $value instanceof UploadedFile);
        $request = Request::create('/api/v1'.$path, $method, array_diff_key($body, $files), files: $files, server: ['HTTP_ACCEPT' => 'application/json']);
        $request->setUserResolver(static fn (): User => $as);
        $response = app()->handle($request);
        $json = json_decode((string) $response->getContent(), true) ?: [];

        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException("{$method} {$path} answered {$response->getStatusCode()}: ".json_encode($json, JSON_UNESCAPED_UNICODE));
        }

        return $json;
    }

    /** What somebody with a link to a data room and no account asks for. The answer to a refusal is an answer. */
    public function callAsGuest(string $link, string $method, string $path = ''): int
    {
        $this->forgetTheCallBefore();

        return app()->handle(Request::create('/api/v1/outside/room'.$path, $method, server: [
            'HTTP_ACCEPT' => 'application/json', 'HTTP_X_ROOM_KEY' => Str::after($link, '#'),
        ]))->getStatusCode();
    }

    private function forgetTheCallBefore(): void
    {
        app()->forgetScopedInstances();

        // A route keeps the controller it built, and that controller keeps the first call's scope.
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $route->flushController();
        }

        Auth::forgetGuards();
    }

    public function token(User $user): string
    {
        return $user->createToken('screens', ['*'], now()->addDays(30))->plainTextToken;
    }

    /** @param  list<string>  $permissions */
    public function person(string $name, string $email, array $permissions = [], bool $owner = false): User
    {
        $role = Role::query()->firstOrCreate(['key' => 'demo_role'], [
            'name' => 'Demo role', 'name_ar' => 'دور تجريبي', 'is_system' => false, 'sort_order' => 900,
        ]);
        /** @var User $user */
        $user = User::query()->create([
            'name' => $name, 'email' => $email, 'password' => Hash::make(bin2hex(random_bytes(12))),
            'role_id' => $role->id, 'locale' => 'ar', 'timezone' => 'Asia/Kuwait', 'is_owner' => $owner,
            'is_active' => true, 'must_change_password' => false,
        ]);
        $user->companies()->sync(Company::query()->pluck('id')->all());

        $user->permissionOverrides()->sync(Permission::query()->whereIn('key', $permissions)->pluck('id')->all());

        return $user->fresh() ?? $user;
    }

    /** @param  array<string, mixed>  $value */
    public function fact(LegalEntity $entity, string $key, array $value, string $from = '2024-01-01'): void
    {
        $this->call($this->owner, 'POST', '/legal/entities/'.$entity->id.'/facts', [
            'fact_key' => $key, 'value' => $value, 'provenance' => LegalFactKey::ASSERTED, 'effective_from' => $from,
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function entity(array $attributes, ?Company $company = null): LegalEntity
    {
        $id = (int) $this->call($this->owner, 'POST', '/legal/entities', $attributes)['data']['id'];

        if ($company !== null) {
            $link = $this->call($this->owner, 'POST', "/legal/entities/{$id}/companies", ['company_id' => $company->id]);
            $this->call($this->owner, 'POST', "/legal/entities/{$id}/companies/{$link['data']['id']}/verify");
        }

        /** @var LegalEntity */
        return LegalEntity::query()->withoutLegalEntityScope()->findOrFail($id);
    }

    private ?User $second = null;

    /** The second person every approval and every confirmed link needs. */
    public function second(): User
    {
        return $this->second ??= $this->person('Second approver', 'second@example.test', array_keys(Permissions::catalogue()));
    }

    private function place(string $code, string $level, string $country, string $name, string $nameAr, ?Jurisdiction $in = null): Jurisdiction
    {
        /** @var Jurisdiction */
        return Jurisdiction::query()->firstOrCreate(['code' => $code], [
            'parent_id' => $in?->id, 'level' => $level, 'country_code' => $country, 'name' => $name,
            'name_ar' => $nameAr, 'timezone' => $country === 'KW' ? 'Asia/Kuwait' : 'Asia/Dubai',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN, 'created_by' => $this->owner->id,
        ]);
    }

    /** What the rule-building trait expects of the test case it was written for. */
    private function seedPermissions(): void {}

    /** @param  list<string>  $permissions */
    private function userWith(array $permissions): User
    {
        static $n = 0;

        return $this->person('Example reviewer '.(++$n), "reviewer{$n}@example.test", $permissions);
    }

    public static function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException($message.': '.json_encode($actual, JSON_UNESCAPED_UNICODE));
        }
    }

    public function scopeTo(User $user): void
    {
        app(CompanyContext::class)->resolve($user);
        app(LegalEntityContext::class)->resolve($user);
    }

    public function today(): string
    {
        return BusinessTime::today()->toDateString();
    }
}

// One process writes in seconds what people write in weeks. This holds for this script alone.
foreach (['api', 'analytics'] as $limiter) {
    RateLimiter::for($limiter, static fn (): Limit => Limit::none());
}

$world = new LegalDemoWorld;
// `w_` makes the workforce alone, over a world that stands.
$part = (string) getenv('DEMO_PART');
$part === '' ? $world->build() : $world->again();

$files = array_unique(array_merge(...array_map(static fn (string $one): array => glob(__DIR__.'/sections/'.$one.'*.php') ?: [], explode(',', $part))));
foreach ($files as $file) {
    // The connected companies stand on what every other section wrote: `../../v7/world/Make.php` makes them over it.
    if ($part !== '' || ! str_starts_with(basename($file), 'e_')) {
        $world->section(basename($file, '.php'));
    }
}

foreach ($world->afterwards as $rest) {
    $rest();
}

$before = is_file((string) getenv('DEMO_TOKENS')) ? json_decode((string) file_get_contents((string) getenv('DEMO_TOKENS')), true, flags: JSON_THROW_ON_ERROR) : [];

echo json_encode([
    ...$before,
    'owner' => $world->token($world->owner),
    'reader' => $world->token($world->reader),
    'entities' => array_map(static fn (LegalEntity $e): int => (int) $e->id, $world->entities),
    ...$world->tokens,
], JSON_PRETTY_PRINT).PHP_EOL;
