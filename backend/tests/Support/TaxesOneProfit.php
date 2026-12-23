<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Providers\Legal\RuleWorkings;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

/**
 * One business whose books hold a profit of 12,000 for eleven months, at home in an invented country.
 *
 * It earned 20,000 and spent 8,000. Every place, rule and figure is made up for the test that names it.
 */
trait TaxesOneProfit
{
    use KeepsBooks, RunsATaxLedger, SupersedesAnApprovedRule;

    private const FROM = '2026-01-01';

    private const TO = '2026-11-30';

    private User $owner;

    private Jurisdiction $country;

    private function startWithAProfit(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->owner = $this->userWith([], [], true);
        $this->contextFor($this->owner);

        $this->country = $this->jurisdiction = $this->place('ZZ', 'country', 'Fixtureland');
        $this->entity = $this->anEntityOwning($this->company);
        $this->livesIn($this->country);

        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');
        $this->document($this->company, '2026-03-05', '20000.000');
        $this->journalEntry($this->company, '2026-04-30', [['5000', '8000', '0'], ['1200', '0', '8000']]);
        app(LegalEntityContext::class)->resolve($this->owner);
    }

    /** Where the business is registered. It was formed on the first day, so no earlier loss is open. */
    private function livesIn(Jurisdiction $place): void
    {
        LegalEntity::query()->withoutGlobalScopes()->whereKey($this->entity->id)->update([
            'jurisdiction_id' => $place->id, 'country_code' => $place->country_code, 'formation_date' => self::FROM,
        ]);
        $this->entity = LegalEntity::query()->withoutGlobalScopes()->findOrFail($this->entity->id);
    }

    private function worked(): TaxComputation
    {
        $this->contextFor($this->owner);
        app(LegalEntityContext::class)->resolve($this->owner);

        return app(RuleWorkings::class)->of(CorporateTaxComputation::KIND, Company::query()->findOrFail($this->company->id), self::FROM, self::TO);
    }

    private function amount(TaxComputation $worked, string $key): ?string
    {
        return $worked->line($key)?->amount?->money()?->toResponseString();
    }

    /** What is kept of a working is added up again from itself, and has to come to the same. */
    private static function assertAddsUpAgain(TaxComputation $worked): void
    {
        $again = TaxComputation::again(json_decode((string) json_encode($worked->kept()), true));

        self::assertArrayHasKey(CorporateTaxComputation::DUE, $again);
        self::assertSame([], array_keys(array_filter($again, static fn (array $line): bool => ! $line['agrees'])));
    }

    private function place(string $code, string $level, string $name, ?int $under = null, string $country = 'ZZ'): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => $level, 'country_code' => $country, 'parent_id' => $under,
            'name' => $name, 'name_ar' => $name, 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    /**
     * The rules of one place about its tax on a profit, approved together. A place has one pack for each subject.
     *
     * @param  array<string, array{0: string, 1: array<string, mixed>}>  $rules
     * @return array<string, LegalRuleVersion>
     */
    private function rules(Jurisdiction $place, array $rules, string $topic = 'corporate_tax'): array
    {
        $last = array_key_last($rules);
        $made = [];

        foreach ($rules as $name => [$kind, $outcome]) {
            $made[$name] = $this->approvedRule(
                $place, $kind, ['tax' => TaxType::CORPORATE_INCOME, ...$outcome], key: 'profit.'.$name,
                packCode: 'FIX.'.$place->code.'.'.$topic, topic: $topic, publish: $name === $last,
            );
        }

        return $made;
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function taxed(string $rate, ?string $basis = null): array
    {
        return [RuleOutcome::RATE, ['rate' => $rate, 'unit' => 'percent', ...($basis === null ? [] : ['basis' => $basis])]];
    }

    /** @param  array<string, mixed>  $more */
    private function record(Jurisdiction $place, string $measure, string $here, ?string $everywhere, array $more = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->owner)->postJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-place-figures', [
            'company_id' => $this->company->id, 'period_from' => self::FROM, 'period_to' => self::TO, 'jurisdiction_id' => $place->id,
            'measure' => $measure, 'here' => $here, ...($everywhere === null ? [] : ['everywhere' => $everywhere]), 'basis' => 'Written for this test.', ...$more,
        ]);
    }

    private function officeIn(Jurisdiction $place): void
    {
        LegalEntityEstablishment::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $place->id, 'name' => 'Synthetic office '.$place->code,
            'kind' => 'branch', 'country_code' => $place->country_code, 'opened_on' => self::FROM,
        ]);
    }
}
