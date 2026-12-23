<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\SourceRegistry;
use App\Models\Approval;
use App\Models\Company;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceVersion;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\LinksALegalEntity;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\WatchesALegalSource;
use Tests\TestCase;

/**
 * How far a rule can be relied on today: what this platform knew on a day, whether the text it
 * quotes is still being read, whether another rule says otherwise, and who has signed for the file.
 */
final class RuleStandingTest extends TestCase
{
    use BuildsASale;
    use LinksALegalEntity;
    use RefreshDatabase;
    use SupersedesAnApprovedRule;
    use WatchesALegalSource;

    private Jurisdiction $place;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 09:00:00');
        $this->allowTheNetwork();
        $this->place = Jurisdiction::query()->create([
            'code' => 'KW', 'level' => 'country', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    /** @param  list<string>  $permissions */
    private function person(array $permissions = [Permissions::LEGAL_VIEW], ?LegalEntity $entity = null): User
    {
        $this->seedPermissions();
        $person = $this->userWith($permissions);

        if ($entity !== null) {
            UserLegalEntityAccess::query()->create(['user_id' => $person->id, 'legal_entity_id' => $entity->id]);
        }

        return $person;
    }

    private function rate(string $rate, string $key = 'vat.standard', string $pack = 'KW.vat', bool $publish = true, string $tax = 'vat'): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->place, RuleOutcome::RATE, ['rate' => $rate, 'unit' => 'percent', 'tax' => $tax],
            key: $key, packCode: $pack, publish: $publish,
        );
    }

    private function sourceBehind(LegalRuleVersion $version): LegalSource
    {
        return LegalSource::query()->whereIn('id', DB::table('legal_source_versions')
            ->join('legal_rule_version_sources as cited', 'cited.legal_source_version_id', '=', 'legal_source_versions.id')
            ->where('cited.legal_rule_version_id', $version->id)->pluck('legal_source_id'))->sole();
    }

    // ── what was known on a day ──────────────────────────────────────────────────────────────────

    #[Test]
    public function the_law_on_a_day_and_what_was_known_of_it_that_day_are_two_answers(): void
    {
        $this->travelTo('2026-03-01 09:00:00');
        $old = $this->rate('5');
        // In December somebody learns that the rate had been nine since January.
        $this->travelTo('2026-12-10 09:00:00');
        $new = $this->supersedeApprovedRule($old, ['rate' => '9', 'unit' => 'percent', 'tax' => 'vat'], effectiveFrom: '2026-01-01');
        $this->travelTo('2026-12-20 09:00:00');

        $rules = app(RulesInForce::class);
        $on = fn (?string $knownAt): array => array_map(
            static fn (array $pair): int => (int) $pair[1]->id,
            $rules->governingOn((int) $this->place->id, '2026-06-30', [RuleOutcome::RATE], knownAt: $knownAt === null ? null : CarbonImmutable::parse($knownAt))['governing'],
        );

        self::assertSame([(int) $new->id], $on(null));
        self::assertSame([(int) $old->id], $on('2026-07-15'), 'in July the platform would have answered with the older rate');
        self::assertSame([], $on('2026-02-01'), 'and before March it knew of no rule at all');

        $answer = $this->actingAs($this->person())->getJson('/api/v1/legal/rules/in-force?'.http_build_query([
            'jurisdiction_id' => $this->place->id, 'on' => '2026-06-30', 'known_at' => '2026-07-15T00:00:00Z',
        ]))->assertOk();
        $answer->assertJsonPath('data.governing.0.version_id', (int) $old->id)
            ->assertJsonPath('data.governing.0.outcome.rate', '5')
            ->assertJsonCount(1, 'data.governing');
        self::assertNotNull($answer->json('data.governing.0.superseded_at'));

        // Nobody can be asked what they will know.
        $this->actingAs($this->person())->getJson("/api/v1/legal/rules/in-force?jurisdiction_id={$this->place->id}&known_at=2030-01-01")->assertStatus(422);
    }

