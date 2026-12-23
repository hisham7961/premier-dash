<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Monitoring\Watch\DutyWatcher;
use App\Domain\Legal\Monitoring\Watch\Look;
use App\Domain\Legal\Monitoring\Watch\Sighting;
use App\Domain\Legal\Obligations\EarlierPeriods;
use App\Domain\Legal\Obligations\ObligationDesk;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Status\ComplianceScore;
use App\Domain\Legal\Status\StatusJudgement;
use App\Jobs\LookBackAtDuties;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/**
 * What earlier periods asked for is found once, by the law of then, and is said to have nothing
 * recorded about it: neither done nor missed. The place, its rule and the company are invented.
 */
final class EarlierPeriodsTest extends TestCase
{
    use BuildsAnApprovedRule;
    use LinksALegalEntity;
    use RefreshDatabase;

    private Jurisdiction $place;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 09:00:00');
        $this->seedPermissions();
        $this->place = Jurisdiction::query()->create([
            'code' => 'KW', 'level' => 'country', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت',
        ]);
        $this->entity = $this->legalEntity(null, ['jurisdiction_id' => $this->place->id, 'functional_currency' => 'KWD', 'formation_date' => '2019-04-01']);
    }

    #[Test]
    public function what_ended_since_the_rule_began_is_listed_and_said_to_have_nothing_recorded(): void
    {
        $this->quarterly();
        $this->look();

        // The quarter that is running is the nightly check's, and before 2026 there was no such rule.
        self::assertSame(['2026-Q1', '2026-Q2', '2026-Q3'], $this->duties()->pluck('period_key')->all());

        foreach ($this->duties() as $duty) {
            self::assertSame(['yes', LegalObligation::UNKNOWN, StatusJudgement::NOTHING_RECORDED], [$duty->applicability, $duty->compliance_status, $duty->status_because]);
            self::assertSame('2026-12-20', $duty->looked_back_on?->toDateString());
        }

        // In neither part of the share, and late for nobody.
        $counts = $this->inScope(static fn (): array => ComplianceScore::count(LegalObligation::query()));
        self::assertSame([3, 3], [$counts['applicable'], $counts['nothing_recorded']]);
        self::assertFalse($this->inScope(static fn () => ComplianceScore::of($counts, 1, 0))->isAvailable());
        self::assertSame(0, $this->inScope(static fn (): int => LegalObligation::query()->pastDueAt(CarbonImmutable::now())->count()));
    }

    #[Test]
    public function nothing_is_asked_for_before_the_company_was_formed(): void
    {
        $this->entity->forceFill(['formation_date' => '2026-05-10'])->save();
        $this->quarterly();
        $this->look();

        self::assertSame(['2026-Q2', '2026-Q3'], $this->duties()->pluck('period_key')->all());
    }

    #[Test]
    public function with_no_day_it_began_nothing_is_listed_and_that_is_said(): void
    {
        $this->entity->forceFill(['formation_date' => null])->save();
        $this->quarterly();
        $this->look();

        self::assertCount(0, $this->duties());
        self::assertSame(['nobody_recorded_when_it_began'], array_column($this->told()['gaps'], 'code'));
    }

    #[Test]
    public function it_is_done_once_and_again_only_when_something_it_was_read_from_has_changed(): void
    {
        $this->quarterly();
        $this->look();
        $earlier = fn (): bool => $this->inScope(fn (): bool => app(EarlierPeriods::class)->isDue($this->entity->refresh()));

        self::assertFalse($earlier());
        self::assertNull($this->inScope(fn () => app(EarlierPeriods::class)->look($this->entity)));

        $this->staff(12);
        self::assertTrue($earlier());
    }

    #[Test]
    public function what_somebody_takes_up_is_a_duty_like_any_other(): void
    {
        $this->quarterly();
        $this->look();
        $person = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        UserLegalEntityAccess::query()->create(['user_id' => $person->id, 'legal_entity_id' => $this->entity->id]);

        $taken = $this->duties()->first();
        [$after, $problems] = $this->inScope(static fn (): array => app(ObligationDesk::class)->assign($taken, $person, $person));

        self::assertSame([], $problems);
        self::assertNotSame(StatusJudgement::NOTHING_RECORDED, $after->fresh()->status_because);
        self::assertSame(2, $this->told()['nothing_recorded']);
    }

    #[Test]
    public function a_company_is_told_of_all_of_them_at_once(): void
    {
        $this->quarterly();
        $this->look();

        $seen = $this->inScope(fn () => app(DutyWatcher::class)->look(new Look($this->entity, [], '2026-12-20', '2026-12-01', '2026-12-31')));

        self::assertSame([[DutyWatcher::NOTHING_RECORDED, 3]], array_map(static fn (Sighting $one): array => [$one->code, $one->count()], $seen->found()));
    }

    #[Test]
    public function what_nobody_can_tell_of_then_is_counted_and_not_listed(): void
    {
        $this->quarterly(
            ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 10]],
            ['staff' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT, 'label' => 'Staff', 'label_ar' => 'الموظفون']],
        );
        $this->look();

        self::assertCount(0, $this->duties());
        self::assertSame([3, 0], [$this->told()['could_not_tell'], $this->told()['nothing_recorded']]);

        // Known since the middle of the year, so only of what ended after that.
        $this->staff(12, '2026-07-01');
        $this->look();
        self::assertSame(['2026-Q3'], $this->duties()->pluck('period_key')->all());
        self::assertSame(2, $this->told()['could_not_tell']);
    }

    /**
     * @param  array<string, mixed>  $expression
     * @param  array<string, mixed>  $inputs
     */
    private function quarterly(array $expression = ['always' => true], array $inputs = []): void
    {
        $this->approvedRule(
            $this->place, RuleOutcome::FILING_REQUIREMENT, ['form' => 'EXAMPLE-1', 'frequency' => 'quarter'],
            key: 'fixture.return', topic: 'licensing', packCode: 'FIX.licensing', expression: $expression, inputs: $inputs,
        );
    }

    private function staff(int $people, string $from = '2026-01-01'): void
    {
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT, 'value' => ['count' => $people],
            'provenance' => LegalFactKey::OBSERVED, 'effective_from' => $from, 'recorded_at' => now(),
        ]);
    }

    private function look(): void
    {
        app()->call([new LookBackAtDuties((int) $this->entity->id), 'handle']);
    }

    /** @return Collection<int, LegalObligation> */
    private function duties(): Collection
    {
        return LegalObligation::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->entity->id)->orderBy('period_start')->get();
    }

    /** @return array<string, mixed> */
    private function told(): array
    {
        return $this->inScope(fn (): array => EarlierPeriods::told($this->entity));
    }

    private function inScope(callable $ask): mixed
    {
        return app(LegalEntityContext::class)->runOnly((int) $this->entity->id, $ask);
    }
}
