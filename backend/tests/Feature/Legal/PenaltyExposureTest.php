<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Risk\PenaltyExposure;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Money\CurrencyConverter;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\LegalRiskEvidence;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\ClosesARisk;
use Tests\TestCase;

/**
 * What the business might have to pay — V4 §21 R21.16, §4 R4.13 and R4.14.
 *
 * Every case here is a figure that would otherwise be published and would be untrue:
 *
 * - two alternative penalties added together, giving an amount no sequence of events can produce;
 * - a band flattened to one of its ends, giving a figure the statute does not state;
 * - a model's proposal counted as a finding;
 * - a potential penalty summed with an imposed one, giving a figure that is neither;
 * - a penalty figure shown to a reader without the exposure grant;
 * - a partial total where a rate was missing, which looks exactly like a complete one.
 */
final class PenaltyExposureTest extends TestCase
{
    use BuildsAnApprovedRule;
    use ClosesARisk;
    use RefreshDatabase;

    private ?User $reviewer = null;

    private ?LegalEntity $entity = null;

    private ?Jurisdiction $kuwait = null;

    #[Test]
    public function two_penalties_that_cannot_both_apply_are_not_added_together(): void
    {
        /*
         * R4.14, the central case. A statute provides a fixed fine OR a percentage of the tax,
         * whichever the authority elects. Only one will ever be paid, and nothing in the world
         * produces 1,500.
         */
        $fixed = $this->penalty('500.000', group: 'late_filing_q3');
        $percentage = $this->penalty('1000.000', group: 'late_filing_q3');

        $answer = $this->exposure();

        $potential = $answer['potential'];

        self::assertInstanceOf(Metric::class, $potential);
        self::assertTrue($potential->isRange(), 'nobody has elected between them, so the honest answer is the band they bound');
        self::assertSame('500.000', $potential->lowDecimal());
        self::assertSame('1000.000', $potential->highDecimal());

        // And never their sum, in either direction.
        self::assertNotSame('1500.000', $potential->lowDecimal());
        self::assertNotSame('1500.000', $potential->highDecimal());

        // R4.14's trace: both alternatives are named, so a reader can see what the law allows.
        $excluded = $answer['excluded']['mutually_exclusive'];

        self::assertCount(1, $excluded);
        self::assertSame('late_filing_q3', $excluded[0]['group']);
        self::assertSame('undecided', $excluded[0]['because']);
        self::assertNull($excluded[0]['governing_risk_id']);
        self::assertEqualsCanonicalizing(
            [$fixed->id, $percentage->id],
            array_column($excluded[0]['alternatives'], 'risk_id'),
        );
    }

    #[Test]
    public function where_one_alternative_has_been_settled_it_governs_and_the_rest_are_named(): void
    {
        // The other half of R4.14. A reviewer established that the percentage applies, so that is
        // the figure — and the fixed fine is excluded by that decision, not by this engine's
        // judgement. "Report the governing one."
        $fixed = $this->penalty('500.000', group: 'late_filing_q3');
        $percentage = $this->penalty('1000.000', group: 'late_filing_q3');

        $this->settle($percentage);

        $answer = $this->exposure();
        $potential = $answer['potential'];

        self::assertFalse($potential->isRange(), 'somebody has decided, so there is one figure');
        self::assertTrue($potential->isEstimated());
        self::assertSame('1000.000', $potential->decimal());

        $excluded = $answer['excluded']['mutually_exclusive'];

        self::assertCount(1, $excluded);
        self::assertSame('settled', $excluded[0]['because']);
        self::assertSame($percentage->id, $excluded[0]['governing_risk_id']);
        self::assertSame([$fixed->id], array_column($excluded[0]['alternatives'], 'risk_id'));
    }

    #[Test]
    public function a_rule_that_states_a_band_is_published_as_a_band(): void
    {
        // R4.13. "Not less than 1,000 and not more than 5,000" is not a figure, and the register
        // used to have to choose one.
        $this->band('1000.000', '5000.000');

        $potential = $this->exposure()['potential'];

        self::assertTrue($potential->isRange());
        self::assertSame('1000.000', $potential->lowDecimal());
        self::assertSame('5000.000', $potential->highDecimal());

        // A band carries no single value, on purpose: the midpoint is a figure nobody worked out.
        self::assertNull($potential->value);
        self::assertFalse($potential->isAvailable());
    }

