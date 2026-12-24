<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Models\Currency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * MCC-10 — a reporting currency was checked for its shape and never for its existence.
 *
 * Eight request classes accepted any three letters. `ZZZ` passed every one of them, and the
 * answer came back *labelled* `ZZZ`: no money figure was wrong, because no exchange rate exists
 * for an invented code and every metric answered `missing_exchange_rate`, but
 * `CurrencyPrecision::for('ZZZ')` falls back to two decimals, so a dinar figure inside such an
 * answer would have rendered to two places instead of three. A label the server invented is a
 * figure the reader cannot check, which is the whole of why this is a defect and not a nicety.
 *
 * Two things are tested, because each misses what the other catches: the behaviour on the
 * endpoint the finding names, and the rule's presence everywhere, so the next endpoint to take
 * a currency cannot quietly go back to checking the shape alone.
 */
final class CurrencyMembershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        $this->seedCompanies();
    }

    #[Test]
    public function a_currency_this_installation_has_never_synchronised_is_refused(): void
    {
        Sanctum::actingAs($this->userWithEverything());

        foreach (['ZZZ', 'QQQ', 'XYZ'] as $invented) {
            $this->getJson('/api/v1/analytics/query?'.http_build_query([
                'metrics' => ['revenue'],
                'range' => 'last_30_days',
                'currency' => $invented,
            ]))->assertStatus(422)->assertJsonValidationErrors('currency');
        }
    }

    #[Test]
    public function the_refusal_says_what_is_wrong_with_it(): void
    {
        Sanctum::actingAs($this->userWithEverything());

        $response = $this->getJson('/api/v1/analytics/query?'.http_build_query([
            'metrics' => ['revenue'],
            'range' => 'last_30_days',
            'currency' => 'ZZZ',
        ]))->assertStatus(422);

        // Not "the currency field is invalid", which sends a reader looking for a typo in a code
        // that is spelled exactly as they meant it.
        self::assertStringContainsString(
            'synchronised',
            (string) $response->json('errors.currency.0'),
        );
    }

    #[Test]
    public function a_currency_it_has_is_answered(): void
    {
        Sanctum::actingAs($this->userWithEverything());

        $this->getJson('/api/v1/analytics/query?'.http_build_query([
            'metrics' => ['revenue'],
            'range' => 'last_30_days',
            'currency' => 'AED',
        ]))->assertOk();
    }

    #[Test]
    public function a_lower_case_code_is_still_a_working_request(): void
    {
        // `AnalyticsRequest::context()` upper-cases the value after validation, so `?currency=kwd`
        // has always worked. A membership rule that folded no case would have turned this fix
        // into a regression for anyone whose link happened to be lower case.
        Sanctum::actingAs($this->userWithEverything());

        $this->getJson('/api/v1/analytics/query?'.http_build_query([
            'metrics' => ['revenue'],
            'range' => 'last_30_days',
            'currency' => 'kwd',
        ]))->assertOk();

        $this->getJson('/api/v1/analytics/query?'.http_build_query([
            'metrics' => ['revenue'],
            'range' => 'last_30_days',
            'currency' => 'Kwd',
        ]))->assertOk();
    }

    #[Test]
    public function the_known_codes_are_the_mirrors_own_table(): void
    {
        self::assertSame(['AED', 'EUR', 'KWD', 'SAR', 'USD'], Currency::codes());

        // A code Odoo does not have is a code no document in this database is denominated in,
        // so the mirror's table is the only list of currencies that means anything here.
        Currency::query()->create([
            'code' => 'GBP',
            'name' => 'GBP',
            'symbol' => '£',
            'decimal_places' => 2,
            'is_active' => true,
        ]);
        cache()->forget('currency_codes');

        self::assertContains('GBP', Currency::codes());
    }

    #[Test]
    public function every_request_that_takes_a_currency_checks_that_it_exists(): void
    {
        // The structural half. The behavioural tests above cover one endpoint; this covers the
        // other seven and anything added after them, because the defect was not in one file —
        // it was the same three-letter rule written out eight times.
        $offenders = [];
        $sources = $this->sources();

        // The one file allowed to write the shape rule is the one that owns it — and it has to
        // keep owning it, or the exemption below would be the hiding place.
        self::assertStringContainsString(
            'public static function codeRules(): array',
            $sources['Models/Currency.php'] ?? '',
        );
        unset($sources['Models/Currency.php']);

        foreach ($sources as $path => $source) {
            foreach (explode("\n", $source) as $number => $line) {
                $byShape = str_contains($line, "'size:3'") || (str_starts_with($path, 'Http/Requests/') && str_contains($line, 'regex:/^[A-Z]{3}$/'));

                if ($byShape && ! str_contains($line, 'codeRules()') && ! str_contains($line, "exists('currencies'")) {
                    $offenders[] = $path.':'.($number + 1).' — '.trim($line);
                }
            }
        }

        self::assertSame([], $offenders, 'these check a currency code by shape alone: `Currency::codeRules()` asks for one of the books, `CurrencyInUse` for one some country pays in');
    }

    /** @return array<string, string> */
    private function sources(): array
    {
        $out = [];
        $base = base_path('app');

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $out[str_replace($base.'/', '', $file->getPathname())] = (string) file_get_contents($file->getPathname());
            }
        }

        self::assertGreaterThan(100, count($out), 'the walk found almost nothing');

        return $out;
    }
}