    /** A law that changed did not change for the months before it did. */
    #[Test]
    public function a_period_worked_out_again_after_the_rate_changed_gives_the_answer_it_gave_before(): void
    {
        [, $company] = $this->seedCompanies();
        $entity = $this->legalEntity($company, ['jurisdiction_id' => $this->place->id, 'country_code' => 'KW']);
        $old = $this->rate('5');

        foreach (['2026-02-15', '2026-08-15'] as $on) {
            $this->aSale((int) $company->odoo_connection_id, (int) $company->id, 'out_invoice', '1000.000', '50.000', date: $on);
        }

        $reader = $this->person([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE], $entity);
        $reader->companies()->attach($company->id);
        $position = function (string $from, string $to) use ($reader, $entity): array {
            $data = $this->actingAs($reader)
                ->getJson("/api/v1/legal/entities/{$entity->id}/tax-position?entities={$entity->id}&from={$from}&to={$to}")
                ->assertOk()->json('data');

            return [$data['figures']['tax_estimated'], array_column($data['basis']['rates_in_force'], 'rule_version_id')];
        };

        $before = $position('2026-01-01', '2026-03-31');
        self::assertSame([(int) $old->id], $before[1]);
        self::assertStringContainsString('50.000', json_encode($before[0], JSON_THROW_ON_ERROR));

        $new = $this->supersedeApprovedRule($old, ['rate' => '9', 'unit' => 'percent', 'tax' => 'vat'], effectiveFrom: '2026-07-01');
        self::assertSame(LegalRuleVersion::SUPERSEDED, $old->fresh()?->status);

        self::assertSame($before, $position('2026-01-01', '2026-03-31'), 'the same figure, from the same version');

        $after = $position('2026-07-01', '2026-09-30');
        self::assertSame([(int) $new->id], $after[1]);
        self::assertStringContainsString('90.000', json_encode($after[0], JSON_THROW_ON_ERROR));
    }

    // ── what it rests on ─────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_source_nobody_has_read_in_time_marks_every_rule_that_quotes_it(): void
    {
        $rule = $this->rate('5');
        $source = $this->sourceBehind($rule);
        $trust = fn (): array => $this->actingAs($this->person())
            ->getJson("/api/v1/legal/rules/in-force?jurisdiction_id={$this->place->id}")->assertOk()->json('data.governing.0.trust');

        // Nobody watches it: that is said, and it is not the same as current.
        self::assertFalse($trust()['is_stale']);
        self::assertSame('not_watched', $trust()['sources'][0]['health']['code']);

        DB::table('legal_sources')->where('id', $source->id)->update([
            'fetch_allowed' => true, 'fetch_host' => 'tax.example.gov', 'monitoring_state' => 'healthy', 'staleness_days' => 7,
            'last_succeeded_at' => now()->subDays(30), 'last_checked_at' => now()->subDays(30),
        ]);

        self::assertTrue($trust()['is_stale']);
        self::assertSame('overdue', $trust()['sources'][0]['health']['code']);

        $current = $this->watchedSource(['staleness_days' => 7]);
        $this->lookAt($current, self::page('Article 1'));
        $listed = $this->actingAs($this->person())->getJson('/api/v1/legal/sources?overdue=1')->assertOk();
        self::assertSame([(int) $source->id], array_column($listed->json('data'), 'id'));
    }