    #[Test]
    public function a_band_and_a_point_total_at_both_ends(): void
    {
        // Two independent risks, one of each kind. Each lands somewhere inside its own band
        // independently, so the lows sum into the low and the highs into the high.
        $this->band('1000.000', '5000.000');
        $this->penalty('250.000');

        $potential = $this->exposure()['potential'];

        self::assertTrue($potential->isRange());
        self::assertSame('1250.000', $potential->lowDecimal());
        self::assertSame('5250.000', $potential->highDecimal());
    }

    #[Test]
    public function an_imposed_penalty_is_never_summed_with_a_potential_one(): void
    {
        /*
         * §35. An imposed penalty is a liability; a modelled one is an estimate. Added together
         * they make a figure that is neither, and whichever the reader assumes will be wrong.
         */
        $this->penalty('300.000');
        $this->penalty('900.000', basis: RiskVocabulary::IMPOSED);

        $answer = $this->exposure();

        self::assertSame('300.000', $answer['potential']->decimal());
        self::assertSame('900.000', $answer['imposed']->decimal());

        // The potential figure is an estimate. An imposed one is a measured amount.
        self::assertTrue($answer['potential']->isEstimated());
        self::assertFalse($answer['imposed']->isEstimated());

        // And the sentence that stops a client rendering one as the other travels with them.
        self::assertStringContainsString('not an imposed penalty', $answer['caveat']);
        self::assertNotSame('', trim((string) $answer['caveat_ar']));
    }

    #[Test]
    public function a_models_proposal_is_excluded_and_counted(): void
    {
        /*
         * §33. An `ai_proposed` risk is a proposal, not a finding — the same line
         * LegalEntityFact::authoritative() draws. Excluded from the total, and COUNTED, because a
         * silent exclusion is how a register comes to under-report without anybody noticing.
         */
        $this->penalty('400.000');

        // A proposal cites what it read — R21.22 — and may carry only a modelled basis, so the
        // fixture has to be a legal proposal rather than an impossible one.
        $this->risk([
            'penalty_amount' => '5000.000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
            'provenance' => 'ai_proposed',
            'legal_rule_version_id' => $this->ruleVersionDeclaring('late_filing_q3'),
        ]);

        $answer = $this->exposure();

        self::assertSame('400.000', $answer['potential']->decimal());
        self::assertSame(1, $answer['excluded']['unverified']);
        self::assertSame(1, $answer['counted']);
    }

    #[Test]
    public function a_closed_risk_leaves_the_exposure_and_says_so(): void
    {
        // A resolved risk is not exposure. It is still counted among the exclusions, because a
        // reader comparing two periods is entitled to know what was set aside.
        $open = $this->penalty('400.000');
        $closed = $this->penalty('700.000');

        $this->close($closed);

        $answer = $this->exposure();

        self::assertSame('400.000', $answer['potential']->decimal());
        self::assertSame(1, $answer['excluded']['closed']);
        self::assertSame($open->id, LegalRisk::query()->whereKey($open->id)->value('id'));
    }

    #[Test]
    public function a_risk_with_no_figure_is_reported_by_the_reason_it_has_none(): void
    {
        // R21.9: an unavailable reason rather than a zero. A risk with no reason recorded is
        // counted apart from the ones that explain themselves — it is a gap in the register.
        $this->penalty('400.000');
        $this->risk(['amount_unavailable_reason' => Unavailable::NO_RATE_RULE_IN_FORCE]);
        $this->risk();

        $reasons = $this->exposure()['excluded']['no_amount'];

        self::assertSame(1, $reasons[Unavailable::NO_RATE_RULE_IN_FORCE]);
        self::assertSame(1, $reasons['not_recorded']);
    }

    #[Test]
    public function a_period_with_no_priced_penalty_is_not_a_penalty_of_nothing(): void
    {
        // The §4 rule this module turns on. "No penalty recorded" and "penalties totalling
        // nought" are different facts, and a dashboard that prints 0 KWD for the first tells the
        // owner a lie that looks like a fact.
        $this->risk();

        $potential = $this->exposure()['potential'];

        self::assertFalse($potential->isAvailable());
        self::assertSame(Unavailable::NOT_YET_MEASURED, $potential->reason);
        self::assertNull($potential->value);
    }

