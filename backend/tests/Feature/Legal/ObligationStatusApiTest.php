<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Status\StatusJudgement;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationOverride;
use App\Models\LegalSource;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Stringable;
use Tests\Support\LegalRuleHarness;
use Tests\TestCase;

/**
 * Whether a duty is met, over HTTP: who may see it, who may decide it, and what is never left out.
 */
final class ObligationStatusApiTest extends TestCase
{
    use LegalRuleHarness;
    use RefreshDatabase;

    private const MANAGER = [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 09:00:00');
    }

    /** @param  list<string>  $permissions */
    private function person(array $permissions = [Permissions::LEGAL_VIEW], ?LegalEntity $entity = null): User
    {
        $this->seedPermissions();
        $person = $this->userWith($permissions);

        UserLegalEntityAccess::query()->create([
            'user_id' => $person->id,
            'legal_entity_id' => ($entity ?? $this->entity())->id,
        ]);

        return $person;
    }

    private function owed(): LegalObligation
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        return $this->only();
    }

    private function takeBackThePack(): void
    {
        CountryPackVersion::query()->toBase()
            ->update(['withdrawn_at' => now(), 'withdrawal_reason' => 'The source was misread.']);
    }

    private static function on(LegalObligation $row, string $rest = ''): string
    {
        return '/api/v1/legal/obligations/'.$row->id.$rest;
    }

    // ── reading ─────────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function every_status_carries_its_rule_version_and_whether_anybody_stands_behind_it(): void
    {
        $row = $this->owed();
        $body = $this->actingAs($this->person())->getJson('/api/v1/legal/obligations')->assertOk()->json('data.0.status');

        self::assertSame(LegalObligation::PENDING, $body['status']);
        self::assertSame((int) $row->determined_rule_version_id, $body['rule_version']['id']);
        self::assertSame('in_force', $body['rule_approval_state']['code']);
        self::assertSame(LegalObligation::LABELS[LegalObligation::PENDING], $body['label']);
        self::assertNotSame('', $body['because']['ar']);
        self::assertNotNull($body['since']);

        // Taken back after the fact: the word changes and the version is still named.
        $this->takeBackThePack();

        $body = $this->actingAs($this->person())->getJson(self::on($row))->assertOk()->json('data.status');

        self::assertSame('withdrawn', $body['rule_approval_state']['code']);
        self::assertSame((int) $row->determined_rule_version_id, $body['rule_version']['id']);
    }

    #[Test]
    public function the_detail_says_what_separates_a_breach_from_a_risk_in_both_languages(): void
    {
        $row = $this->owed();

        $this->actingAs($this->person())->getJson(self::on($row))
            ->assertOk()
            ->assertJsonPath('meta.boundary.en', LegalObligation::BOUNDARY['en'])
            ->assertJsonPath('meta.boundary.ar', LegalObligation::BOUNDARY['ar'])
            ->assertJsonPath('data.evidence', [])
            ->assertJsonPath('data.escalations', [])
            // The rule can be followed to the text it quotes and to how far that text was checked.
            ->assertJsonPath('data.contributions.0.sources.0.source_version.source.name', LegalSource::query()->firstOrFail()->name)
            ->assertJsonPath('meta.rule_trust.is_stale', false)
            ->assertJsonPath('data.applies_because.code', 'its_conditions_are_met')
            ->assertJsonPath('data.contributions.0.applies_because.code', 'its_conditions_are_met');
    }

    #[Test]
    public function the_status_of_an_entity_out_of_reach_is_not_there(): void
    {
        $row = $this->owed();
        $stranger = $this->person(entity: $this->secondEntity());
        $entity = (int) $row->legal_entity_id;

        $listed = $this->actingAs($stranger)->getJson('/api/v1/legal/status')->assertOk()->json('data.entities');
        self::assertNotContains($entity, array_column($listed, 'id'));

        foreach (['', '/missing', '/uncovered'] as $rest) {
            $this->actingAs($stranger)->getJson('/api/v1/legal/status/'.$entity.$rest)->assertNotFound();
        }

        $kept = LegalObligationEvaluation::query()->withoutLegalEntityScope()->firstOrFail();
        $this->actingAs($stranger)->getJson(self::on($row, '/evaluations'))->assertNotFound();
        $this->actingAs($stranger)->getJson(self::on($row, '/evaluations/'.$kept->id.'/replay'))->assertNotFound();
    }

    #[Test]
    public function every_entity_in_reach_has_a_line_of_its_own(): void
    {
        $row = $this->owed();
        $other = $this->secondEntity();
        $reader = $this->person();
        UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => $other->id]);

        $lines = collect($this->actingAs($reader)->getJson('/api/v1/legal/status')->assertOk()->json('data.entities'))->keyBy('id');

        self::assertSame(1, $lines[$row->legal_entity_id]['counts']['applicable']);
        self::assertSame(0, $lines[$other->id]['counts']['total']);
        self::assertSame(Metric::UNAVAILABLE, $lines[$other->id]['score']['state'], 'nothing owed on record is not a share of nought');
    }

    #[Test]
    public function the_status_needs_legal_view(): void
    {
        $row = $this->owed();
        $nobody = $this->person([Permissions::DASHBOARD_VIEW]);

        $this->actingAs($nobody)->getJson('/api/v1/legal/status')->assertForbidden();
        $this->actingAs($nobody)->getJson('/api/v1/legal/status/'.$row->legal_entity_id)->assertForbidden();
    }

    #[Test]
    public function an_entity_is_reported_with_what_is_wrong_first_and_every_figure_traced(): void
    {
        $row = $this->owed();
        $manager = $this->person(self::MANAGER);

        $this->actingAs($manager)->postJson(self::on($row, '/evidence'), [
            'kind' => LegalObligationEvidence::EXTERNAL_REFERENCE,
            'reference' => 'NOTICE-77',
            'shows' => LegalObligationEvidence::FAILURE,
            'provenance' => LegalObligationEvidence::OBSERVED,
            'occurred_on' => '2026-12-19',
        ])->assertCreated();

        $evidence = LegalObligationEvidence::query()->withoutLegalEntityScope()->firstOrFail();
        $this->actingAs($manager)->postJson(self::on($row, '/evidence/'.$evidence->id.'/accept'))->assertOk()
            ->assertJsonPath('data.status.status', LegalObligation::NON_COMPLIANT);

        $body = $this->actingAs($this->person())->getJson('/api/v1/legal/status/'.$row->legal_entity_id)->assertOk()->json('data');

        self::assertSame('confirmed_critical', array_key_first($body));
        self::assertSame((int) $row->id, $body['confirmed_critical']['items'][0]['id']);
        self::assertSame(1, $body['counts'][LegalObligation::NON_COMPLIANT]);
        self::assertSame(1, $this->actingAs($this->person())->getJson('/api/v1/legal/status')->json('data.entities.0.confirmed'));

        $line = $body['rows'][0];
        self::assertSame((int) $evidence->id, $line['rests_on']['id']);
        self::assertSame('stands', $line['rests_on']['standing']['code']);
        self::assertSame(1, $line['rests_on']['freshness']['age_days']);
        self::assertSame((int) $row->determined_rule_version_id, $line['rule_version']['id']);
        self::assertArrayNotHasKey('reference', $line['rests_on'], 'what the evidence says is read on the obligation');
        self::assertStringNotContainsString('NOTICE-77', (string) json_encode($body));
    }

    #[Test]
    public function an_obligation_blocked_by_two_absent_facts_names_both(): void
    {
        $this->activeFilingRule(['all' => [
            ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
            ['in' => ['input' => 'activity', 'values' => ['cosmetics']]],
        ]]);
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());
        $row = $this->only();

        self::assertSame(LegalObligation::UNKNOWN, $row->compliance_status);

        $reader = $this->person();
        $register = $this->actingAs($reader)->getJson('/api/v1/legal/status/'.$row->legal_entity_id.'/missing')->assertOk()->json('data');

        self::assertSame(1, $register['obligations_unknown']);
        self::assertSame(2, $register['pieces_missing']);
        self::assertEqualsCanonicalizing(['staff', 'activity'], array_column($register['items'], 'input'));

        foreach ($register['items'] as $item) {
            self::assertNotSame('', $item['remediation']['en']);
            self::assertNotSame('', $item['remediation']['ar']);
            self::assertStringNotContainsString('monitoring.', $item['why']['en'].$item['why']['ar'].$item['remediation']['en']);
            self::assertSame((int) $row->id, $item['obligations'][0]['id']);
        }

        // Named as the rule names it, so that nobody is sent to look for an input's code.
        self::assertSame(['en' => 'Staff', 'ar' => 'الموظفون'], collect($register['items'])->firstWhere('input', 'staff')['called']);

        $report = $this->actingAs($reader)->getJson('/api/v1/legal/status/'.$row->legal_entity_id)->assertOk()->json('data');
        self::assertSame(1, $report['counts'][LegalObligation::UNKNOWN]);
        self::assertSame([$row->topic], $report['topics']);
        self::assertCount(2, $report['rows'][0]['missing']);
    }

    #[Test]
    public function an_obligation_with_no_approved_rule_is_uncovered_not_compliant(): void
    {
        $row = $this->owed();
        $manager = $this->person(self::MANAGER);
        $this->actingAs($manager)->postJson(self::on($row, '/evidence'), [
            'kind' => LegalObligationEvidence::FILING_RECEIPT, 'reference' => 'RCPT-1', 'mark_compliant' => true,
        ])->assertCreated();

        $this->takeBackThePack();
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(StatusJudgement::RULE_WITHDRAWN, $this->only()->status_because);

        $reader = $this->person();
        $register = $this->actingAs($reader)->getJson('/api/v1/legal/status/'.$row->legal_entity_id.'/uncovered')->assertOk()->json('data');

        self::assertSame((int) $row->id, $register['obligations'][0]['id']);
        self::assertSame('withdrawn', $register['obligations'][0]['rule_approval_state']['code']);

        $score = $this->actingAs($reader)->getJson('/api/v1/legal/status/'.$row->legal_entity_id)->assertOk()->json('data.score');

        self::assertSame(0, $score['meta']['numerator']);
        self::assertSame(1, $score['meta']['denominator']);
        self::assertSame(1, $score['meta']['uncovered']);
        self::assertStringContainsString('nobody stands behind', $score['basis']);
    }

    #[Test]
    public function a_country_with_no_rules_lists_every_subject_as_uncovered_and_has_no_score(): void
    {
        $row = $this->owed();
        $other = $this->secondEntity();
        $country = Jurisdiction::query()->create([
            'code' => 'ZZ', 'level' => 'country', 'country_code' => 'ZZ', 'name' => 'Nowhere Yet',
            'name_ar' => 'بلا قواعد', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $other->forceFill(['jurisdiction_id' => $country->id])->save();

        $body = $this->actingAs($this->person(entity: $other))->getJson('/api/v1/legal/status/'.$other->id)->assertOk()->json('data');

        self::assertSame('unavailable', $body['score']['state']);
        self::assertSame(0, $body['uncovered']['jurisdictions'][0]['topics_covered']);
        self::assertSame('no_approved_rules', $body['uncovered']['jurisdictions'][0]['topics'][0]['why']);

        // The covered country, over the same year, has the one subject its pack speaks about.
        $covered = $this->actingAs($this->person())->getJson('/api/v1/legal/status/'.$row->legal_entity_id)->assertOk()->json('data.uncovered');
        self::assertSame(1, $covered['jurisdictions'][0]['topics_covered']);
        self::assertNotContains('value_added_tax', array_column($covered['jurisdictions'][0]['topics'], 'topic'));
    }

    // ── deciding on evidence ────────────────────────────────────────────────────────────────────

    #[Test]
    public function evidence_put_forward_waits_for_somebody_and_the_status_waits_with_it(): void
    {
        $row = $this->owed();
        $manager = $this->person(self::MANAGER);

        $this->actingAs($manager)->postJson(self::on($row, '/evidence'), [
            'kind' => LegalObligationEvidence::FILING_RECEIPT, 'reference' => 'RCPT-9', 'valid_until' => '2027-12-31',
        ])->assertCreated()->assertJsonPath('data.status.status', LegalObligation::UNDER_REVIEW);

        self::assertSame(1, Approval::query()->withoutGlobalScopes()->where('subject_type', 'legal_obligation_evidence')->count(), 'it reaches whoever decides');

        $evidence = LegalObligationEvidence::query()->withoutLegalEntityScope()->firstOrFail();

        // A reader may look at it and not decide on it.
        $this->actingAs($this->person())->postJson(self::on($row, '/evidence/'.$evidence->id.'/accept'))->assertForbidden();
        $this->actingAs($manager)->postJson(self::on($row, '/evidence/'.$evidence->id.'/reject'), ['reason' => ' '])->assertStatus(422);

        $this->actingAs($manager)->postJson(self::on($row, '/evidence/'.$evidence->id.'/accept'), ['note' => 'Read against the period.'])
            ->assertOk()
            ->assertJsonPath('data.review_state', LegalObligationEvidence::ACCEPTED)
            ->assertJsonPath('data.status.status', LegalObligation::COMPLIANT);

        $this->actingAs($manager)->getJson(self::on($row))->assertOk()
            ->assertJsonPath('data.evidence.0.standing.code', 'stands')
            ->assertJsonPath('data.evidence.0.accepted_by_its_recorder', true)
            ->assertJsonPath('data.evidence.0.freshness.running_out', false);

        $this->actingAs($manager)->postJson(self::on($row, '/evidence/'.$evidence->id.'/withdraw'), ['reason' => 'It was another quarter.'])
            ->assertOk()
            ->assertJsonPath('data.status.status', LegalObligation::PENDING);
    }

    #[Test]
    public function a_refusal_says_why_in_both_languages(): void
    {
        $row = $this->owed();
        $manager = $this->person(self::MANAGER);

        $this->actingAs($manager)->postJson(self::on($row, '/evidence'), ['kind' => LegalObligationEvidence::ATTESTATION, 'reference' => 'A call'])->assertCreated();
        $evidence = LegalObligationEvidence::query()->withoutLegalEntityScope()->firstOrFail();
        $this->actingAs($manager)->postJson(self::on($row, '/evidence/'.$evidence->id.'/reject'), ['reason' => 'It proves nothing.'])->assertOk();

        $again = $this->actingAs($manager)->postJson(self::on($row, '/evidence/'.$evidence->id.'/accept'))->assertStatus(422)->json();

        self::assertSame(['evidence_is_rejected'], $again['problems']);
        self::assertSame('This evidence was already refused.', $again['refusals'][0]['en']);
        self::assertNotSame($again['refusals'][0]['en'], $again['refusals'][0]['ar']);
    }

    #[Test]
    public function a_legal_hold_is_placed_and_lifted_with_a_reason(): void
    {
        $row = $this->owed();
        $manager = $this->person(self::MANAGER);
        $this->actingAs($manager)->postJson(self::on($row, '/evidence'), ['kind' => LegalObligationEvidence::ATTESTATION, 'reference' => 'A letter'])->assertCreated();
        $id = (int) LegalObligationEvidence::query()->withoutLegalEntityScope()->firstOrFail()->id;

        $this->actingAs($manager)->postJson(self::on($row, "/evidence/{$id}/hold"), [])->assertStatus(422);
        $this->actingAs($manager)->postJson(self::on($row, "/evidence/{$id}/hold"), ['reason' => 'A dispute is open.'])
            ->assertOk()->assertJsonPath('data.legal_hold', true);
        $this->actingAs($manager)->getJson(self::on($row))->assertJsonPath('data.evidence.0.legal_hold_reason', 'A dispute is open.');
        $this->actingAs($manager)->postJson(self::on($row, "/evidence/{$id}/release"), ['reason' => 'It was settled.'])
            ->assertOk()->assertJsonPath('data.legal_hold', false);

        self::assertNotNull($this->refused(fn () => DB::table('legal_obligation_evidence')->where('id', $id)
            ->update(['legal_hold' => true, 'legal_hold_reason' => null])));
    }

    // ── a person's judgement ────────────────────────────────────────────────────────────────────

    #[Test]
    public function an_override_cannot_be_saved_without_a_reason(): void
    {
        $row = $this->owed();
        $manager = $this->person(self::MANAGER);

        foreach ([[], ['override_reason' => ''], ['override_reason' => '   ']] as $said) {
            $this->actingAs($manager)->postJson(self::on($row, '/overrides'), ['judged_as' => LegalObligation::AT_RISK] + $said)
                ->assertStatus(422)->assertJsonValidationErrors('override_reason');
        }

        self::assertSame(0, LegalObligationOverride::query()->withoutLegalEntityScope()->count());

        // And neither a clean bill nor a duty that is not one can be asked for at all.
        foreach ([LegalObligation::COMPLIANT, LegalObligation::NOT_APPLICABLE] as $forbidden) {
            $this->actingAs($manager)->postJson(self::on($row, '/overrides'), [
                'judged_as' => $forbidden, 'override_reason' => 'Because it would look better.',
            ])->assertStatus(422)->assertJsonValidationErrors('judged_as');
        }
    }

    #[Test]
    public function an_override_takes_a_reason_an_approval_and_a_recent_sign_in(): void
    {
        $row = $this->owed();
        $manager = $this->person(self::MANAGER);

        $asked = $this->actingAs($manager)->postJson(self::on($row, '/overrides'), [
            'judged_as' => LegalObligation::AT_RISK, 'override_reason' => 'The return is late at the accountant.',
        ])->assertCreated()->json('data');

        self::assertSame(LegalObligation::PENDING, $asked['status']['status'], 'asking changes nothing');
        self::assertSame((int) $manager->id, (int) LegalObligationOverride::query()->withoutLegalEntityScope()->firstOrFail()->overridden_by_user_id);

        $path = self::on($row, '/overrides/'.$asked['override']['id'].'/approve');
        $this->actingAs($manager)->postJson($path)->assertForbidden();

        $approver = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS]);
        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenOf($approver, confirmed: false))->postJson($path)
            ->assertStatus(403)->assertJsonPath('error', 'reauth_required');
        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenOf($approver, confirmed: true))->postJson($path)->assertOk()
            ->assertJsonPath('data.status.status', LegalObligation::AT_RISK)
            ->assertJsonPath('data.status.worked_out_status', LegalObligation::PENDING)
            ->assertJsonPath('data.status.because.code', 'an_approved_override')
            ->assertJsonPath('data.status.override.overridden_from', LegalObligation::PENDING);
    }

    #[Test]
    public function a_judgement_in_place_of_the_status_reaches_the_security_log(): void
    {
        $row = $this->owed();
        $written = [];
        Log::shouldReceive('channel')->with('security')->andReturnUsing(function () use (&$written): LoggerInterface {
            return new class($written) extends AbstractLogger
            {
                /** @param  list<array{string, array<string, mixed>}>  $written */
                public function __construct(private array &$written) {}

                public function log($level, string|Stringable $message, array $context = []): void
                {
                    $this->written[] = [(string) $message, $context];
                }
            };
        });
        Log::shouldReceive('info', 'debug', 'warning')->andReturnNull();

        $this->actingAs($this->person(self::MANAGER))->postJson(self::on($row, '/overrides'), [
            'judged_as' => LegalObligation::AT_RISK, 'override_reason' => 'The return is late at the accountant.',
        ])->assertCreated();

        $line = collect($written)->firstWhere(0, 'legal.obligation_override_requested');
        self::assertNotNull($line, 'It was not written to the security log.');
        self::assertArrayHasKey('audit_id', $line[1]);
    }

    /**
     * At eleven at night where the duty is owed, its last day is not over yet, whatever day it is
     * on the server or in the business's own zone; an hour later it is.
     */
    #[Test]
    public function a_duty_is_late_by_the_day_it_is_where_it_is_owed(): void
    {
        $row = $this->owed();
        $this->jurisdiction()->forceFill(['timezone' => 'Asia/Dubai'])->save();
        LegalObligation::query()->toBase()->where('id', $row->id)
            ->update(['due_on' => '2027-01-28', 'due_timezone' => 'Asia/Dubai', 'due_rule_version_id' => $row->determined_rule_version_id]);
        $reader = $this->person();

        foreach ([['2027-01-28 19:00:00', false, '2027-01-28'], ['2027-01-28 20:30:00', true, '2027-01-29']] as [$utc, $late, $day]) {
            $this->travelTo($utc.' UTC');

            $listed = $this->actingAs($reader)->getJson('/api/v1/legal/obligations')->assertOk()->json('data.0');
            self::assertSame($late, $listed['is_overdue'], $utc);
            self::assertSame(
                $day,
                $this->actingAs($reader)->getJson('/api/v1/legal/status/'.$this->entity()->id)->assertOk()->json('data.today'),
            );
        }
    }

    private function tokenOf(User $user, bool $confirmed): string
    {
        $plain = $user->createToken('Test device', ['*'])->plainTextToken;
        PersonalAccessToken::findToken($plain)?->forceFill(['reauth_confirmed_at' => $confirmed ? now() : null])->save();

        return $plain;
    }

    #[Test]
    public function no_route_takes_a_status_for_an_obligation(): void
    {
        $row = $this->owed();
        $manager = $this->person([...self::MANAGER, Permissions::LEGAL_APPROVE_ACTIONS]);

        foreach (['compliance_status', 'status', 'computed_status'] as $field) {
            foreach (['/evidence', '/close', '/assign', '/progress', '/escalate', '/overrides'] as $rest) {
                $this->actingAs($manager)->postJson(self::on($row, $rest), [$field => LegalObligation::COMPLIANT]);
            }
        }

        self::assertSame(LegalObligation::PENDING, $this->only()->compliance_status);

        // Nor does any request in the module declare one, so a field added later is caught here.
        foreach (glob(app_path('Http/Controllers/Api/V1/Legal/*Obligation*.php')) ?: [] as $file) {
            self::assertDoesNotMatchRegularExpression(
                "/'(compliance_status|computed_status)' => \\[/",
                (string) file_get_contents($file),
                basename($file).' takes a status from a caller',
            );
        }
    }

    // ── the work ────────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_duty_is_given_only_to_somebody_who_may_read_it(): void
    {
        $row = $this->owed();
        $manager = $this->person(self::MANAGER);
        $colleague = $this->person();
        $this->seedPermissions();
        $outside = $this->userWith([Permissions::LEGAL_VIEW]);
        $elsewhere = $this->person([Permissions::DASHBOARD_VIEW]);
        $left = $this->person();
        $left->forceFill(['is_active' => false])->save();

        foreach ([
            [$outside, WorkHolder::NOT_THIS_ENTITY],
            [$elsewhere, WorkHolder::NO_LEGAL_ACCESS],
            [$left, WorkHolder::NO_ACCOUNT],
        ] as [$person, $why]) {
            $this->actingAs($manager)->postJson(self::on($row, '/assign'), ['owner_id' => $person->id])
                ->assertStatus(422)->assertJsonPath('problems.0', $why);
        }

        $people = '/api/v1/legal/tasks/people?kind=obligation_filing&entity='.$row->legal_entity_id;
        $offered = $this->actingAs($manager)->getJson($people)->assertOk()->json('data');
        self::assertContains((int) $colleague->id, array_column($offered, 'id'));
        self::assertNotContains((int) $outside->id, array_column($offered, 'id'));
        $this->actingAs($colleague)->getJson($people)->assertForbidden();

        $this->actingAs($manager)->postJson(self::on($row, '/assign'), ['owner_id' => $colleague->id, 'note' => 'Yours this quarter.'])
            ->assertOk()->assertJsonPath('data.owner_id', (int) $colleague->id)->assertJsonPath('data.lifecycle_state', LegalObligation::ASSIGNED);

        $trail = AuditLog::query()->where('action', 'legal.obligation_assigned')->firstOrFail();
        self::assertSame((int) $manager->id, (int) $trail->user_id);
        self::assertEquals(['from' => null, 'to' => (int) $colleague->id], $trail->changes['owner_id']);
    }

    #[Test]
    public function work_moves_one_step_at_a_time_and_says_nothing_about_the_status(): void
    {
        $row = $this->owed();
        $manager = $this->person(self::MANAGER);
        $go = fn (string $state) => $this->actingAs($manager)->postJson(self::on($row, '/progress'), ['lifecycle_state' => $state]);

        $go(LegalObligation::SUBMITTED)->assertStatus(422);
        $go(LegalObligation::IN_PROGRESS)->assertOk();
        $go(LegalObligation::SUBMITTED)->assertOk()->assertJsonPath('data.status.status', LegalObligation::PENDING);
        $go(LegalObligation::REJECTED)->assertOk()->assertJsonPath('data.status.status', LegalObligation::PENDING);
        $go(LegalObligation::CLOSED)->assertStatus(422)->assertJsonPath('problems.0', 'the_work_cannot_go_there_from_here:rejected>closed');
    }

    #[Test]
    public function only_the_person_who_was_asked_to_step_in_can_answer(): void
    {
        $row = $this->owed();
        $manager = $this->person(self::MANAGER);
        $asked = $this->person();

        $this->actingAs($manager)->postJson(self::on($row, '/escalate'), ['raised_to' => $asked->id])->assertStatus(422);
        $this->actingAs($manager)->postJson(self::on($row, '/escalate'), ['raised_to' => $asked->id, 'reason' => 'The date is close.'])->assertOk();
        $this->actingAs($manager)->postJson(self::on($row, '/escalate'), ['raised_to' => $asked->id, 'reason' => 'Again.'])
            ->assertStatus(422)->assertJsonPath('problems.0', 'they_were_already_asked');

        $entry = $this->actingAs($manager)->getJson(self::on($row))->json('data.escalations.0');
        self::assertSame($asked->name, $entry['raised_to']);
        self::assertNull($entry['answered_at']);

        $answer = self::on($row, '/escalations/'.$entry['id'].'/answer');
        $this->actingAs($manager)->postJson($answer)->assertStatus(422)->assertJsonPath('problems.0', 'somebody_else_was_asked');
        $this->actingAs($asked)->postJson($answer)->assertOk();
        $this->actingAs($asked)->postJson($answer)->assertStatus(422)->assertJsonPath('problems.0', 'it_was_already_answered');
    }

    #[Test]
    public function an_obligation_cannot_be_closed_without_a_reason(): void
    {
        $row = $this->owed();
        $manager = $this->person(self::MANAGER);

        $this->actingAs($manager)->postJson(self::on($row, '/close'), ['reason' => '  '])->assertStatus(422);
        self::assertNotSame(LegalObligation::CLOSED, $this->only()->lifecycle_state);

        $this->actingAs($manager)->postJson(self::on($row, '/close'), ['reason' => 'The entity left the country.'])->assertOk();
        self::assertSame(1, AuditLog::query()->where('action', 'legal.obligation_closed')->count(), 'said once, by the one place that closes');
    }

    // ── history ─────────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_history_of_an_obligation_can_be_read_and_worked_out_again_without_showing_what_was_read(): void
    {
        $row = $this->owed();
        $reader = $this->person();

        $entries = $this->actingAs($reader)->getJson(self::on($row, '/evaluations'))->assertOk()->json('data');
        self::assertSame(LegalObligationEvaluation::FIRST, $entries[0]['cause']);
        self::assertSame(LegalObligation::PENDING, $entries[0]['status']);

        $answer = $this->actingAs($reader)->getJson(self::on($row, '/evaluations/'.$entries[0]['id'].'/replay'))->assertOk();
        $answer->assertJsonPath('data.verdict', 'same')->assertJsonPath('data.status', LegalObligation::PENDING);

        self::assertStringNotContainsString('inputs_sealed', $answer->getContent());
        self::assertStringNotContainsString('"count":7', $answer->getContent());
        self::assertNotSame($answer->json('data.said.en'), $answer->json('data.said.ar'));
    }
}
