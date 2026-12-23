<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * Which rule version governed a past date, where the versions got there the way the product puts
 * them there.
 *
 * A published pack version refuses new rules, so a rate and its replacement live in two different
 * pack versions, and nobody knew the first one's end date on the day it was activated. Every
 * fixture here therefore supersedes across pack versions and leaves the predecessor open-ended. A
 * fixture that recorded both versions in one draft pack, with the first one's window helpfully
 * closed, is a state only a curator who knew the future could produce — and the walk passed its
 * tests on exactly that while answering a real rate change with both rates at once.
 */
final class RuleHistoryAcrossPackVersionsTest extends TestCase
{
    use RefreshDatabase, SupersedesAnApprovedRule;

    private Jurisdiction $jurisdiction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    /** Both versions cover December. Only the one that replaced the other governs it. */
    #[Test]
    public function after_a_rate_change_only_the_successor_governs_and_before_it_only_the_predecessor(): void
    {
        $old = $this->rate('5');
        $new = $this->supersedeApprovedRule($old, self::percent('10'), effectiveFrom: '2026-07-01');

        self::assertNull($old->fresh()?->effective_to, 'nobody closed the predecessor, because nobody can');

        self::assertSame([(int) $old->id], $this->governing('2026-06-30'));
        self::assertSame([(int) $new->id], $this->governing('2026-07-01'));
        self::assertSame([(int) $new->id], $this->governing('2027-03-01'));
    }

    /**
     * A correction that reaches further back than the version it corrects.
     *
     * "The latest start wins" answers March to the version somebody had just replaced for being
     * wrong. The recorded chain is the curators' own statement of which one stands.
     */
    #[Test]
    public function a_correction_with_an_earlier_start_governs_every_date_it_covers(): void
    {
        $wrong = $this->rate('5', from: '2026-03-01');
        $right = $this->supersedeApprovedRule($wrong, self::percent('7'), effectiveFrom: '2026-01-01');

        self::assertSame([(int) $right->id], $this->governing('2026-02-01'));
        self::assertSame([(int) $right->id], $this->governing('2026-04-01'));
        self::assertSame(
            [['2026-01-01', '2026-12-31', [(int) $right->id]]],
            $this->stretches('2026-01-01', '2026-12-31'),
            'nothing governed and then stopped',
        );
    }

    /** Correcting a version over the very same window is a replacement, not a competing claim. */
    #[Test]
    public function a_correction_with_the_same_start_is_not_an_ambiguity(): void
    {
        $wrong = $this->rate('5');
        $right = $this->supersedeApprovedRule($wrong, self::percent('7'), effectiveFrom: '2026-01-01');

        $walk = (new RulesInForce)->governingOn((int) $this->jurisdiction->id, '2026-05-01', [RuleOutcome::RATE]);

        self::assertSame([], $walk['ambiguous']);
        self::assertSame([(int) $right->id], $this->governing('2026-05-01'));
    }

    /** The pack was republished over the whole year; the rate inside it changed in July. */
    #[Test]
    public function a_republished_pack_leaves_the_old_version_governing_until_the_new_one_starts(): void
    {
        $old = $this->rate('5');
        $new = $this->supersedeApprovedRule(
            $old,
            self::percent('10'),
            effectiveFrom: '2026-07-01',
            packEffectiveFrom: '2026-01-01',
        );

        self::assertSame([(int) $old->id], $this->governing('2026-05-01'));
        self::assertSame([(int) $new->id], $this->governing('2026-08-01'));
    }

    /**
     * A rule the next pack version does not carry stopped speaking when that version started.
     *
     * Nothing marks the rule itself as ended. Without this a repealed rate would go on deciding
     * every period after the pack stopped carrying it.
     */
    #[Test]
    public function a_rule_the_later_pack_version_does_not_carry_was_dropped_by_it(): void
    {
        $repealed = $this->rate('0', key: 'vat.relief', publish: false);
        $kept = $this->rate('5', key: 'vat.standard');
        $restated = $this->supersedeApprovedRule($kept, self::percent('5'), effectiveFrom: '2026-07-01');

        self::assertEqualsCanonicalizing([(int) $repealed->id, (int) $kept->id], $this->governing('2026-06-30'));
        self::assertSame([(int) $restated->id], $this->governing('2026-07-01'));

        self::assertSame([
            ['2026-01-01', '2026-06-30', [(int) $repealed->id, (int) $kept->id]],
            ['2026-07-01', '2026-12-31', [(int) $restated->id]],
        ], $this->stretches('2026-01-01', '2026-12-31'));
    }