    #[Test]
    public function a_rule_is_as_good_as_the_weakest_text_it_quotes_and_unknown_when_nobody_checked(): void
    {
        $rule = $this->rate('5');
        $version = DB::table('legal_rule_version_sources')->where('legal_rule_version_id', $rule->id)->value('legal_source_version_id');
        $state = function (): string {
            return $this->actingAs($this->person())
                ->getJson("/api/v1/legal/rules/in-force?jurisdiction_id={$this->place->id}")->json('data.governing.0.trust.verification.code');
        };
        $set = static function (string $to) use ($version): void {
            DB::statement('alter table legal_source_versions disable trigger all');
            DB::table('legal_source_versions')->where('id', $version)->update(['verification_state' => $to]);
            DB::statement('alter table legal_source_versions enable trigger all');
        };

        $set('human_verified');
        self::assertSame('human_verified', $state());
        $set('unverified');
        self::assertSame('unverified', $state());

        // Two texts, one of them in dispute: the rule is in dispute.
        $set('human_verified');
        $second = $this->textInForce($this->watchedSource([], false), 'Article 9');
        DB::statement('alter table legal_source_versions disable trigger all');
        DB::table('legal_source_versions')->where('id', $second->id)->update(['verification_state' => 'disputed']);
        DB::statement('alter table legal_source_versions enable trigger all');
        DB::statement('alter table legal_rule_version_sources disable trigger all');
        DB::table('legal_rule_version_sources')->insert(['legal_rule_version_id' => $rule->id, 'legal_source_version_id' => $second->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::statement('alter table legal_rule_version_sources enable trigger all');
        self::assertSame('disputed', $state());
    }

    /** Somebody compared it with the official text while it was one, and that is over. */
    #[Test]
    public function a_rule_whose_text_ran_out_or_was_taken_back_says_so_and_so_does_its_date(): void
    {
        $rule = $this->rate('5');
        $text = $rule->sourceVersions()->sole();
        $written = static function (array $as) use ($text): void {
            // An accepted text is frozen, so the day it ends is put where whoever typed it in would have.
            DB::statement('alter table legal_source_versions disable trigger all');
            DB::table('legal_source_versions')->where('id', $text->id)->update($as);
            DB::statement('alter table legal_source_versions enable trigger all');
        };
        $standing = function (): array {
            $trust = $this->actingAs($this->person())
                ->getJson("/api/v1/legal/rules/in-force?jurisdiction_id={$this->place->id}")->assertOk()->json('data.governing.0.trust');

            return [$trust['verification']['code'], ...DateStanding::underARule($trust)];
        };
        $gone = ['no_longer_stands', DateStanding::UNCERTAIN, 'its_text_no_longer_stands'];

        $written(['verification_state' => 'human_verified', 'effective_to' => '2026-12-20']);
        self::assertSame(['human_verified', DateStanding::CONFIRMED, 'a_rule_somebody_checked'], $standing(), 'its last day is still one of its days');

        $written(['effective_to' => '2026-12-19']);
        self::assertSame($gone, $standing());

        $written(['effective_to' => null]);
        [, $problems] = app(SourceRegistry::class)->withdraw($text->refresh(), $this->ruleCurator(), 'Accepted in error.');
        self::assertSame([], $problems);
        self::assertSame($gone, $standing());

        // A rule that was itself replaced rests on the text of its own time, which was meant to end.
        $written(['status' => LegalSourceVersion::ACCEPTED, 'effective_to' => '2026-06-30']);
        $this->supersedeApprovedRule($rule, ['rate' => '7', 'unit' => 'percent', 'tax' => 'vat'], effectiveFrom: '2026-07-01');
        self::assertSame('human_verified', RuleProvenance::of([$rule->id])[$rule->id]['verification']['code']);
    }

    #[Test]
    public function two_rules_that_answer_one_question_differently_are_both_shown(): void
    {
        $first = $this->rate('5', publish: false);
        $second = $this->rate('0', 'vat.zero', publish: false);
        // A different tax is a different question, whatever its rate.
        $this->rate('3', 'payments.abroad', tax: 'withholding');

        $found = $this->actingAs($this->person())->getJson('/api/v1/legal/rules/conflicts')->assertOk();
        $found->assertJsonCount(1, 'data')->assertJsonPath('data.0.why.code', 'two_rules_for_one_question');
        self::assertEqualsCanonicalizing([(int) $first->id, (int) $second->id], array_column($found->json('data.0.versions'), 'version_id'));
        self::assertEqualsCanonicalizing(['5', '0'], array_column(array_column($found->json('data.0.versions'), 'outcome'), 'rate'));
    }

    // ── what is on record for a place, and who signed for it ─────────────────────────────────────

    #[Test]
    public function a_place_with_nothing_on_record_is_unknown_and_adding_a_source_certifies_nothing(): void
    {
        $row = fn (): array => collect($this->actingAs($this->person())->getJson('/api/v1/legal/sources/coverage')->assertOk()->json('data'))
            ->firstWhere('jurisdiction.id', $this->place->id);

        self::assertSame('unknown', $row()['state']['code']);
        self::assertSame(0, $row()['sources']['total']);

        $source = $this->watchedSource(['country_code' => 'KW', 'jurisdiction_id' => $this->place->id]);
        self::assertSame('uncertified', $row()['state']['code']);
        self::assertSame(1, $row()['texts']['unknown'], 'a source with no accepted text has been read by nobody');

        // And there is nothing to sign for until a text was accepted.
        $signer = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        $this->certify($signer)->assertStatus(422)->assertJsonPath('refusals.0.code', 'no_accepted_text_to_sign_for');

        $this->textInForce($source, 'Article 1');
        self::assertSame(1, $row()['texts']['human_verified']);
        self::assertSame('uncertified', $row()['state']['code'], 'an accepted text is not a signature');
    }

    private function certify(User $signer, bool $recent = true): TestResponse
    {
        $plain = $signer->createToken('Test device', ['*'])->plainTextToken;

        if ($recent) {
            PersonalAccessToken::findToken($plain)?->forceFill(['reauth_confirmed_at' => now()])->save();
        }

        $this->app['auth']->forgetGuards();

        return $this->withToken($plain)->postJson("/api/v1/legal/sources/coverage/{$this->place->id}/certify", [
            'qualification' => 'Licensed adviser, fixture', 'note' => 'Read in full.',
        ]);
    }

    #[Test]
    public function a_signature_is_for_the_file_as_it_stood_and_lapses_when_the_file_changes(): void
    {
        $source = $this->watchedSource(['country_code' => 'KW', 'jurisdiction_id' => $this->place->id]);
        $this->textInForce($source, 'Article 1');
        $signer = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        $keeper = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        $row = fn (): array => collect($this->actingAs($keeper)->getJson('/api/v1/legal/sources/coverage')->json('data'))->firstWhere('jurisdiction.id', $this->place->id);

        self::assertNull($row()['request']);
        $this->actingAs($keeper)->postJson("/api/v1/legal/sources/coverage/{$this->place->id}/certification")->assertCreated();
        self::assertSame($keeper->name, $row()['request']['asked_by'], 'whoever comes next sees that it was asked for');

        $this->certify($signer, recent: false)->assertStatus(403)->assertJsonPath('error', 'reauth_required');
        $signed = $this->certify($signer)->assertOk();
        $signed->assertJsonPath('data.state', 'certified')
            ->assertJsonPath('data.by', $signer->name)
            ->assertJsonPath('data.qualification', 'Licensed adviser, fixture');
        self::assertSame(1, Approval::query()->whereNotNull('consumed_at')->where('operation', 'legal.jurisdiction.certify')->count());

        self::assertNull($row()['request'], 'a signature answers the request for it');

        // A second text comes into force. Whoever signed did not sign for that one.
        $this->textInForce($this->watchedSource(['country_code' => 'KW', 'jurisdiction_id' => $this->place->id]), 'Article 2');
        self::assertSame('lapsed', $row()['state']['code']);
        self::assertSame($signer->name, $row()['certification']['by'], 'who signed the earlier file is still on record');

        // Asked for again, and then the file changes once more: that request is for a file nobody has.
        $this->actingAs($keeper)->postJson("/api/v1/legal/sources/coverage/{$this->place->id}/certification")->assertCreated();
        self::assertNotNull($row()['request']);
        $this->textInForce($this->watchedSource(['country_code' => 'KW', 'jurisdiction_id' => $this->place->id]), 'Article 3');
        self::assertNull($row()['request']);
    }

    // ── what a changed rate would come to ────────────────────────────────────────────────────────

    #[Test]
    public function a_changed_rate_is_priced_on_recorded_sales_or_says_what_is_missing(): void
    {
        [, $company] = $this->seedCompanies();
        self::assertInstanceOf(Company::class, $company);
        $entity = $this->legalEntity($company, ['jurisdiction_id' => $this->place->id, 'country_code' => 'KW']);
        $rule = $this->rate('5');
        $this->aSale((int) $company->odoo_connection_id, (int) $company->id, 'out_invoice', '1000.000', '50.000');

        $source = $this->sourceBehind($rule);
        $registry = app(SourceRegistry::class);
        $registry->review($source, $this->watcher(), LegalSource::ACCEPTED);
        DB::table('legal_sources')->where('id', $source->id)->update(['fetch_host' => 'tax.example.gov']);
        [, $problems] = $registry->allowFetch($source->fresh(), $this->watcher(), true);
        self::assertSame([], $problems);
        $this->lookAt($source->fresh(), self::page('Article 19(1)', 'The rate is 9 per cent.'));
        /** @var LegalSourceChange $change */
        $change = LegalSourceChange::query()->sole();

        $money = [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE];
        $reader = $this->person($money, $entity);
        $reader->companies()->attach($company->id);
        $path = "/api/v1/legal/changes/{$change->id}/impact?entity={$entity->id}&entities={$entity->id}&from=2026-01-01&to=2026-03-31";

        // Nobody has said what the new rate is, so there is no figure and not a figure of nought.
        $this->actingAs($reader)->getJson($path)->assertOk()
            ->assertJsonPath('data.figure.total.state', 'unavailable')
            ->assertJsonPath('data.figure.total.reason', Unavailable::NOTHING_TO_COMPARE);

        $this->actingAs($this->watcher())->postJson("/api/v1/legal/changes/{$change->id}/recommendations", [
            'kind' => 'amend_rule', 'what' => 'The rate becomes nine per cent.', 'legal_rule_version_id' => $rule->id,
            'proposed' => ['outcome' => ['rate' => '9', 'unit' => 'percent', 'tax' => 'vat']],
        ])->assertCreated();

        $priced = $this->actingAs($reader)->getJson($path)->assertOk();
        $priced->assertJsonPath('data.figure.total.state', 'estimated')
            ->assertJsonPath('data.figure.currency', 'KWD')
            ->assertJsonPath('data.figure.rules.0.rate_now', '5')
            ->assertJsonPath('data.figure.rules.0.rate_proposed', '9')
            ->assertJsonPath('data.figure.rules.0.rule_version_id', (int) $rule->id);
        // Four per cent of a thousand.
        self::assertSame('40.000', $priced->json('data.figure.total.value.amount') ?? $priced->json('data.figure.total.value'));

        // The money is withheld from somebody who may not see it, and the rest of the page is not.
        $plain = $this->actingAs($this->person(entity: $entity))->getJson($path)->assertOk();
        $plain->assertJsonPath('data.figure.total.state', 'unavailable')->assertJsonPath('data.figure.rules', [])
            ->assertJsonPath('data.entities.0.entity.id', (int) $entity->id)
            // It owes nothing yet under the rule, and the rule applies where it is.
            ->assertJsonPath('data.entities.0.reasons.0.code', 'a_rule_in_force_there_quotes_it');
        self::assertStringNotContainsString('40.000', (string) $plain->getContent());

        // Nor by somebody who may read money and was let into the entity without its company.
        $let = $this->actingAs($this->person($money, $entity))->getJson($path)->assertOk()
            ->assertJsonPath('data.figure.total.reason', Unavailable::NOT_PERMITTED);
        self::assertStringNotContainsString('40.000', (string) $let->getContent());
    }

    #[Test]
    public function a_period_longer_than_three_years_is_refused_and_not_computed(): void
    {
        $change = $this->someChange();

        $this->actingAs($this->person())->getJson("/api/v1/legal/changes/{$change->id}/impact?from=2020-01-01&to=2026-12-31")->assertStatus(422);
    }

    private function someChange(): LegalSourceChange
    {
        $source = $this->watchedSource();
        $this->lookAt($source, self::page('Article 1', 'Old words.'));
        $this->lookAt($source, self::page('Article 1', 'New words.'));

        /** @var LegalSourceChange */
        return LegalSourceChange::query()->sole();
    }

    #[Test]
    public function a_pack_taken_back_is_still_what_was_known_before_it_was(): void
    {
        $this->travelTo('2026-03-01 09:00:00');
        $rule = $this->rate('5');
        $this->travelTo('2026-09-01 09:00:00');
        /** @var CountryPackVersion $pack */
        $pack = CountryPackVersion::query()->findOrFail($rule->country_pack_version_id);
        [, $problems] = app(CountryPackRegistry::class)->withdrawVersion($pack, $this->ruleApprover(), 'Misread.');
        self::assertSame([], $problems);

        $rules = app(RulesInForce::class);
        self::assertSame([], $rules->governingOn((int) $this->place->id, '2026-06-30', [RuleOutcome::RATE])['governing']);
        self::assertCount(1, $rules->governingOn((int) $this->place->id, '2026-06-30', [RuleOutcome::RATE], knownAt: CarbonImmutable::parse('2026-07-01'))['governing']);
    }
}
