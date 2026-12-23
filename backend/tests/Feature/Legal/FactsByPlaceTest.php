<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\EntityVerdict;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * What was recorded for one country answers the rules of that country and of no other.
 *
 * The classifications, the counts and the form are invented.
 */
final class FactsByPlaceTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private const CLASSED = ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::TAX_CLASSIFICATION];

    private const STAFF = ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT];

    private const ACTIVITIES = ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::LICENSED_ACTIVITY, 'reads' => RuleInputs::READS_SET];

    private const ELSEWHERE = 'it_is_recorded_only_for_another_place';

    private LegalEntity $entity;

    private Jurisdiction $us;

    private Jurisdiction $federal;

    private Jurisdiction $wyoming;

    private Jurisdiction $emirates;

    private Jurisdiction $dubai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 09:00:00');
        $this->seedPermissions();
        $this->us = $this->placeOnTheMap('US', 'US');
        $this->federal = $this->placeOnTheMap('US-FED', 'US', 'federal', $this->us);
        $this->wyoming = $this->placeOnTheMap('US-WY', 'US', 'state', $this->us);
        $this->emirates = $this->placeOnTheMap('AE');
        $this->dubai = $this->placeOnTheMap('AE-DU', 'AE', 'emirate', $this->emirates);
        $this->entity = $this->entityOf(null, ['jurisdiction_id' => $this->wyoming->id, 'country_code' => 'US']);
    }

    #[Test]
    public function the_classification_of_one_country_is_never_read_by_a_rule_of_another(): void
    {
        $this->factOn($this->entity, LegalFactKey::TAX_CLASSIFICATION, ['classification' => 'invented_us', 'jurisdiction_code' => 'US']);
        // Recorded last, which is the one every rule used to read.
        $this->factOn($this->entity, LegalFactKey::TAX_CLASSIFICATION, ['classification' => 'invented_ae', 'jurisdiction_code' => 'AE'], '2025-06-01');

        foreach ([[$this->us, 'invented_us'], [$this->federal, 'invented_us'], [$this->wyoming, 'invented_us'], [$this->emirates, 'invented_ae'], [$this->dubai, 'invented_ae']] as [$place, $said]) {
            self::assertSame([['classed' => $said], []], $this->asked(['classed' => self::CLASSED], $place), $place->code);
        }

        $kuwait = $this->placeOnTheMap('KW', 'KW');
        self::assertSame([[], ['classed' => self::ELSEWHERE]], $this->asked(['classed' => self::CLASSED], $kuwait));

        // Said for no place in particular, it holds wherever nothing nearer is on record.
        $this->factOn($this->entity, LegalFactKey::TAX_CLASSIFICATION, ['classification' => 'invented_anywhere'], '2023-01-01');
        self::assertSame([['classed' => 'invented_anywhere'], []], $this->asked(['classed' => self::CLASSED], $kuwait));
        self::assertSame([['classed' => 'invented_us'], []], $this->asked(['classed' => self::CLASSED], $this->us));
    }

    #[Test]
    public function the_staff_of_a_country_are_not_the_staff_of_an_emirate_nor_the_other_way_round(): void
    {
        $this->factOn($this->entity, LegalFactKey::EMPLOYEE_COUNT, ['count' => 40, 'jurisdiction_code' => 'AE']);
        self::assertSame([['staff' => 40], []], $this->asked(['staff' => self::STAFF], $this->emirates));
        self::assertSame([[], ['staff' => self::ELSEWHERE]], $this->asked(['staff' => self::STAFF], $this->dubai));

        $only = $this->entityOf(null, ['name' => 'Example Components']);
        $this->factOn($only, LegalFactKey::EMPLOYEE_COUNT, ['count' => 4, 'jurisdiction_code' => 'AE-DU']);
        self::assertSame([[], ['staff' => self::ELSEWHERE]], $this->asked(['staff' => self::STAFF], $this->emirates, $only));
    }

    #[Test]
    public function a_list_takes_in_what_lies_inside_the_place_and_nothing_from_elsewhere(): void
    {
        $checked = ['provenance' => LegalFactKey::VERIFIED, 'verified_by' => $this->someone()->id, 'verified_at' => now()];

        foreach ([['farming', 'AE-DU'], ['printing', 'AE'], ['advice', null]] as [$code, $where]) {
            $this->factOn($this->entity, LegalFactKey::LICENSED_ACTIVITY, array_filter(['label' => 'Example '.$code, 'code' => $code, 'jurisdiction_code' => $where]), more: $checked);
        }

        // Nobody has checked this one, and it is about another country.
        $this->factOn($this->entity, LegalFactKey::LICENSED_ACTIVITY, ['label' => 'Example trade', 'code' => 'trade', 'jurisdiction_code' => 'US']);

        [$here, $gaps] = $this->asked(['does' => self::ACTIVITIES], $this->emirates);
        self::assertEqualsCanonicalizing(['farming', 'printing', 'advice'], $here['does']['members']);
        self::assertSame([], $gaps, 'what waits to be checked for another country holds nothing open here');

        [$there, $why] = $this->asked(['does' => self::ACTIVITIES], $this->us);
        self::assertSame([['advice'], ['does' => 'recorded_but_not_verified']], [$there['does']['members'], $why]);
    }

    #[Test]
    public function a_duty_is_left_open_and_says_why_where_the_classification_is_only_known_for_another_country(): void
    {
        $version = $this->approvedRule($this->federal, RuleOutcome::FILING_REQUIREMENT, ['form' => 'SYN-1', 'frequency' => 'year'],
            topic: 'corporate_tax', packCode: 'SYN.forms',
            expression: ['compare' => ['input' => 'classed', 'op' => '=', 'value' => 'invented_us']], inputs: ['classed' => self::CLASSED]);
        $this->entity->forceFill(['jurisdiction_id' => $this->federal->id])->save();
        $elsewhere = $this->factOn($this->entity, LegalFactKey::TAX_CLASSIFICATION, ['classification' => 'invented_us', 'jurisdiction_code' => 'AE']);

        $duty = $this->evaluated();
        self::assertSame('unknown', $duty->applicability);
        self::assertSame(['classed' => self::ELSEWHERE], $duty->applicability_reason['gaps']);
        $read = $this->within(fn () => LegalObligationContribution::query()->where('legal_obligation_id', $duty->id)->sole())->facts_read;
        self::assertSame([], $read[0]['fact_ids'], 'fact '.$elsewhere->id.' was not read, and is not named as what the answer rests on');
        self::assertTrue($this->within(fn () => EntityVerdict::of($this->entity, $version, '2026-12-23'))->isUnknown());

        $this->factOn($this->entity, LegalFactKey::TAX_CLASSIFICATION, ['classification' => 'invented_other', 'jurisdiction_code' => 'US']);
        self::assertTrue($this->within(fn () => EntityVerdict::of($this->entity, $version, '2026-12-23'))->isNo());
    }

    /** A call that names no place reads nothing recorded for one, and no rule may be put that way. */
    #[Test]
    public function every_caller_says_whose_rule_is_asking(): void
    {
        $unnamed = [];

        foreach ((new Finder)->files()->in(app_path())->name('*.php') as $file) {
            preg_match_all('/FactEvidence::(?:gather|rowsRead)\((?:[^()]|(\((?:[^()]|(?1))*\)))*\)/', $file->getContents(), $calls);

            foreach ($calls[0] as $call) {
                if (preg_match('/place: |, \$jurisdiction\)$/', $call) !== 1) {
                    $unnamed[] = $file->getRelativePathname().': '.$call;
                }
            }
        }

        self::assertSame([], $unnamed);
    }

    /**
     * @param  array<string, array<string, mixed>>  $declared
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function asked(array $declared, Jurisdiction $place, ?LegalEntity $entity = null): array
    {
        [$facts, $missing, $lacks] = $this->within(fn (): array => FactEvidence::gather($entity ?? $this->entity, $declared, CarbonImmutable::parse('2026-12-23'), place: $place->fresh()));
        self::assertSame([], $lacks, 'None of these is read out of the books.');

        return [$facts, $missing];
    }

    private function evaluated(): LegalObligation
    {
        return $this->within(function (): LegalObligation {
            app(ObligationEngine::class)->evaluateEntity($this->entity->fresh(), CarbonImmutable::parse('2026-12-23'));

            return LegalObligation::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->entity->id)->sole();
        });
    }

    private function within(callable $ask): mixed
    {
        return app(LegalEntityContext::class)->runUnscoped($ask);
    }
}