    /**
     * A relief the law dropped in July and brought back in October.
     *
     * The second version replaces the first, and the months between belong to neither of them. The
     * link alone would give those months to one of the two.
     */
    #[Test]
    public function a_rule_enacted_again_after_its_repeal_leaves_the_months_between_to_nobody(): void
    {
        $relief = $this->rate('0', key: 'vat.relief', publish: false);
        $standard = $this->rate('5', key: 'vat.standard');
        $alone = $this->supersedeApprovedRule($standard, self::percent('5'), effectiveFrom: '2026-07-01');

        $beside = $this->supersedeApprovedRule($alone, self::percent('5'), '2026.13', '2026.13.1', '2026-10-01', publish: false);
        $again = $this->supersedeApprovedRule($relief, self::percent('0'), '2026.13', '2026.13.2', '2026-10-01');

        self::assertSame((int) $again->id, (int) $relief->fresh()?->superseded_by_id);
        self::assertSame([(int) $alone->id], $this->governing('2026-09-30'));

        self::assertSame([
            ['2026-01-01', '2026-06-30', [(int) $relief->id, (int) $standard->id]],
            ['2026-07-01', '2026-09-30', [(int) $alone->id]],
            ['2026-10-01', '2026-12-31', [(int) $again->id, (int) $beside->id]],
        ], $this->stretches('2026-01-01', '2026-12-31'));
    }

    /** The same where the law named its own last day, and nothing else was in the pack. */
    #[Test]
    public function a_rule_with_a_last_day_is_silent_after_it_until_it_is_enacted_again(): void
    {
        $first = $this->approvedRule(
            $this->jurisdiction, RuleOutcome::RATE, self::percent('5'), key: 'vat.standard', effectiveTo: '2026-03-31',
        );
        $again = $this->supersedeApprovedRule($first, self::percent('5'), effectiveFrom: '2026-10-01');

        self::assertSame([
            ['2026-01-01', '2026-03-31', [(int) $first->id]],
            ['2026-04-01', '2026-09-30', []],
            ['2026-10-01', '2026-12-31', [(int) $again->id]],
        ], $this->stretches('2026-01-01', '2026-12-31'), 'the rate it had before is not the rate of the months it had none');
    }

    /**
     * Withdrawing a pack version takes its answer away. It does not bring the previous one back.
     *
     * Nobody stands behind the withdrawn rate, and nobody has said the old one resumed either, so
     * for the dates it covered the platform holds no rate — which the audit reports as unchecked.
     */
    #[Test]
    public function a_withdrawn_pack_version_governs_nothing_and_does_not_revive_its_predecessor(): void
    {
        $old = $this->rate('5');
        $new = $this->supersedeApprovedRule($old, self::percent('10'), effectiveFrom: '2026-07-01');

        /** @var CountryPackVersion $published */
        $published = CountryPackVersion::query()->findOrFail($new->country_pack_version_id);
        [, $problems] = app(CountryPackRegistry::class)
            ->withdrawVersion($published, $this->ruleCurator(), 'Recorded against the wrong decree.');
        self::assertSame([], $problems);

        self::assertSame([(int) $old->id], $this->governing('2026-06-30'));
        self::assertSame([], $this->governing('2026-08-01'));
    }

    /**
     * Republishing a pack re-records every rule in it, and a rule that says the same thing on both
     * sides of a date did not change on it. Cutting the period there would say the law moved on the
     * strength of paperwork.
     */
    #[Test]
    public function a_restatement_word_for_word_is_not_a_change_of_law_and_a_new_rate_is(): void
    {
        $old = $this->rate('5');
        $restated = $this->supersedeApprovedRule($old, self::percent('5'), effectiveFrom: '2026-05-01');

        self::assertSame(
            [['2026-01-01', '2026-06-30', [(int) $old->id]]],
            $this->stretches('2026-01-01', '2026-06-30'),
        );

        $raised = $this->supersedeApprovedRule(
            $restated,
            self::percent('10'),
            packVersionLabel: '2026.13',
            ruleVersionLabel: '2026.13.1',
            effectiveFrom: '2026-09-01',
        );

        self::assertSame([
            ['2026-01-01', '2026-08-31', [(int) $old->id]],
            ['2026-09-01', '2026-12-31', [(int) $raised->id]],
        ], $this->stretches('2026-01-01', '2026-12-31'));

        // The window's own first day is its law, not a change inside it.
        self::assertSame(
            [['2026-09-01', '2026-12-31', [(int) $raised->id]]],
            $this->stretches('2026-09-01', '2026-12-31'),
        );
    }

    /**
     * Next year's pack, approved and published in December.
     *
     * Approving it marks this year's versions superseded the same day, months before they stop being
     * the law. A reading that asked which version is `active` would answer today with nothing, and
     * every figure and duty resting on the rule would go with it.
     */
    #[Test]
    public function a_pack_published_early_leaves_todays_law_where_it_was(): void
    {
        $this->travelTo('2026-12-22 09:00:00');

        $now = $this->rate('5');
        $next = $this->supersedeApprovedRule($now, self::percent('10'), effectiveFrom: '2027-01-01', packEffectiveFrom: '2027-01-01');
        $rules = new RulesInForce;

        self::assertSame(LegalRuleVersion::SUPERSEDED, $now->fresh()?->status);
        self::assertSame([(int) $now->id], $this->governing('2026-12-22'));
        self::assertSame([(int) $next->id], $this->governing('2027-01-01'));

        self::assertTrue($rules->governs($now->fresh(), '2026-12-31'));
        self::assertFalse($rules->governs($now->fresh(), '2027-01-01'));
        self::assertFalse($rules->governs($next->fresh(), '2026-12-31'), 'approved is not in force');
        self::assertTrue($rules->governs($next->fresh(), '2027-01-01'));
    }

