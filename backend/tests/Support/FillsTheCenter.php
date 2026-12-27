<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Http\Support\SpokenValidator;
use App\Models\LegalEntity;
use App\Models\StrategyDecision;
use App\Models\User;
use App\Providers\Strategy\BoardProvider;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Companies whose every table of the center is filled with the same names, brands, offers and addresses, and
 * the addresses of the center as the router has them.
 *
 * The records of one company get their numbers from the same place on in every table. So a number of an
 * address leads to a record of that company whichever table it is looked up in, and an address added
 * tomorrow, on a table added tomorrow, is walked up to without a word here.
 */
trait FillsTheCenter
{
    use EngagesAnAdviser;
    use StrategyWorld;

    /** More records of one kind than a company is given of any. */
    private const FEW = 3;

    /** Where the numbers of nobody are. */
    private const NEVER = 990_000;

    /** The words, not numbers, in the addresses of an office of the workforce. */
    private const WORDS_OF_AN_OFFICE = ['role' => 'financial_analyst', 'count' => 'work.running', 'skill' => 'profitability', 'template' => 'financial_analyst', 'who' => 'd1', 'advice' => 'aaaaaaaaaaaaaaaaaaaa'];

    /** The words in the addresses of the connected companies, by the beginning of the address where one name means several things. */
    /** A word with the number of a record in it, and what stands before that number. */
    private const NUMBER_IN_A_WORD = ['origin' => 'source:', 'alert' => 'guard.incident-'];

    private const WORDS_OF_WHAT_IS_CONNECTED = [
        'step' => 'system', 'type' => 'order.placed', 'dataset' => 'orders', 'provider' => 'stripe', 'view' => 'integrations.connected', 'figure' => 'store_sales', 'model' => 'commerce', 'key' => '1001',
        'files/kinds/{kind}' => 'shop_orders', 'money/way/{kind}' => 'order', 'door' => 'aNameOfADoorThatNobodyHas0000000',
    ];

