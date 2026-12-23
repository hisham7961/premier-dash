<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Monitoring\TextComparisons;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\SourceRegistry;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceVersion;
use App\Models\LegalTextComparison;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\WatchesALegalSource;
use Tests\TestCase;

/**
 * "Only real authoritative sources and qualified approval may activate real packs."
 *
 * A rule enters into force on a text that is accepted and that somebody compared with the official
 * original. The service and the database say so each on its own, and a rule that was in force before
 * anybody asked goes on deciding and is listed.
 */
final class ComparedTextsTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RefreshDatabase;
    use WatchesALegalSource;

    private Jurisdiction $place;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 09:00:00');
        $this->place = Jurisdiction::query()->create([
            'code' => 'KW', 'level' => 'country', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    /** A reviewed rule that cites one text, with everything it needs but the last step. */
    private function reviewedRuleOn(LegalSourceVersion $text): LegalRuleVersion
    {
        return $this->cites($this->rate(activate: false, publish: false), $text);
    }

    private function cites(LegalRuleVersion $rule, LegalSourceVersion $text): LegalRuleVersion
    {
        DB::table('legal_rule_version_sources')->where('legal_rule_version_id', $rule->id)->update(['legal_source_version_id' => $text->id]);

        return $rule->refresh();
    }

    private function rate(bool $activate = true, bool $publish = true, string $key = 'vat.standard'): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->place, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'vat'],
            key: $key, packCode: 'KW.vat', activate: $activate, publish: $publish,
        );
    }

    /** @param  array<string, mixed>  $source */
    private function acceptedText(array $source, string $checked): LegalSourceVersion
    {
        $registry = app(SourceRegistry::class);
        $on = $this->watchedSource($source, false);
        [$text, $problems] = $registry->recordVersion($on, [
            'version_label' => 'fixture', 'original_text' => 'Article 1. An invented rate of five.', 'effective_from' => '2026-01-01',
            'verification_state' => $checked,
        ], $this->watcher());
        self::assertSame([], $problems);

        // Accepted the way a text was before anybody asked how far it had been checked.
        DB::table('legal_source_versions')->where('id', $text->id)->update([
            'status' => LegalSourceVersion::ACCEPTED, 'reviewed_by' => $this->watcher()->id, 'reviewed_at' => now(),
        ]);

        return $text->refresh();
    }

    /** What a rule in force before the condition existed looks like: its text is accepted, and nobody compared it. */
    private function forgetTheComparisonOf(LegalRuleVersion $version): LegalSourceVersion
    {
        $text = $version->sourceVersions()->sole();
        DB::statement('alter table legal_source_versions disable trigger all');
        DB::table('legal_source_versions')->where('id', $text->id)->update(['verification_state' => LegalSourceVersion::UNVERIFIED]);
        DB::statement('alter table legal_source_versions enable trigger all');

        return $text->refresh();
    }

    /** @param  array<string, mixed>  $says */
    private function compare(LegalSourceVersion $text, array $says, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->ruleCurator())
            ->postJson("/api/v1/legal/sources/{$text->legal_source_id}/versions/{$text->id}/comparisons", $says);
    }

    // ── what has to be there before a rule enters into force ─────────────────────────────────────

    #[Test]
    public function an_accepted_text_nobody_compared_carries_no_rule_until_somebody_does(): void
    {
        $rule = $this->rate(activate: false, publish: false);

        foreach ([LegalSourceVersion::UNVERIFIED, LegalSourceVersion::MACHINE_CHECKED] as $n => $checked) {
            $text = $this->acceptedText(['url' => 'https://tax.example.gov/law/'.$n], $checked);
            $this->cites($rule, $text);

            [$approval, $problems] = app(LegalRuleRegistry::class)->requestActivation($rule->refresh(), $this->ruleCurator());
            self::assertNull($approval, $checked);
            self::assertSame([TextComparisons::NOBODY_COMPARED_IT], $problems, $checked);
        }

        $this->compare($text, ['outcome' => 'same'])->assertCreated()->assertJsonPath('data.verification.code', 'human_verified');

        [$approval, $problems] = app(LegalRuleRegistry::class)->requestActivation($rule->refresh(), $this->ruleCurator());
        self::assertSame([], $problems);
        [$active, $problems] = app(LegalRuleRegistry::class)->activate($rule, $this->ruleApprover(), (int) $this->decideApproval($approval)->id);
        self::assertSame([], $problems);
        self::assertSame(LegalRuleVersion::ACTIVE, $active?->status);
    }

    #[Test]
    public function a_text_somebody_brought_names_the_official_place_it_was_compared_with(): void
    {
        $text = $this->acceptedText(['trust_tier' => 'user_supplied', 'kind' => 'user_supplied', 'url' => null, 'document_identifier' => 'EXAMPLE-44'], LegalSourceVersion::UNVERIFIED);
        $rule = $this->reviewedRuleOn($text);

        $this->compare($text, ['outcome' => 'same'])->assertUnprocessable()->assertJsonPath('refusals.0.code', 'missing:compared_with');
        self::assertSame(LegalSourceVersion::UNVERIFIED, $text->refresh()->verification_state);
        self::assertSame(0, LegalTextComparison::query()->count());

        $this->compare($text, ['outcome' => 'same', 'compared_with' => 'Example Gazette 12, page 4', 'compared_on' => '2026-12-18'])
            ->assertCreated()
            ->assertJsonPath('data.comparison.compared_with', 'Example Gazette 12, page 4')
            ->assertJsonPath('data.comparison.compared_on', '2026-12-18')
            ->assertJsonPath('data.comparison.by', $this->ruleCurator()->name);

        self::assertSame([], TextComparisons::problemsBehind($rule));
        self::assertSame([], app(LegalRuleRegistry::class)->requestActivation($rule, $this->ruleCurator())[1]);
    }

    #[Test]
    public function a_text_that_differs_is_in_dispute_and_carries_nothing(): void
    {
        $text = $this->acceptedText([], LegalSourceVersion::HUMAN_VERIFIED);
        $rule = $this->reviewedRuleOn($text);
        self::assertSame([], TextComparisons::problemsBehind($rule));

        $this->compare($text, ['outcome' => 'differs'])->assertUnprocessable()->assertJsonPath('refusals.0.code', 'missing:what_differs');
        $this->compare($text, ['outcome' => 'differs', 'note' => 'The original says six.'])->assertCreated()->assertJsonPath('data.verification.code', 'disputed');

        self::assertSame([TextComparisons::IT_DIFFERS], app(LegalRuleRegistry::class)->requestActivation($rule, $this->ruleCurator())[1]);
    }

    /** The gate is held by the database as well, for every way in that does not pass the service. */
    #[Test]
    public function the_database_holds_it_as_the_service_does(): void
    {
        $text = $this->acceptedText([], LegalSourceVersion::UNVERIFIED);
        $rule = $this->reviewedRuleOn($text);
        $approved = $this->rate(publish: false, key: 'vat.reduced');
        $refused = function (callable $write, string $says): void {
            try {
                DB::transaction($write);
                self::fail('The database let it through: '.$says);
            } catch (QueryException $e) {
                self::assertStringContainsString($says, $e->getMessage());
            }
        };

        $refused(fn () => DB::table('legal_rule_versions')->where('id', $rule->id)->update([
            'status' => LegalRuleVersion::ACTIVE, 'approval_id' => $approved->approval_id,
        ]), 'nobody has compared text');
        // How far an accepted text was checked is not a field somebody sets.
        $refused(fn () => DB::table('legal_source_versions')->where('id', $text->id)->update([
            'verification_state' => LegalSourceVersion::HUMAN_VERIFIED,
        ]), 'behind a comparison with the original');

        // A rule approved before anybody asked waits in its pack, and is asked for when the pack is published.
        $this->forgetTheComparisonOf($approved);
        $refused(fn () => DB::table('country_pack_versions')->where('id', $approved->country_pack_version_id)->update([
            'status' => CountryPackVersion::ACTIVE,
        ]), 'cannot be published');

        $this->compare($text, ['outcome' => 'same'])->assertCreated();
        // Past the model, which says the same thing before the database is asked.
        $refused(fn () => DB::table('legal_text_comparisons')->update(['outcome' => 'differs', 'note' => 'changed']), 'never changed or deleted');
    }

    #[Test]
    public function a_pack_is_not_published_with_an_approved_rule_on_a_text_nobody_compared(): void
    {
        $approved = $this->rate(publish: false);
        $this->forgetTheComparisonOf($approved);
        $version = CountryPackVersion::query()->findOrFail($approved->country_pack_version_id);
        app(CountryPackRegistry::class)->markVersion($version, CountryPackVersion::REVIEWED, $this->ruleCurator());

        [$approval, $problems] = app(CountryPackRegistry::class)->requestPublication($version->refresh(), $this->ruleCurator());

        self::assertNull($approval);
        self::assertContains('carries_a_rule_on_a_text_nobody_compared', array_map(static fn (string $p): string => explode(':', $p)[0], $problems));
    }

    // ── what is in force already ─────────────────────────────────────────────────────────────────

    #[Test]
    public function a_rule_in_force_on_such_a_text_stays_is_listed_and_is_somebodys_work_until_it_is_compared(): void
    {
        $rule = $this->rate();
        $text = $this->forgetTheComparisonOf($rule);
        $listed = fn (): array => $this->actingAs($this->ruleCurator())->getJson('/api/v1/legal/sources/uncompared')->assertOk()->json();
        $work = static fn () => Task::query()->withoutGlobalScope(TaskScope::class)->where('kind', Task::RULE_REVIEW)->orderBy('id')->get();
        $inThePlace = fn (): int => collect($this->actingAs($this->ruleCurator())->getJson('/api/v1/legal/sources/coverage')->assertOk()->json('data'))
            ->firstWhere('jurisdiction.id', $this->place->id)['rules_on_uncompared_texts'];

        $governs = app(RulesInForce::class)->governingOn((int) $this->place->id, '2026-12-20', [RuleOutcome::RATE])['governing'];
        self::assertSame([(int) $rule->id], array_map(static fn (array $one): int => (int) $one[1]->id, $governs), 'nothing is switched off');
        self::assertSame(1, $listed()['meta']['rules']);
        self::assertSame(1, $inThePlace());
        self::assertSame([(int) $text->id, (int) $rule->id, 'unverified'], [
            $listed()['data'][0]['id'], $listed()['data'][0]['rules'][0]['version_id'], $listed()['data'][0]['verification']['code'],
        ]);

        // The work is opened once, however often the schedule looks.
        $this->artisan('premier:follow-uncompared-texts')->assertSuccessful();
        $this->artisan('premier:follow-uncompared-texts')->assertSuccessful();
        self::assertSame([(int) $text->id], $work()->pluck('subject_id')->map(static fn (string $id): int => (int) $id)->all());
        self::assertSame(Task::OPEN, $work()[0]->state);

        $this->compare($text, ['outcome' => 'same'])->assertCreated();

        self::assertSame(['data' => [], 'meta' => ['rules' => 0]], $listed());
        self::assertSame(0, $inThePlace());
        self::assertSame([Task::DONE], $work()->pluck('state')->all());
        self::assertSame(LegalRuleVersion::ACTIVE, $rule->refresh()->status);
    }

    #[Test]
    public function only_who_keeps_the_law_says_how_a_comparison_came_out(): void
    {
        $text = $this->acceptedText([], LegalSourceVersion::UNVERIFIED);

        $this->compare($text, ['outcome' => 'same'], $this->userWith([Permissions::LEGAL_VIEW]))->assertForbidden();
        self::assertSame(LegalSourceVersion::UNVERIFIED, $text->refresh()->verification_state);
        self::assertSame(0, LegalTextComparison::query()->count());

        $another = $this->watchedSource(['url' => 'https://tax.example.gov/another'], false);
        $this->actingAs($this->ruleCurator())->postJson("/api/v1/legal/sources/{$another->id}/versions/{$text->id}/comparisons", ['outcome' => 'same'])->assertNotFound();
    }
}