    /** Whether anybody has written the law down for a date, which no rule being found does not say. */
    #[Test]
    public function a_date_is_covered_by_the_pack_that_spoke_on_it_and_not_by_one_withdrawn(): void
    {
        $rules = new RulesInForce;
        $jurisdiction = (int) $this->jurisdiction->id;

        self::assertFalse($rules->covers($jurisdiction, '2026-06-30'), 'nothing published yet');

        $old = $this->rate('5');
        $new = $this->supersedeApprovedRule($old, self::percent('10'), effectiveFrom: '2026-07-01', packEffectiveFrom: '2026-07-01');

        self::assertFalse($rules->covers($jurisdiction, '2025-12-31'));
        self::assertTrue($rules->covers($jurisdiction, '2026-06-30'), 'by a pack version since replaced');
        self::assertTrue($rules->covers($jurisdiction, '2026-07-01'));

        /** @var CountryPackVersion $published */
        $published = CountryPackVersion::query()->findOrFail($new->country_pack_version_id);
        app(CountryPackRegistry::class)->withdrawVersion($published, $this->ruleCurator(), 'Recorded against the wrong decree.');

        self::assertTrue($rules->covers($jurisdiction, '2026-06-30'));
        self::assertFalse($rules->covers($jurisdiction, '2026-07-01'), 'and nothing took its place');
    }

    /**
     * Two taxes in one jurisdiction, and one of them changes in July.
     *
     * Asked about the other, the period has one state of the law from end to end.
     */
    #[Test]
    public function a_change_to_another_tax_does_not_cut_the_period_of_the_one_asked_about(): void
    {
        $sales = $this->rate('5');
        $withheld = $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            self::percent('10'),
            key: 'withholding.services',
            packCode: 'AE.withholding',
            topic: 'customs_and_trade',
        );
        $raised = $this->supersedeApprovedRule($withheld, self::percent('15'), effectiveFrom: '2026-07-01');

        $about = static fn (string $key): Closure => static fn (LegalRule $rule): bool => $rule->key === $key;

        self::assertSame(
            [['2026-01-01', '2026-12-31', [(int) $sales->id]]],
            $this->stretches('2026-01-01', '2026-12-31', $about('vat.standard')),
        );
        self::assertSame([
            ['2026-01-01', '2026-06-30', [(int) $withheld->id]],
            ['2026-07-01', '2026-12-31', [(int) $raised->id]],
        ], $this->stretches('2026-01-01', '2026-12-31', $about('withholding.services')));

        // Nothing answers, and the period is still the period.
        self::assertSame(
            [['2026-01-01', '2026-12-31', []]],
            $this->stretches('2026-01-01', '2026-12-31', $about('payroll.contribution')),
        );
    }

    /**
     * Two versions nobody linked, with one start date between them. The registry refuses to make
     * this, so the link is removed by hand — and what comes back is a question, not a pick.
     */
    #[Test]
    public function two_versions_with_no_link_between_them_are_reported_and_neither_is_chosen(): void
    {
        $one = $this->rate('5');
        $two = $this->contestedBy($one, self::percent('10'));

        $walk = (new RulesInForce)->governingOn((int) $this->jurisdiction->id, '2026-05-01', [RuleOutcome::RATE]);

        self::assertSame([], $walk['governing']);
        self::assertSame([[
            'rule_key' => 'vat.standard',
            'title' => $one->rule->title,
            'title_ar' => $one->rule->title_ar,
            'rule_id' => (int) $one->legal_rule_id,
            'version_ids' => [(int) $one->id, (int) $two->id],
        ]], $walk['ambiguous']);
    }

    private function rate(string $percent, string $key = 'vat.standard', string $from = '2026-01-01', bool $publish = true): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            self::percent($percent),
            key: $key,
            effectiveFrom: $from,
            publish: $publish,
        );
    }

    /** @return array{rate: string, unit: string} */
    private static function percent(string $rate): array
    {
        return ['rate' => $rate, 'unit' => 'percent'];
    }

    /** @return list<int> */
    private function governing(string $date): array
    {
        $walk = (new RulesInForce)->governingOn((int) $this->jurisdiction->id, $date, [RuleOutcome::RATE]);

        return array_map(static fn (array $pair): int => (int) $pair[1]->id, $walk['governing']);
    }

    /** @return list<array{0: string, 1: string, 2: list<int>}> each stretch's first and last day, and what governed it */
    private function stretches(string $from, string $to, ?Closure $about = null): array
    {
        return array_map(
            static fn (array $stretch): array => [
                $stretch['from'],
                $stretch['to'],
                array_map(static fn (array $pair): int => (int) $pair[1]->id, $stretch['governing']),
            ],
            (new RulesInForce)->stretchesOf((int) $this->jurisdiction->id, $from, $to, [RuleOutcome::RATE], $about),
        );
    }
}
