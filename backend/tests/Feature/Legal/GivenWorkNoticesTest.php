<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Cases\CaseFile;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligationEscalation;
use App\Models\LegalRuleVersion;
use App\Models\Notification;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\LinksALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/** Whoever is given a duty, a piece of work, a risk or a case, or is asked to step in, is told of it, and nobody else is. */
final class GivenWorkNoticesTest extends TestCase
{
    use BuildsAnApprovedRule;
    use LinksALegalEntity;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private const DUTIES = '/api/v1/legal/obligations/';

    private Company $first;

    private Company $second;

    private Jurisdiction $place;

    private LegalEntity $entity;

    private User $manager;

    private User $holder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->place = Jurisdiction::query()->create([
            'code' => 'KW', 'level' => 'country', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت', 'timezone' => 'Asia/Kuwait',
        ]);
        $this->entity = $this->legalEntity($this->first, ['name' => 'Fixture Trading Co', 'name_ar' => 'شركة اختبارية للتجارة', 'jurisdiction_id' => $this->place->id]);
        $this->manager = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [(int) $this->first->id]);
        $this->holder = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->first->id]);
        Queue::fake();
    }

    /** A duty has a day only because a rule gives it one. */
    private function dated(): LegalRuleVersion
    {
        return $this->approvedRule($this->place, RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_months' => 2], key: 'vat.due', packCode: 'KW.vat');
    }

    private function tell(): void
    {
        $this->artisan('notifications:evaluate --type='.NotificationTypes::LEGAL_WORK_GIVEN)->assertSuccessful();
    }

    /** @return list<array{int, string, int}> whom, what and at which level */
    private function told(): array
    {
        return Notification::query()->orderBy('id')->get()
            ->map(static fn (Notification $n): array => [(int) $n->user_id, $n->data['given'], (int) $n->level])->all();
    }

    #[Test]
    public function whoever_is_given_a_duty_is_told_once_and_silence_climbs_only_where_no_day_will_ask_again(): void
    {
        $undated = $this->duty($this->entity, $this->place, null, null);
        $dated = $this->duty($this->entity, $this->place, $this->dated(), '2027-05-31');
        $own = $this->duty($this->entity, $this->place, null, null);

        foreach ([[$undated, $this->holder], [$dated, $this->holder], [$own, $this->manager]] as [$duty, $to]) {
            $this->actingAs($this->manager)->postJson(self::DUTIES.$duty->id.'/assign', ['owner_id' => $to->id, 'note' => 'About Saffron.'])->assertOk();
        }

        $this->tell();
        $this->tell();
        self::assertSame([[$this->holder->id, 'duty', 1], [$this->holder->id, 'duty', 1]], $this->told());

        $said = Notification::query()->orderBy('id')->firstOrFail();
        self::assertSame('/legal/status/'.$undated->id.'?entity='.$this->entity->id, $said->deep_link);
        self::assertStringContainsString((string) $this->manager->name, (string) $said->body);
        self::assertStringNotContainsString('Saffron', (string) json_encode($said->toArray()));

        $this->travel(49)->hours();
        $this->artisan('notifications:escalate')->assertSuccessful();
        self::assertSame([[$this->manager->id, 'duty', 2]], array_slice($this->told(), 2));
        self::assertSame((int) $undated->id, Notification::query()->where('level', 2)->sole()->data['record_id']);
    }

    #[Test]
    public function whoever_is_asked_to_step_in_is_told_and_answers_by_taking_the_notice_on(): void
    {
        $duty = $this->duty($this->entity, $this->place, $this->dated(), '2027-01-31');
        $this->actingAs($this->manager)->postJson(self::DUTIES.$duty->id.'/escalate', ['raised_to' => $this->holder->id, 'reason' => 'Saffron has not answered.'])->assertOk();
        $this->tell();

        $said = Notification::query()->sole();
        self::assertSame([[$this->holder->id, 'step_in', 1]], $this->told());
        self::assertStringNotContainsString('Saffron', (string) json_encode($said->toArray()));

        // Nobody else can answer for them: the notice is not there for anybody but them.
        $this->actingAs($this->manager)->postJson("/api/v1/notifications/{$said->id}/acknowledge")->assertNotFound();
        $this->actingAs($this->holder)->postJson("/api/v1/notifications/{$said->id}/acknowledge")->assertOk();

        $request = LegalObligationEscalation::query()->withoutLegalEntityScope()->sole();
        self::assertSame((int) $this->holder->id, (int) $request->answered_by);

        $this->travel(49)->hours();
        $this->artisan('notifications:escalate')->assertSuccessful();
        self::assertSame(1, Notification::query()->count());
    }

    /** What a risk or a case is about can name anybody, so its notice says that there is one and the page says what. */
    #[Test]
    public function whoever_answers_for_a_risk_or_a_case_is_told_without_what_it_is_about_and_nobody_after_them(): void
    {
        $about = ['legal_entity_id' => $this->entity->id, 'title' => 'Saffron', 'title_ar' => 'زعفران', 'description' => 'Saffron', 'description_ar' => 'زعفران', 'responsible_user_id' => $this->holder->id];
        $this->app->make(LegalEntityContext::class)->resolve($this->manager->fresh());
        [$risk, $wrong] = $this->app->make(RiskRegister::class)->record($about + [
            'severity' => RiskVocabulary::HIGH, 'likelihood' => RiskVocabulary::LIKELY, 'provenance' => 'observed', 'detected_on' => '2026-12-12',
        ], $this->manager);
        [$case, $also] = $this->app->make(CaseFile::class)->open($about + [
            'type' => CaseVocabulary::TYPES[0], 'forum' => CaseVocabulary::BETWEEN_THE_PARTIES, 'posture' => CaseVocabulary::POSTURES[0],
        ], $this->manager);
        [$own, $either] = $this->app->make(RiskRegister::class)->record(['responsible_user_id' => $this->manager->id] + $about + [
            'severity' => RiskVocabulary::LOW, 'likelihood' => RiskVocabulary::LIKELY, 'provenance' => 'observed', 'detected_on' => '2026-12-12',
        ], $this->manager);
        self::assertSame([[], [], []], [$wrong, $also, $either]);

        $this->tell();
        $this->tell();
        self::assertSame([[$this->holder->id, 'risk', 1], [$this->holder->id, 'case', 1]], $this->told());
        self::assertSame(['/legal/risks/'.$risk->id.'?entity='.$this->entity->id, '/legal/cases/'.$case->id.'?entity='.$this->entity->id], Notification::query()->orderBy('id')->pluck('deep_link')->all());

        $said = (string) json_encode(Notification::query()->get()->toArray(), JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('Saffron', $said);
        self::assertStringNotContainsString('زعفران', $said);

        // Its silence does not climb: whoever gives work out is not told whose dispute it is.
        $this->travel(49)->hours();
        $this->artisan('notifications:escalate')->assertSuccessful();
        self::assertSame(2, Notification::query()->count());
    }

    /** Work about a company's books was given to somebody who has since lost that company. */
    #[Test]
    public function work_about_a_company_is_told_only_to_somebody_who_may_still_open_it(): void
    {
        foreach ([$this->first, $this->second] as $company) {
            Task::query()->withoutGlobalScopes()->create([
                'scope_kind' => Task::SCOPE_COMPANY, 'company_id' => $company->id, 'kind' => Task::AUDIT_REVIEW,
                'subject_type' => $company->getMorphClass(), 'subject_id' => $company->id,
                'title' => 'Look at what the checks found', 'state' => Task::OPEN, 'created_by' => $this->manager->id,
                'assigned_to' => $this->holder->id, 'assigned_by' => $this->manager->id, 'assigned_at' => now(),
            ]);
        }

        $this->tell();
        $said = Notification::query()->sole();
        self::assertSame([$this->holder->id, (int) $this->first->id, null], [(int) $said->user_id, (int) $said->company_id, $said->legal_entity_id]);
    }

    /** An entity is reached by holding either of its two companies, and that is not holding the books of the other. */
    #[Test]
    public function work_about_one_of_an_entitys_companies_is_told_only_to_somebody_who_may_still_open_that_one(): void
    {
        $this->linkCompany($this->entity, $this->second);
        $both = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->first->id, (int) $this->second->id]);

        foreach ([$this->holder, $both] as $holder) {
            Task::query()->withoutGlobalScopes()->create([
                'scope_kind' => Task::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->entity->id, 'company_id' => $this->second->id,
                'kind' => Task::GENERAL, 'title' => 'Count the saffron', 'state' => Task::OPEN, 'target_on' => '2026-12-27',
                'created_by' => $this->manager->id, 'assigned_to' => $holder->id, 'assigned_by' => $this->manager->id, 'assigned_at' => now(),
            ]);
        }

        // That it was given to them, and that its day is a week away.
        $this->tell();
        $this->artisan('notifications:evaluate --type='.NotificationTypes::LEGAL_DEADLINE_APPROACHING)->assertSuccessful();
        self::assertSame(
            [[(int) $both->id, NotificationTypes::LEGAL_WORK_GIVEN], [(int) $both->id, NotificationTypes::LEGAL_DEADLINE_APPROACHING]],
            Notification::query()->orderBy('id')->get()->map(static fn (Notification $said): array => [(int) $said->user_id, $said->type])->all(),
        );
        $this->actingAs($both)->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', 2);

        // Told yesterday, and the company is gone since. The entity is still theirs.
        $both->companies()->detach($this->second->id);
        $this->actingAs(User::query()->findOrFail($both->id))->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', 0);
    }
}