    #[Test]
    public function a_reader_without_the_exposure_grant_is_refused_every_figure_by_name(): void
    {
        /*
         * R21.16's third clause. Withheld in place rather than removed: a key that vanishes from
         * the payload reads as a figure of nought, and a compliance surface that quietly shrinks
         * for some readers is worse than one that says "not yours to see".
         */
        $this->penalty('400.000');
        $this->band('1000.000', '5000.000');

        $answer = $this->exposure($this->withoutExposure());

        foreach (['potential', 'imposed'] as $figure) {
            self::assertSame(Unavailable::NOT_PERMITTED, $answer[$figure]->reason, $figure.' leaked');
            self::assertNull($answer[$figure]->value);
            self::assertSame(
                Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
                $answer[$figure]->meta['permission'] ?? null,
            );
        }

        // The rest of the shape is unchanged, so the screen still says what exists.
        self::assertSame(2, $answer['counted']);
        self::assertFalse($answer['may_read_financial_exposure']);

        // Including the per-jurisdiction rows, each of whose figures is withheld the same way.
        self::assertNotSame([], $answer['by_jurisdiction']);

        foreach ($answer['by_jurisdiction'] as $row) {
            self::assertSame(Unavailable::NOT_PERMITTED, $row['potential']->reason);
        }
    }

    #[Test]
    public function a_readers_lack_of_the_parties_grant_masks_the_alternatives_but_not_the_count(): void
    {
        // A risk's title is where the facts of a dispute live, and those facts name people. A
        // reader entitled to the figure but not the parties still sees how many alternatives the
        // law allows and which rule versions they cite — which is what makes the figure checkable
        // without naming anyone.
        $this->penalty('500.000', group: 'late_filing_q3');
        $this->penalty('1000.000', group: 'late_filing_q3');

        $answer = $this->exposure(new RiskDisclosure(exposure: true, parties: false));

        $alternatives = $answer['excluded']['mutually_exclusive'][0]['alternatives'];

        self::assertCount(2, $alternatives);

        foreach ($alternatives as $alternative) {
            self::assertNull($alternative['title']);
            self::assertNull($alternative['title_ar']);
            self::assertTrue($alternative['masked']);
            self::assertIsInt($alternative['risk_id']);
        }

        // And with the grant, the titles are there.
        $named = $this->exposure()['excluded']['mutually_exclusive'][0]['alternatives'];

        self::assertNotNull($named[0]['title']);
        self::assertFalse($named[0]['masked']);

        // Each reading's own figure, and none of it for a reader who may not see the money.
        self::assertEqualsCanonicalizing(
            ['500.000', '1000.000'],
            array_map(static fn (array $row): ?string => $row['penalty']->decimal(), $named),
        );
        $withheld = $this->exposure(new RiskDisclosure(exposure: false, parties: true));
        self::assertSame([null, null], array_column($withheld['excluded']['mutually_exclusive'][0]['alternatives'], 'penalty'));
    }

    /** Odoo keeps a rate per company. One asked for on nobody's behalf is not found, and the total refused. */
    #[Test]
    public function a_penalty_in_another_currency_is_priced_at_the_rates_of_the_entitys_own_company(): void
    {
        $this->linkCompanies(['KWD']);
        $this->penalty('100.000');
        $this->penalty('400.00', currency: 'USD');

        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $this->exposure()['potential']->reason);

        DB::table('currency_rates')->insert([
            'odoo_connection_id' => DB::table('odoo_connections')->value('id'),
            'company_id' => DB::table('legal_entity_companies')->value('company_id'),
            'currency_code' => 'USD', 'base_currency_code' => 'KWD', 'rate_date' => '2026-10-25',
            'rate' => '4', 'inverse_rate' => '0.25', 'source' => 'test', 'created_at' => now(), 'updated_at' => now(),
        ]);
        app()->forgetInstance(CurrencyConverter::class);

