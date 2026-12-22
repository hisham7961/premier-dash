<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Sync\MapperRegistry;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\ReadsTheLegalCode;

/**
 * A controller of the legal centre asks, and answers with what it was told.
 *
 * It is judged by what it reaches for and not by how long it is: most of the length is the shape of an
 * answer in two languages. It lists the centre's own records through models that carry their own scope.
 * What it never does is work out an amount, put a question to the mirrored books, judge a rule or change
 * a record. Each of those has one home in the domain, where a command, a job and the assistant come to
 * the same answer as the screen.
 */
final class LegalControllersAreThinTest extends TestCase
{
    use ReadsTheLegalCode;

    /** @var array<string, string> the controllers that write something down themselves, and why that is no record */
    private const WRITES_ITSELF = [
        'ComplianceReportController' => 'a report somebody keeps under a name, which is a question and holds no answer',
        'CustomReportController' => 'the same, for a report of their own',
        'ClosingDocumentController' => 'takes back a file that arrived and was then refused, which nothing points at',
        'LegalDocumentController' => 'the same',
        'AdviserPortalController' => 'the same, for a file an adviser sent in',
    ];

    #[Test]
    public function no_controller_of_the_centre_does_the_work_of_the_domain(): void
    {
        $found = [];

        foreach (self::controllers() as $name => $code) {
            foreach (self::workOfTheDomain($code) as $what) {
                $found[] = $name.' '.$what;
            }
        }

        self::assertSame([], $found, "Move it into the domain, beside what already answers for it:\n".implode("\n", $found));
    }

    #[Test]
    public function what_a_controller_writes_down_itself_is_named_here(): void
    {
        $writes = array_keys(array_filter(self::controllers(), self::writes(...)));

        self::assertEqualsCanonicalizing(
            array_keys(self::WRITES_ITSELF),
            $writes,
            'A controller changes a record itself, or no longer does and is still named here. A change belongs in the domain, where every caller goes through the same checks and leaves the same trace.',
        );
    }

    /** @return iterable<string, array{string, bool}> */
    public static function work(): iterable
    {
        yield 'an amount worked out with the money type' => ['use App\Domain\Money\Money;', true];
        yield 'an amount worked out by hand' => ['$tax = round($base * 5 / 100, 2);', true];
        yield 'a figure turned into a float' => ['$share = (float) $line->amount;', true];
        yield 'a sum asked of the database' => ['$total = LegalCost::query()->sum("amount");', true];
        yield 'SQL of its own' => ['DB::table("companies")->whereIn("id", $ids)->get();', true];
        yield 'an invoice looked up' => ['$invoice = Invoice::query()->find($id);', true];
        yield 'a company looked up' => ['$company = Company::where("id", $id)->first();', true];
        yield 'a rule judged' => ['$verdict = $version->evaluate($inputs);', true];
        yield 'a rule read apart' => ['RuleExpression::validate($tree);', true];

        yield 'the centre\'s own records, listed' => ['LegalRisk::query()->where("state", "open")->paginate(20);', false];
        yield 'the currencies a form offers' => ['["required", ...Currency::codeRules()];', false];
        yield 'the words a rule is written with' => ['["operators" => RuleExpression::OPERATORS];', false];
        yield 'the mirrored row a route was given' => ['public function show(Product $product): JsonResponse {}', false];
    }

    #[Test]
    #[DataProvider('work')]
    public function each_kind_of_work_is_noticed_and_an_answer_is_not(string $statement, bool $isWork): void
    {
        self::assertSame($isWork, self::workOfTheDomain($statement) !== []);
    }

    #[Test]
    public function a_write_is_told_from_a_request_to_the_domain(): void
    {
        foreach (['$risk->update($values);', '$file?->delete();', 'LegalRisk::query()->create($values);', 'LegalRisk::query()->where("id", 1)->update($values);'] as $write) {
            self::assertTrue(self::writes($write), $write);
        }

        foreach (['[$risk, $problems] = $this->risks->update($risk, $values);', 'LegalRisk::query()->where("id", 1)->first();'] as $request) {
            self::assertFalse(self::writes($request), $request);
        }
    }

    // ------------------------------------------------------------------ the reading

    /** @return list<string> */
    private static function workOfTheDomain(string $code): array
    {
        $kinds = [
            'works out an amount itself' => '/\bApp\\\\Domain\\\\Money\\\\|\bBrick\\\\|\bbc(?:add|sub|mul|div|mod|pow|comp)\(|\b(?:round|number_format|floatval|intdiv)\(|\(float\)|->(?:sum|avg|average)\(/',
            'writes SQL of its own' => '/\bDB::|\bFacades\\\\DB\b/',
            // Which currencies a form may offer is a list of words, wherever they came from.
            'puts a question to the mirrored books' => '/\b(?:'.implode('|', self::mirroredModels()).')::(?!class\b|codes\(|codeRules\()[a-z]\w*/',
            // The words a rule is written with are shown to whoever writes one. Judging it is another thing.
            'judges a rule' => '/->evaluate\(|\bnew RuleEvaluator\b|\bEntityVerdict::|\bRule(?:Evaluator|Expression|Inputs)::(?!class\b|isOrdered\b)[a-z]\w*/',
        ];

        return array_keys(array_filter($kinds, static fn (string $pattern): bool => preg_match($pattern, $code) === 1));
    }

    private static function writes(string $code): bool
    {
        // A record in hand, or one asked for by its class. A service is reached through `$this`.
        return preg_match('/\$(?!this\b)\w+\??->(?:save|saveQuietly|update|delete|forceDelete|forceFill|increment|decrement)\(/', $code) === 1
            || preg_match('/\b[A-Z]\w+::(?:query\(\)[^;]*->)?(?:create|forceCreate|insert|insertGetId|updateOrCreate|firstOrCreate|upsert|update|delete)\(/', $code) === 1;
    }

    /** @return array<string, string> */
    private static function controllers(): array
    {
        $found = [];

        foreach (self::legalCode() as $path => $code) {
            if (preg_match('#^Http/Controllers/Api/V1/Legal/(\w+)\.php$#', $path, $name) === 1) {
                $found[$name[1]] = $code;
            }
        }

        self::assertGreaterThan(90, count($found), 'the controllers were not found, so this is reading nothing');

        return $found;
    }

    /** @return list<string> the models of what Odoo recorded, by their short names */
    private static function mirroredModels(): array
    {
        static $names = null;

        if ($names === null) {
            $tables = array_map(static fn (array $step): string => (new $step['mapper'])->table(), MapperRegistry::steps());
            $names = [];

            foreach (glob(dirname(__DIR__, 2).'/app/Models/*.php') ?: [] as $file) {
                $name = basename($file, '.php');
                $table = (new \ReflectionClass('App\\Models\\'.$name))->getDefaultProperties()['table'] ?? Str::snake(Str::pluralStudly($name));

                if (in_array($table, $tables, true)) {
                    $names[] = $name;
                }
            }

            self::assertCount(count(array_unique($tables)), $names, 'a mirrored table has no model, or two');
        }

        return $names;
    }
}
