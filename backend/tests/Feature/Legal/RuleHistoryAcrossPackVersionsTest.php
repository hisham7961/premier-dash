<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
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
        self::assertSame([], $this->changes('2026-01-01', '2026-12-31'), 'nothing governed and then stopped');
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
     * The live walk reads one pack version and so already drops it. Without the same reading here,
     * a repealed rate would go on deciding every later period of history and no current one.
     */
    #[Test]
    public function a_rule_the_later_pack_version_does_not_carry_was_dropped_by_it(): void
    {
        $repealed = $this->rate('0', key: 'vat.relief', publish: false);
        $kept = $this->rate('5', key: 'vat.standard');
        $restated = $this->supersedeApprovedRule($kept, self::percent('5'), effectiveFrom: '2026-07-01');

        self::assertEqualsCanonicalizing([(int) $repealed->id, (int) $kept->id], $this->governing('2026-06-30'));
        self::assertSame([(int) $restated->id], $this->governing('2026-07-01'));

        $edges = array_map(
            static fn (array $change): array => [$change['date'], $change['rule_key'], $change['edge']],
            $this->changes('2026-01-01', '2026-12-31'),
        );

        self::assertSame([['2026-06-30', 'vat.relief', 'ceases']], $edges);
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
     * sides of a date did not change on it. Reporting one would withhold a year's comparison over
     * paperwork.
     */
    #[Test]
    public function a_restatement_word_for_word_is_not_a_change_of_law_and_a_new_rate_is(): void
    {
        $old = $this->rate('5');
        $restated = $this->supersedeApprovedRule($old, self::percent('5'), effectiveFrom: '2026-05-01');

        self::assertSame([], $this->changes('2026-01-01', '2026-06-30'));

        $raised = $this->supersedeApprovedRule(
            $restated,
            self::percent('10'),
            packVersionLabel: '2026.13',
            ruleVersionLabel: '2026.13.1',
            effectiveFrom: '2026-09-01',
        );

        self::assertSame([
            ['date' => '2026-08-31', 'rule_key' => 'vat.standard', 'rule_version_id' => (int) $restated->id, 'edge' => 'ceases'],
            ['date' => '2026-09-01', 'rule_key' => 'vat.standard', 'rule_version_id' => (int) $raised->id, 'edge' => 'takes_effect'],
        ], $this->changes('2026-01-01', '2026-12-31'));

        // The window's own first day is its law, not a change inside it.
        self::assertSame([], $this->changes('2026-09-01', '2026-12-31'));
    }

    /**
     * Two versions nobody linked, with one start date between them. The registry refuses to make
     * this, so the link is removed by hand — and what comes back is a question, not a pick.
     */
    #[Test]
    public function two_versions_with_no_link_between_them_are_reported_and_neither_is_chosen(): void
    {
        $one = $this->rate('5');
        $two = $this->supersedeApprovedRule($one, self::percent('10'), effectiveFrom: '2026-01-01');
        LegalRuleVersion::query()->whereKey($one->id)->update(['superseded_by_id' => null]);

        $walk = (new RulesInForce)->governingOn((int) $this->jurisdiction->id, '2026-05-01', [RuleOutcome::RATE]);

        self::assertSame([], $walk['governing']);
        self::assertSame([[
            'rule_key' => 'vat.standard',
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

    /** @return list<array{date: string, rule_key: string, rule_version_id: int, edge: string}> */
    private function changes(string $from, string $to): array
    {
        return (new RulesInForce)->changesWithin((int) $this->jurisdiction->id, $from, $to, [RuleOutcome::RATE]);
    }
}
