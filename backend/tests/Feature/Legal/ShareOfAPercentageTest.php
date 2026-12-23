<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Ai\Research\RulesInBrief;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Packs\PlaceCoverage;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\Rules\ShareOf;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\TestCase;

/**
 * What a percentage is a share of. A rate taken of the wrong thing is a tax nobody owes, with the
 * right rule cited under it.
 */
final class ShareOfAPercentageTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RefreshDatabase;

    /** Half of the tax on purchases, said in a way nobody here can read. */
    private const IN_OTHER_WORDS = ['rate' => '50', 'unit' => 'percent', 'tax' => 'vat', 'basis' => 'the tax on purchases'];

    #[Test]
    public function a_percentage_in_words_nobody_can_read_is_refused_when_it_is_written(): void
    {
        $version = $this->draft(['rate' => '50', 'unit' => 'percent', 'tax' => 'vat', 'basis' => 'input_tax']);

        self::assertSame(['a_share_is_chosen_from_the_list:basis'], $this->writtenAgain($version, self::IN_OTHER_WORDS)[1]);
        self::assertSame(1, $version->rule?->versions()->count());

        // An amount for each litre is a share of nothing, so there is nothing to misread.
        [$next, $problems] = $this->writtenAgain($version, ['rate' => '0.5', 'unit' => 'currency:XTS', 'tax' => 'vat', 'basis' => 'each litre']);
        self::assertSame([], $problems);
        self::assertNotNull($next);
    }

    #[Test]
    public function a_rule_on_file_that_has_such_words_is_taken_over_as_it_was_and_named_in_the_coverage(): void
    {
        $version = $this->draft(['rate' => '50', 'unit' => 'percent', 'tax' => 'vat', 'basis' => 'input_tax']);
        LegalRuleVersion::query()->whereKey($version->id)->toBase()->update(['outcome' => json_encode(self::IN_OTHER_WORDS)]);

        self::assertSame([], $this->writtenAgain($version, self::IN_OTHER_WORDS)[1]);

        $subject = collect(PlaceCoverage::of($this->place(), '2026-06-01')['topics'])->firstWhere('topic', 'value_added_tax');
        self::assertSame(['the tax on purchases', 'the tax on purchases'], array_column($subject['unread_shares'], 'words'));

        $said = collect(RuleWords::outcome(RuleOutcome::RATE, self::IN_OTHER_WORDS))->firstWhere('field', 'basis');
        self::assertSame('the tax on purchases', $said['value']['en']);
        self::assertStringContainsString('does not know these words', $said['note']['en']);
    }

    #[Test]
    public function every_answer_on_the_list_writes_something_that_is_read_back_by_its_own_name(): void
    {
        foreach (ShareOf::offered(RuleOutcome::RATE) as $answer) {
            $outcome = ['rate' => '5', 'unit' => $answer['in'] === ShareOf::MONEY ? 'currency:XTS' : 'percent', ...array_filter(['tax' => $answer['taxes'][0] ?? null])];

            foreach ($answer['sets'] as $field => $said) {
                $outcome[$field] = strtr($said, ['{from}' => '100', '{to}' => '200', '{currency}' => 'XTS', '{words}' => 'each litre']);
            }

            self::assertSame([], RuleOutcome::problemsWith(RuleOutcome::RATE, $outcome), $answer['code']);
            self::assertNull(ShareOf::unread(RuleOutcome::RATE, $outcome), $answer['code']);
            self::assertSame(match ($answer['code']) {
                'part_of_the_profit' => 'The profit from 100 XTS to 200 XTS',
                'other' => 'Each litre',
                default => $answer['en'],
            }, ucfirst(ShareOf::said($outcome)['en'] ?? ''), $answer['code']);
        }
    }

    #[Test]
    public function a_model_that_drafts_rules_is_told_what_to_write(): void
    {
        $told = RulesInBrief::said();

        foreach (['{"basis":"input_tax"} The tax suppliers charged', '{"taxable_base":"sale_price"}', '{"basis":"taxable_profit:FROM-TO:XXX"}', '{"basis":"unpaid_tax"}'] as $line) {
            self::assertStringContainsString($line, $told);
        }
    }

    /** @param  array<string, mixed>  $outcome */
    private function draft(array $outcome): LegalRuleVersion
    {
        return $this->approvedRule($this->place(), RuleOutcome::RATE, $outcome, key: 'vat.recovery', activate: false, publish: false);
    }

    /**
     * @param  array<string, mixed>  $outcome
     * @return array{0: ?LegalRuleVersion, 1: list<string>}
     */
    private function writtenAgain(LegalRuleVersion $version, array $outcome): array
    {
        return app(LegalRuleRegistry::class)->recordVersion($version->rule()->firstOrFail(), $version->packVersion()->firstOrFail(), [
            'version_label' => 'again', 'expression' => ['always' => true], 'inputs' => [], 'outcome' => $outcome, 'effective_from' => '2026-01-01',
        ], $this->ruleCurator());
    }

    private function place(): Jurisdiction
    {
        return Jurisdiction::query()->firstOrCreate(['code' => 'AE'], [
            'level' => 'country', 'country_code' => 'AE', 'name' => 'United Arab Emirates', 'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN, 'created_by' => $this->ruleCurator()->id,
        ]);
    }
}