    /** @param  int  $from  the numbers of its records begin after this one, in every table */
    private function fill(LegalEntity $company, int $from): void
    {
        foreach (self::tablesOfCompanies() as $table) {
            DB::statement("select setval(pg_get_serial_sequence('{$table}', 'id'), {$from})");
        }

        DB::table('strategy_companies')->where('legal_entity_id', $company->id)->delete();
        StrategyRecords::makeFor($company, $this->owner);

        $decision = (int) DB::table('strategy_decisions')->where('legal_entity_id', $company->id)->min('id');
        // One of them waits for the yes that is asked for below.
        DB::table('strategy_decisions')->where('id', $decision)->update(['state' => StrategyDecision::AWAITING_APPROVAL]);
        $its = ['legal_entity_id' => $company->id, 'scope_kind' => 'legal_entity', 'subject_type' => (new StrategyDecision)->getMorphClass(), 'subject_id' => $decision];
        DB::table('tasks')->insert($its + ['kind' => BoardProvider::WORK, 'title' => 'Invented', 'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('approvals')->insert($its + ['operation' => 'strategy.decision.approve', 'payload' => '{}', 'payload_digest' => str_repeat('a', 64), 'requested_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return list<string> every table with a number of its own whose rows say which company they are of, and those of several */
    private static function tablesOfCompanies(): array
    {
        return array_values(array_filter(
            Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false),
            static fn (string $table): bool => (preg_match('/^(?:strategy|research)_/', $table) === 1 || in_array($table, ['tasks', 'approvals'], true))
                && Schema::hasColumn($table, 'id') && ! in_array(Schema::getColumnType($table, 'id'), ['uuid', 'varchar'], true),
        ));
    }

    /**
     * @param  list<string>|null  $only  the tables to look into, or every one
     * @return array<string, string> what stands in every table about a company, as one word each
     */
    private static function rowsOf(LegalEntity $company, ?array $only = null): array
    {
        static $tables = null;
        $tables ??= array_values(array_filter(
            Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false),
            static fn (string $table): bool => Schema::hasColumn($table, 'legal_entity_id'),
        ));
        $id = (int) $company->id;
        $in = $only === null ? $tables : array_values(array_intersect($tables, $only));

        return $in === [] ? [] : collect(DB::select(implode(' union all ', array_map(static fn (string $table): string => "select '{$table}' as name, "
            ."md5(coalesce(string_agg(t::text, '|' order by t::text), '')) as rows from \"{$table}\" t where legal_entity_id = {$id}", $in))))->pluck('rows', 'name')->sortKeys()->all();
    }

    /** @return list<array{0: string, 1: string, 2: RoutingRoute, 3: list<string>}> verb, address without its beginning, route, and the names of its numbers beside the company */
    private static function addressesOf(string $part, string $center = 'strategy'): array
    {
        $found = [];

        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), "api/v1/{$center}/{$part}")) {
                foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                    $found[] = [$verb, '/'.$route->uri(), $route, array_values(array_diff($route->parameterNames(), ['entity'], array_keys(self::wordsIn($route))))];
                }
            }
        }

        return $found;
    }

    /** @return array<string, string> the words, not numbers, that stand in an address */
    private static function wordsIn(RoutingRoute $route): array
    {
        $words = [];
        $ofAnOffice = str_starts_with($route->uri(), 'api/v1/workforce/');
        $connected = preg_match('#^api/v1/(?:enterprise/(?:companies/\{entity\}/)?|hooks/)(.*)$#', $route->uri(), $at) === 1 ? $at[1] : null;

        foreach ((new \ReflectionMethod(...array_slice([...explode('@', $route->getActionName()), '__invoke'], 0, 2)))->getParameters() as $parameter) {
            if (in_array($parameter->getName(), $route->parameterNames(), true) && (string) $parameter->getType() === 'string') {
                // Where the router names the words it takes, it is the first of them.
                $named = $route->wheres[$parameter->getName()] ?? '';
                $name = $parameter->getName();
                $words[$name] = match (true) {
                    $connected !== null && isset(self::NUMBER_IN_A_WORD[$name]) => null,
                    $connected !== null => self::WORDS_OF_WHAT_IS_CONNECTED[$name] ?? self::WORDS_OF_WHAT_IS_CONNECTED[explode('}', $connected)[0].'}']
                        ?? self::fail($route->uri()." takes a word, {$name}, that no walk knows. Add one that means something."),
                    $ofAnOffice && isset(self::WORDS_OF_AN_OFFICE[$parameter->getName()]) => self::WORDS_OF_AN_OFFICE[$parameter->getName()],
                    preg_match('/^\(?\??:?([a-z_]+)\|/', $named, $first) === 1 => $first[1],
                    default => match ($parameter->getName()) {
                        'guardian' => 'revenue', 'point' => 'quality', 'field' => 'problem', 'model' => 'invented.score', 'kind' => 'selection', 'adapter' => 'model_search',
                        default => self::fail($route->uri().' takes a word, '.$parameter->getName().', that this test does not know. Add one that means something.'),
                    },
                };
            }
        }

        return array_filter($words, is_string(...));
    }

    /** @param  array<string, int|string>  $numbers */
    private static function at(RoutingRoute $route, array $numbers): string
    {
        return '/'.preg_replace_callback('/\{(\w+)\??\}/', static fn (array $in): string => (self::NUMBER_IN_A_WORD[$in[1]] ?? '').($numbers[$in[1]] ?? self::wordsIn($route)[$in[1]]), $route->uri());
    }

    private const GROWS_BY_ITSELF = [
        'api/v1/admin/audit-log' => 'every look adds a line',
        'api/v1/legal/portal/entities/{entity}/activity' => 'a look of the adviser adds a line, and again after some minutes',
    ];

    /**
     * Every page of the application that is not of one center: the search, the inbox, the approvals, the work, the
     * reports, the trail and whatever is added to them.
     *
     * @param  string  $over  which companies are asked about
     * @param  array<string, int>  $numbers  what stands in an address by its name; every other is 200001
     * @return array<string, array{0: int, 1: mixed}>
     */
    private function everyPageBut(string $center, string $over, array $numbers): array
    {
        $answers = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'api/v1/') || str_starts_with($route->uri(), "api/v1/{$center}/") || isset(self::GROWS_BY_ITSELF[$route->uri()])) {
                continue;
            }

            $given = [];

            foreach ($route->parameterNames() as $name) {
                $given[$name] = $numbers[$name] ?? array_values(preg_grep('/^(?:'.($route->wheres[$name] ?? '.+').')$/', ['200001', '2026', '2026-03', 'x', 'json']))[0] ?? null;
            }

            // An address that takes a word nobody here has is held by the tests of its own part.
            if (in_array(null, $given, true)) {
                continue;
            }

            $address = preg_replace_callback('/\{(\w+)\??\}/', static fn (array $in): string => (string) $given[$in[1]], $route->uri());

            foreach (str_contains($route->uri(), 'search') ? ['&q=Invented', '&q=Harbour'] : [''] as $words) {
                $answer = $this->ask('GET', '/'.$address.'?'.$over.'&from=2026-01-01&to=2027-06-30&currency=KWD'.$words);
                $answers[$address.$words] = [$answer->status(), str_contains((string) $answer->headers->get('Content-Type'), 'json') ? $answer->json() : null];
            }
        }

        return $answers;
    }

    /**
     * @param  array<string, array{0: int, 1: mixed}>  $before
     * @param  array<string, array{0: int, 1: mixed}>  $after
     * @return array<string, list<string>> by page, where its answer is another one than before
     */
    private static function movedIn(array $before, array $after): array
    {
        $moved = [];

        foreach ($before as $page => $was) {
            [$was, $is] = [Arr::dot($was), Arr::dot($after[$page] ?? [])];

            foreach ($was + $is as $place => $_) {
                if (($was[$place] ?? null) !== ($is[$place] ?? null) && count($moved[$page] ?? []) < 3) {
                    $moved[$page][] = $place.': '.mb_substr((string) json_encode([$was[$place] ?? null, $is[$place] ?? null], JSON_UNESCAPED_UNICODE), 0, 160);
                }
            }
        }

        return $moved;
    }

    /** Somebody from outside whom the company of two sets of books engaged. */
    private function engaged(): User
    {
        $adviser = $this->adviserFromOutside();
        $this->engage($adviser, $this->twoBooks, ['granted_by' => $this->owner->id]);
        $this->vouchedFor($adviser);

        return $adviser->refresh();
    }

    /** Signed in once, with the password typed just now, for as many questions as there are addresses. */
    private function signIn(User $reader): void
    {
        $plain = $reader->createToken('Test device', ['*'])->plainTextToken;
        PersonalAccessToken::findToken($plain)?->forceFill(['reauth_confirmed_at' => now()->addDay()])->save();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$plain);
    }

    /** @param  array<string, mixed>  $body */
    private function ask(string $verb, string $address, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($verb, $address, $body);
    }

    /**
     * Every page of the center about one company, at the first of its records that opens.
     *
     * @param  int  $from  as it was given to `fill()`
     * @return array<string, array{0: int, 1: string}> what each answers, by its address in the router
     */
    private function answersOf(LegalEntity $company, int $from): array
    {
        $answers = [];

        foreach (self::addressesOf('companies/{entity}/') as [$verb, , $route, $names]) {
            if ($verb !== 'GET') {
                continue;
            }

            foreach (self::fewOf($names, $from) as $numbers) {
                [$answer] = $this->askInFull($verb, self::at($route, $numbers + ['entity' => (int) $company->id]), $from + 1);
                self::assertLessThan(500, $answer->status(), $route->uri().' '.mb_substr((string) $answer->getContent(), 0, 300));
                $answers[$route->uri()] = [$answer->status(), str_contains((string) $answer->headers->get('Content-Type'), 'json') ? (string) $answer->getContent() : ''];

                if ($answer->status() === 200) {
                    break;
                }
            }
        }

        return $answers;
    }

    /**
     * @param  list<string>  $names
     * @return list<array<string, int>> the numbers to try, one after the other. A version is counted from one under its parent.
     */
    private static function fewOf(array $names, int $from): array
    {
        $all = [[]];

        foreach ($names as $name) {
            $all = array_merge(...array_map(static fn (array $one): array => array_map(
                static fn (int $number): array => $one + [$name => $number],
                $name === 'version' ? [1, $from + 1] : range($from + 1, $from + self::FEW),
            ), $all));
        }

        return $all;
    }

    /**
     * Ask, and where something is missing ask again with everything the question may hold, made from its own rules.
     *
     * @return array{0: TestResponse, 1: array<string, mixed>, 2: list<string>} the answer, what was sent, and the names of the numbers that may be sent
     */
    private function askInFull(string $verb, string $address, int $number): array
    {
        $rules = [];
        Validator::resolver(static function (Translator $words, array $data, array $asked, array $messages, array $names) use (&$rules): SpokenValidator {
            $rules = $asked + $rules;

            return new SpokenValidator($words, $data, $asked, $messages, $names);
        });

        $sent = [];
        $answer = $this->asked($verb, $address, $sent);

        // What is missing is put in, and what does not go with the rest is taken out again.
        for ($again = 0, $out = []; $again < 6 && $answer->status() === 422; $again++) {
            $before = $sent;

            foreach (array_keys((array) $answer->json('errors')) as $name) {
                $its = $rules[$name] ?? null;

                if (Arr::has($sent, $name)) {
                    Arr::forget($sent, $name);
                    $out[] = $name;
                } elseif ($its !== null && ! in_array($name, $out, true)) {
                    $value = isset($rules[$name.'.*']) && self::isANumber($rules[$name.'.*']) ? [$number, $number + 1] : self::valueFor($name, is_string($its) ? explode('|', $its) : (array) $its, $number);
                    $value === null || Arr::set($sent, $name, $value);
                }
            }

            if ($sent === $before) {
                break;
            }

            $answer = $this->asked($verb, $address, $sent);
        }

        return [$answer, $sent, array_values(array_filter(array_keys($rules), static fn (string $name): bool => self::isANumber($rules[$name])))];
    }

    /** @param  array<string, mixed>  $sent */
    private function asked(string $verb, string $address, array $sent): TestResponse
    {
        return $verb === 'GET' ? $this->ask($verb, $address.($sent === [] ? '' : (str_contains($address, '?') ? '&' : '?').http_build_query($sent))) : $this->ask($verb, $address, $sent);
    }

    private static function isANumber(mixed $rules): bool
    {
        return array_intersect(array_map(static fn (mixed $one): string => is_string($one) ? $one : '', is_string($rules) ? explode('|', $rules) : (array) $rules), ['integer', 'numeric']) !== [];
    }

    /** @param  list<mixed>  $rules */
    private static function valueFor(string $name, array $rules, int $number): mixed
    {
        $said = [];

        foreach ($rules as $rule) {
            $words = is_string($rule) || $rule instanceof \Stringable ? (string) $rule : '';
            $said[Str::before($words, ':')] = Str::after($words, ':');
        }

        $called = Str::afterLast($name, '.');

        return match (true) {
            isset($said['in']) => trim(explode(',', $said['in'])[0], '"'),
            isset($said['integer']) && ! isset($said['max']) && preg_match('/version|revision|page|^for$/', $called) !== 1 => $number,
            isset($said['integer']), isset($said['numeric']), isset($said['decimal']) => max(1, (int) ($said['min'] ?? 1)),
            isset($said['boolean']) => true,
            isset($said['date_format']) => (new \DateTimeImmutable('2027-03-31'))->format($said['date_format']),
            isset($said['date']) => '2027-03-31',
            isset($said['array']) => [],
            $called === 'country' => 'KW',
            str_contains($called, 'currency') => 'KWD',
            $called === 'language' => 'en',
            $called === 'figure' => self::WORDS_OF_WHAT_IS_CONNECTED['figure'],
            in_array($called, ['address', 'url', 'link', 'page'], true) => 'https://quay.example.test/more',
            preg_match('/amount|value|price|expected|low|high|money|baseline|target|cost/', $called) === 1 => '1',
            isset($said['url']) => 'https://quay.example.test/',
            isset($said['size']) => str_repeat('A', (int) $said['size']),
            isset($said['string']) => mb_substr('Invented words of somebody', 0, (int) ($said['max'] ?? 60)),
            default => null,
        };
    }
}