        self::assertSame('200.000', $this->exposure()['potential']->decimal());
    }

    #[Test]
    public function a_penalty_in_a_currency_with_no_rate_refuses_the_total_rather_than_shrinking_it(): void
    {
        /*
         * The partial-total trap. A sum that silently drops the rows it could not price is a
         * figure missing an unknown number of amounts, and it looks exactly like a complete one.
         */
        $this->penalty('400.000');
        $this->penalty('900.00', currency: 'XOF');

        $potential = $this->exposure()['potential'];

        self::assertFalse($potential->isAvailable());
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $potential->reason);
        self::assertNotSame('400.000', $potential->decimal());
    }

    #[Test]
    public function the_exposure_is_rolled_up_per_jurisdiction_and_the_parts_add_to_the_whole(): void
    {
        // R21.16's second axis. Grouped from the same resolved contributions as the total, so the
        // parts add up by construction rather than by two queries happening to agree.
        $bahrain = $this->jurisdiction('BH', 'Bahrain', 'البحرين');

        $this->penalty('400.000');
        $this->penalty('600.000', jurisdiction: $bahrain);

        $answer = $this->exposure();

        self::assertSame('1000.000', $answer['potential']->decimal());

        $rows = collect($answer['by_jurisdiction'])->keyBy('jurisdiction');

        self::assertSame('400.000', $rows['Kuwait']['potential']->decimal());
        self::assertSame('600.000', $rows['Bahrain']['potential']->decimal());
    }

    #[Test]
    public function the_same_group_name_in_two_jurisdictions_is_two_penalties_not_alternatives(): void
    {
        /*
         * A group name is declared on a rule, and the same rule applies in more than one place.
         * Two late-filing penalties in two countries are both owed; treating them as alternatives
         * because they share a name would under-report by a whole jurisdiction.
         */
        $bahrain = $this->jurisdiction('BH', 'Bahrain', 'البحرين');

        $this->penalty('400.000', group: 'late_filing_q3');
        $this->penalty('600.000', group: 'late_filing_q3', jurisdiction: $bahrain);

        $answer = $this->exposure();

        self::assertSame('1000.000', $answer['potential']->decimal());
        self::assertSame([], $answer['excluded']['mutually_exclusive']);
    }

    #[Test]
    public function an_entity_whose_companies_disagree_on_a_currency_is_refused_a_total(): void
    {
        // No currency to state a total in. Picking one company's currency would publish a figure
        // in a unit nobody chose, and converting into it would imply a decision this platform has
        // not been given — the unresolved cross-connection consolidation question, exactly.
        $entity = $this->entity();
        $entity->forceFill(['functional_currency' => null])->save();

        $this->linkCompanies(['KWD', 'AED']);

        $this->penalty('400.000');

        $potential = $this->exposure()['potential'];

        self::assertFalse($potential->isAvailable());
        self::assertSame(Unavailable::DATA_NOT_AVAILABLE, $potential->reason);
        self::assertStringContainsString('do not agree', (string) $potential->detail);
    }

    #[Test]
    public function a_risk_inherits_the_exclusion_its_rule_declares(): void
    {
        /*
         * R4.14: *"the mutual exclusion is declared on the rule records"*. A curator declares it
         * once, and every risk that rule raises inherits it — because a group typed afresh on each
         * risk is a group that will be spelled two ways within a month, and two spellings of one
         * exclusion means the alternatives get added together.
         */
        $version = $this->ruleVersionDeclaring('late_filing_q3');

        $this->risk([
            'legal_rule_version_id' => $version,
            'penalty_amount' => '500.000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
        ]);

        $this->risk([
            'legal_rule_version_id' => $version,
            'penalty_amount' => '1000.000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
        ]);

        // Neither risk was told its group, and they are still alternatives rather than a sum.
        $answer = $this->exposure();

        self::assertTrue($answer['potential']->isRange());
        self::assertSame('500.000', $answer['potential']->lowDecimal());
        self::assertSame('1000.000', $answer['potential']->highDecimal());
        self::assertSame('late_filing_q3', $answer['excluded']['mutually_exclusive'][0]['group']);
    }

    #[Test]
    public function an_imposed_alternative_ends_the_question_and_is_not_banded_with_the_rest(): void
    {
        /*
         * Found by an adversarial review of this very commit, and reproduced by its verifier before
         * it was fixed. Two alternatives, one of them imposed by an authority, neither settled: the
         * group was handed whole to `bandAcross()`, so KWD 1,000 an authority had actually imposed
         * was published as the TOP of a potential estimate while the imposed figure — the only one
         * in this module a reader reads as a liability — reported that nothing had been imposed.
         * Two §35 breaches in one payload, in the module built to keep those two kinds of money
         * apart.
         */
        $imposed = $this->penalty('1000.000', basis: RiskVocabulary::IMPOSED, group: 'late_filing_q3');
        $estimated = $this->penalty('500.000', group: 'late_filing_q3');

        $answer = $this->exposure();

        self::assertSame('1000.000', $answer['imposed']->decimal(), 'the imposed penalty is the one that is owed');
        self::assertFalse($answer['imposed']->isEstimated());

        // And it is in no potential figure at all — not as a bound, not as an estimate.
        self::assertFalse($answer['potential']->isAvailable());
        self::assertSame(Unavailable::NOT_YET_MEASURED, $answer['potential']->reason);

        // The excluded alternative is named, and the reason says the authority decided it.
        $excluded = $answer['excluded']['mutually_exclusive'];

        self::assertCount(1, $excluded);
        self::assertSame('imposed', $excluded[0]['because']);
        self::assertSame($imposed->id, $excluded[0]['governing_risk_id']);
        self::assertSame([$estimated->id], array_column($excluded[0]['alternatives'], 'risk_id'));
    }

    #[Test]
    public function a_settled_estimate_does_not_govern_over_an_imposed_sibling(): void
    {
        /*
         * The same group, one step worse: a reviewer establishes the CHEAPER alternative, and the
         * governing member used to be chosen by determination alone — so the imposed amount
         * vanished from every figure, appearing only as a masked line in the trace. Somebody
         * establishing an estimate cannot discharge a penalty an authority has imposed.
         */
        $imposed = $this->penalty('1000.000', basis: RiskVocabulary::IMPOSED, group: 'late_filing_q3');
        $estimated = $this->penalty('500.000', group: 'late_filing_q3');

        $this->settle($estimated);

        $answer = $this->exposure();

        self::assertSame('1000.000', $answer['imposed']->decimal());
        self::assertFalse($answer['potential']->isAvailable());
        self::assertSame($imposed->id, $answer['excluded']['mutually_exclusive'][0]['governing_risk_id']);
    }

    #[Test]
    public function the_series_resolves_the_alternatives_the_total_resolves(): void
    {
        /*
         * Two reviewers found this independently. The forecast's input series was built from the
         * raw risks rather than from the resolved contributions, so it summed two alternatives and
         * published — for the same register, over the same period — a monthly figure above the
         * exposure screen's own band ceiling. A figure the statute makes unreachable, fitted and
         * projected forward, with nothing on either payload saying which of them had resolved the
         * group.
         */
        $this->penalty('500.000', group: 'late_filing_q3');
        $this->penalty('1000.000', group: 'late_filing_q3');

        $series = app(PenaltyExposure::class)->seriesFor($this->entity(), '2026-10-01', '2026-12-31');

        self::assertSame(['2026-11'], array_keys($series['buckets']));

        /*
         * 500, not 1,500. The group resolves to the band [500 .. 1,000] and a series takes the
         * band's FLOOR, because a series is one number per bucket and the floor is the one the
         * register can stand behind. The number that must never appear is their sum, which is what
         * the series published before the resolution moved into one place.
         */
        self::assertSame('500.000000', $series['buckets']['2026-11']);
        self::assertNotSame('1500.000000', $series['buckets']['2026-11']);
        self::assertSame(1, $series['contributions'], 'one group, one contribution');

        // A band in the month, so the series says the line is a floor there.
        self::assertSame(['2026-11'], $series['banded_buckets']);
        self::assertSame('KWD', $series['currency']);
    }

    #[Test]
    public function the_series_says_why_it_is_empty_rather_than_showing_an_empty_register(): void
    {
        // The currency was tested inside the loop, so every priced penalty was dropped without
        // being counted: an entity with recorded penalties and no reporting currency reported zero
        // observations, zero contributions and nothing unpriceable, and the forecast then said the
        // register held no exposure history at all.
        $entity = $this->entity();
        $entity->forceFill(['functional_currency' => null])->save();

        $this->linkCompanies(['KWD', 'AED']);
        $this->penalty('400.000');

        $series = app(PenaltyExposure::class)->seriesFor($entity->fresh() ?? $entity, '2026-10-01', '2026-12-31');

        self::assertSame([], $series['buckets']);
        self::assertNull($series['currency']);
        self::assertSame(1, $series['unpriceable'], 'the penalty that could not be priced is counted');
        self::assertSame(Unavailable::DATA_NOT_AVAILABLE, $series['unavailable_reason']);
    }

    #[Test]
    public function an_empty_jurisdiction_row_denies_nothing_about_the_entity(): void
    {
        /*
         * `total()` answers both the entity's figure and each jurisdiction row, and its empty-set
         * sentence was written entity-wide — so a jurisdiction holding no imposed penalty published
         * "no authority has imposed a penalty on this entity in this period" beside a sibling row
         * showing one. Clients render the server's own `detail` in preference to any dictionary
         * entry, so that sentence reached the screen verbatim.
         */
        $bahrain = $this->jurisdiction('BH', 'Bahrain', 'البحرين');

        $this->penalty('900.000', basis: RiskVocabulary::IMPOSED);
        $this->penalty('600.000', jurisdiction: $bahrain);

        $rows = collect($this->exposure()['by_jurisdiction'])->keyBy('jurisdiction');

        self::assertSame('900.000', $rows['Kuwait']['imposed']->decimal());

        $empty = $rows['Bahrain']['imposed'];

        self::assertFalse($empty->isAvailable());
        self::assertStringContainsString('Bahrain', (string) $empty->detail);
        self::assertStringNotContainsString('this entity', (string) $empty->detail);
        self::assertSame('Bahrain', $empty->meta['within'] ?? null);
    }

    #[Test]
    public function the_reasons_for_no_figure_describe_the_risks_the_total_tried_to_price(): void
    {
        // Read off every row in scope, the reasons described risks the total never attempted — and
        // double-counted rows already reported as closed, so the exclusion buckets summed to more
        // than the number of risks set aside.
        $this->penalty('400.000');
        $this->close($this->risk());
        $this->close($this->risk());
        $this->risk();

        $answer = $this->exposure();

        self::assertSame(2, $answer['excluded']['closed']);
        self::assertSame(['not_recorded' => 1], $answer['excluded']['no_amount']);
        self::assertSame(2, $answer['counted']);
    }

    // ── fixtures ──────────────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function exposure(?RiskDisclosure $disclosure = null): array
    {
        return app(PenaltyExposure::class)->for(
            $this->entity(),
            '2026-10-01',
            '2026-12-31',
            $disclosure ?? new RiskDisclosure(exposure: true, parties: true),
        );
    }

    private function withoutExposure(): RiskDisclosure
    {
        return new RiskDisclosure(exposure: false, parties: true);
    }

    /** A potential penalty of a fixed amount. */
    private function penalty(
        string $amount,
        string $basis = RiskVocabulary::ESTIMATED_FROM_A_RULE,
        string $currency = 'KWD',
        ?string $group = null,
        string $provenance = 'observed',
        ?Jurisdiction $jurisdiction = null,
    ): LegalRisk {
        return $this->risk([
            'penalty_amount' => $amount,
            'penalty_currency' => $currency,
            'penalty_basis' => $basis,
            'penalty_exclusivity_group' => $group,
            'provenance' => $provenance,
            'jurisdiction_id' => ($jurisdiction ?? $this->jurisdiction())->id,
        ]);
    }

    /** A penalty the rule states as a band. */
    private function band(string $low, string $high, ?string $group = null): LegalRisk
    {
        return $this->risk([
            'penalty_low' => $low,
            'penalty_high' => $high,
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
            'penalty_exclusivity_group' => $group,
            'jurisdiction_id' => $this->jurisdiction()->id,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function risk(array $overrides = []): LegalRisk
    {
        [$risk, $problems] = app(RiskRegister::class)->record($overrides + [
            'legal_entity_id' => $this->entity()->id,
            'jurisdiction_id' => $this->jurisdiction()->id,
            'title' => 'The quarterly return was filed late',
            'title_ar' => 'قُدِّم الإقرار الربع سنوي متأخراً',
            'description' => 'The return was filed after the statutory date.',
            'description_ar' => 'قُدِّم الإقرار بعد الموعد النظامي.',
            'severity' => RiskVocabulary::HIGH,
            'likelihood' => RiskVocabulary::LIKELY,
            'provenance' => 'observed',
            'detected_on' => '2026-11-01',
        ], $this->reviewer());

        self::assertSame([], $problems, var_export($problems, true));
        self::assertInstanceOf(LegalRisk::class, $risk);

        return $risk;
    }

    /** Promote a risk to `established`, which is what makes it govern its group. */
    private function settle(LegalRisk $risk): void
    {
        $register = app(RiskRegister::class);

        $register->attachEvidence($risk, [
            'kind' => LegalRiskEvidence::FILING_RECEIPT,
            'reference' => 'VAT-201-2026-Q3',
            'provenance' => 'the authority portal',
        ], $this->reviewer());

        [, $problems] = $register->promote($risk->fresh() ?? $risk, RiskVocabulary::ESTABLISHED, $this->reviewer());

        self::assertSame([], $problems, var_export($problems, true));
    }

    private function close(LegalRisk $risk): void
    {
        $risk->forceFill([
            'remediation_state' => RiskVocabulary::ACCEPTED,
            'closed_by' => $this->reviewer()->id,
            'closed_at' => now(),
            'closure_approval_id' => $this->spentClosure((int) $risk->legal_entity_id, $this->reviewer()),
        ])->save();
    }

    private function jurisdiction(string $code = 'KW', string $name = 'Kuwait', string $nameAr = 'الكويت'): Jurisdiction
    {
        if ($code === 'KW' && $this->kuwait !== null) {
            return $this->kuwait;
        }

        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->create([
            'code' => $code,
            'level' => 'country',
            'country_code' => $code,
            'name' => $name,
            'name_ar' => $nameAr,
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        if ($code === 'KW') {
            $this->kuwait = $jurisdiction;
        }

        return $jurisdiction;
    }

    /** @param list<string> $currencies */
    private function linkCompanies(array $currencies): void
    {
        [$connection] = $this->seedCompanies();

        foreach ($currencies as $index => $currency) {
            $companyId = (int) DB::table('companies')->insertGetId([
                'odoo_connection_id' => $connection->id,
                'odoo_id' => 9000 + $index,
                'name' => 'Linked company '.($index + 1),
                'currency_code' => $currency,
                'country_code' => 'KW',
                'is_active' => true,
                'sequence' => 5,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('legal_entity_companies')->insert([
                'legal_entity_id' => $this->entity()->id,
                'company_id' => $companyId,
                'odoo_connection_id' => $connection->id,
                'link_state' => 'verified',
                'verified_by' => $this->reviewer()->id,
                'verified_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** An approved penalty rule whose curator declared which others it is an alternative to. */
    private function ruleVersionDeclaring(string $group): int
    {
        $version = $this->approvedRule(
            $this->jurisdiction(),
            'penalty',
            ['amount' => '1000', 'unit' => 'currency:KWD'],
            key: 'penalty.late_filing',
            packCode: 'KW.penalties',
            topic: 'penalties',
        );

        DB::table('legal_rules')->where('id', $version->legal_rule_id)->update(['exclusivity_group' => $group]);

        // Approving a rule was somebody else's session; what follows is the reviewer's again.
        app(LegalEntityContext::class)->resolve($this->reviewer()->fresh());

        return (int) $version->id;
    }

    private function entity(): LegalEntity
    {
        if ($this->entity !== null) {
            return $this->entity;
        }

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Cedarline Trading FZ-LLC',
            'name_ar' => 'سيدارلاين للتجارة',
            'country_code' => 'KW',
            'status' => 'active',
            'functional_currency' => 'KWD',
        ]);

        UserLegalEntityAccess::query()->create([
            'user_id' => $this->reviewer()->id,
            'legal_entity_id' => $entity->id,
        ]);

        app(LegalEntityContext::class)->resolve($this->reviewer()->fresh());

        return $this->entity = $entity;
    }

    private function reviewer(): User
    {
        if ($this->reviewer !== null) {
            return $this->reviewer;
        }

        $this->seedPermissions();

        return $this->reviewer = $this->userWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
            Permissions::LEGAL_MANAGE_OBLIGATIONS,
        ]);
    }
}
