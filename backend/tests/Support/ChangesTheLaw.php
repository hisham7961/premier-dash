<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use App\Providers\Strategy\LawForTheCenter;

/** The compliance center as it is, with rules that come, are replaced and are taken back by the people who may. */
trait ChangesTheLaw
{
    use BuildsAnApprovedRule;
    use SupersedesAnApprovedRule;

    /** What the center asks is the real thing, and no answer a test wrote down. */
    private function theLawIsRead(): void
    {
        $this->app->bind(ReadsTheLaw::class, LawForTheCenter::class);
    }

    private function country(string $code): Jurisdiction
    {
        return Jurisdiction::query()->firstWhere(['country_code' => $code, 'level' => 'country']) ?? Jurisdiction::query()->create([
            'code' => $code, 'level' => 'country', 'country_code' => $code, 'name' => 'Country '.$code, 'name_ar' => 'بلد '.$code, 'coverage_status' => 'unsupported',
        ]);
    }

    private function aRuleComes(string $country): LegalRuleVersion
    {
        return $this->approvedRule($this->country($country), RuleOutcome::RATE, self::rate('10'), 'vat.standard', $country.'.sales');
    }

    /** @return array<string, string> */
    private static function rate(string $percent): array
    {
        return ['rate' => $percent, 'unit' => 'percent', 'taxable_base' => 'sale_price', 'tax' => 'vat'];
    }

    private function itIsReplaced(LegalRuleVersion $rule, string $from): LegalRuleVersion
    {
        return $this->supersedeApprovedRule($rule, self::rate('12'), effectiveFrom: $from);
    }

    private function itIsTakenBack(LegalRuleVersion $rule): void
    {
        [, $problems] = app(CountryPackRegistry::class)->withdrawVersion(CountryPackVersion::query()->findOrFail($rule->country_pack_version_id), $this->ruleCurator(), 'It was read wrongly');
        $this->assertSame([], $problems);
    }
}
