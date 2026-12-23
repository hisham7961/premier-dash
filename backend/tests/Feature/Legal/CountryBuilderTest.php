<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Packs\FirstPlaces;
use App\Domain\Legal\Rules\LawOnADay;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RuleCase;
use Tests\Support\SignsInAfresh;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * Building the law of a place: from a name on a list to a version in force, out as a file and in
 * again, and what the place says of itself before any of it is done.
 *
 * The rules are made up, in a place whose code no country will ever be given. The first places are
 * real names and carry nothing else, which is what the test about them is for.
 */
final class CountryBuilderTest extends TestCase
{
    use RefreshDatabase, SignsInAfresh, SupersedesAnApprovedRule;

    private const SUBJECT = 'value_added_tax';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
    }

    #[Test]
    public function a_version_is_published_only_on_a_run_of_its_own_wording_that_passed(): void
    {
        $place = $this->invented();
        $approved = $this->rateOf($place, '5', publish: false);
        $version = $approved->packVersion;
        $pack = "/api/v1/legal/packs/{$version->country_pack_id}";
        $at = $pack.'/versions/'.$version->id;
        $ask = fn (): TestResponse => $this->callAs($this->ruleApprover(), 'POST', $at.'/publication');
        $try = fn (): TestResponse => $this->callAs($this->ruleCurator(), 'POST', $at.'/dry-run');

        $this->callAs($this->ruleCurator(), 'POST', $at.'/status', ['status' => CountryPackVersion::REVIEWED])->assertOk();
        $ask()->assertUnprocessable()->assertJsonPath('problems', ['dry_run_missing']);

        // Whoever may approve a law is not by that somebody who prepares one.
        $this->callAs($this->ruleApprover(), 'POST', $at.'/dry-run')->assertForbidden();

        $run = $try()->assertCreated()->json('data');
        self::assertSame(['passed', true, 1, 1, 0], [$run['verdict'], $run['is_current'], $run['rules'], $run['cases_passed'], $run['cases_failed']]);
        self::assertSame(LawOnADay::REVIEWED, $this->lawOn($place, '2026-06-15')->standing, 'trying it out put something in force');
        self::assertSame((int) $this->ruleCurator()->id, (int) AuditLog::query()->where('action', 'legal.country_pack_version.tried_out')->sole()->user_id);

        // Another rule is written into it, with the wrong answer for its own case.
        $rules = app(LegalRuleRegistry::class);
        [$rule, $problems] = $rules->createRule($version->pack, ['key' => 'vat.reduced', 'kind' => RuleOutcome::RATE, 'title' => 'Reduced', 'title_ar' => 'مخفَّضة'], $this->ruleCurator());
        $this->assertNoProblems($problems, 'createRule');
        $case = RuleCase::withNothingOnRecord()[0];
        [$draft, $problems] = $rules->recordVersion($rule, $version, [
            'version_label' => '1', 'expression' => ['always' => true], 'inputs' => [], 'outcome' => ['rate' => '2', 'unit' => 'percent'],
            'cases' => [['expects' => RuleEvaluator::NO] + $case], 'effective_from' => '2026-01-01',
        ], $this->ruleCurator());
        $this->assertNoProblems($problems, 'recordVersion');

        $ask()->assertUnprocessable()->assertJsonPath('problems', ['dry_run_is_stale']);
        $try()->assertCreated()->assertJsonPath('data.verdict', 'failed')->assertJsonPath('data.cases_failed', 1);
        $ask()->assertUnprocessable()->assertJsonPath('problems', ['dry_run_failed']);

        // Putting the case right is another wording again, so the run before it no longer counts.
        $this->callAs($this->ruleCurator(), 'PUT', "{$pack}/rules/{$rule->id}/versions/{$draft->id}/cases", ['cases' => [$case]])->assertOk();
        $ask()->assertUnprocessable()->assertJsonPath('problems', ['dry_run_is_stale']);
        $try()->assertCreated()->assertJsonPath('data.verdict', 'passed');

        $approval = (int) $ask()->assertCreated()->json('data.approval_id');
        $publish = fn (): TestResponse => $this->callAs($this->ruleApprover(), 'POST', $at.'/publish', ['approval_id' => $approval]);
        $publish()->assertUnprocessable()->assertJsonPath('problems', ['not_approved']);

        $this->decideApproval(Approval::query()->findOrFail($approval));
        $publish()->assertOk()->assertJsonPath('data.is_active', true);
        self::assertSame((int) $version->id, (int) $this->lawOn($place, '2026-06-15')->version?->id);

        // The rule nobody approved is in the pack, and is not the law for that.
        self::assertSame(LegalRuleVersion::DRAFT, $draft->fresh()?->status);
        self::assertSame([(int) $approved->id], $this->governing($place, '2026-06-15'));
        $try()->assertUnprocessable()->assertJsonPath('problems', ['already_published']);
    }

    #[Test]
    public function a_pack_goes_out_as_a_file_and_comes_in_as_a_draft_or_not_at_all(): void
    {
        $place = $this->invented();
        $original = $this->rateOf($place, '5');
        $version = $original->packVersion;
        // A file's texts are looked for among those of its own country.
        LegalSource::query()->update(['country_code' => $place->country_code]);

        $out = "/api/v1/legal/packs/{$version->country_pack_id}/versions/{$version->id}/file";
        $this->callAs($this->ruleCurator(), 'GET', $out)->assertForbidden();
        $file = $this->callAs($this->userWith([Permissions::LEGAL_VIEW, Permissions::REPORTS_EXPORT]), 'GET', $out)->assertOk()->json('data');

        $bring = fn (array $sent, ?string $as = null, string $how = ''): TestResponse => $this->callAs(
            $this->ruleCurator(), 'POST', '/api/v1/legal/packs/import'.$how, ['file' => $sent, 'version_label' => $as],
        );
        $with = static function (string $where, mixed $what) use ($file): array {
            $content = $file['content'];
            data_set($content, $where, $what);

            return $content;
        };
        // The hash says that a file arrived as it was written, and anybody can write one. So what
        // follows is asked of files whose hash is right.
        $sealed = static fn (array $content): array => ['content' => $content, 'content_hash' => RuleExpression::digest($content)] + $file;
        $held = static fn (): array => [CountryPackVersion::query()->count(), LegalRule::query()->count(), LegalRuleVersion::query()->count()];
        $before = $held();

        foreach ([
            'the_file_was_changed' => [['content' => $with('rules.0.outcome.rate', '6')] + $file],
            'the_file_says_more_than_it_may' => [$sealed($with('version.approval_id', 7)), $sealed($with('rules.0.status', 'active'))],
            'the_place_is_not_on_record' => [$sealed($with('place.code', 'XZ'))],
            'this_version_is_already_here' => [$file],
        ] as $problem => $files) {
            foreach ($files as $sent) {
                $bring($sent)->assertUnprocessable()->assertJsonPath('problems', [$problem]);
            }
        }

        // Looked at first: a text that is not held here is named, and nothing is written.
        $bring($sealed($with('rules.0.citations.0.text_digest', str_repeat('0', 64))), '2026.02', '/preview')->assertOk()->assertJsonCount(1, 'data.texts_not_here');
        $bring($file, '2026.02', '/preview')->assertOk()->assertJsonPath('meta.may_be_brought_in', true)->assertJsonCount(0, 'data.texts_not_here');
        self::assertSame($before, $held(), 'a file that was refused or only looked at wrote something');

        $made = CountryPackVersion::query()->findOrFail($bring($file, '2026.02')->assertCreated()->json('data.version.id'));
        $rule = $made->ruleVersions()->sole();
        self::assertSame([CountryPackVersion::DRAFT, null, LegalRuleVersion::DRAFT, null], [$made->status, $made->approval_id, $rule->status, $rule->approval_id]);

        foreach (['expression', 'inputs', 'outcome', 'cases'] as $said) {
            self::assertEquals($original->getAttribute($said), $rule->getAttribute($said), $said);
        }

        $rests = static fn (LegalRuleVersion $on): array => $on->citations()->pluck('legal_source_version_id')->all();
        self::assertSame($rests($original), $rests($rule), 'the text was not found by what it says');
        self::assertSame((int) $version->id, (int) $this->lawOn($place, '2026-06-15')->version?->id, 'what came in took the place of what is in force');

        // Which file went out and which came in can be told apart on the trail.
        self::assertSame(
            ['legal.country_pack_version.exported' => $file['content_hash'], 'legal.country_pack_version.brought_in' => $file['content_hash']],
            AuditLog::query()->whereIn('action', ['legal.country_pack_version.exported', 'legal.country_pack_version.brought_in'])->orderBy('id')->get()
                ->mapWithKeys(static fn (AuditLog $act): array => [$act->action => $act->context['content_digest'] ?? null])->all(),
        );
    }

    #[Test]
    public function the_first_places_come_with_a_name_and_with_nothing_of_their_law(): void
    {
        // One of them is on record already, under the name somebody here gave it.
        $kept = $this->placeCalled('KW', 'Kuwait, as we write it');
        $add = '/api/v1/legal/jurisdictions/first-places';
        $places = FirstPlaces::all();
        $this->callAs($this->userWith([Permissions::LEGAL_VIEW]), 'POST', $add)->assertForbidden();

        $packs = count(array_filter($places, static fn (array $place): bool => $place['with_packs'])) * count(CountryPack::TOPICS);
        $this->callAs($this->ruleCurator(), 'POST', $add)->assertCreated()->assertJsonPath('data', ['places' => count($places) - 1, 'packs' => $packs]);
        $this->callAs($this->ruleCurator(), 'POST', $add)->assertCreated()->assertJsonPath('data', ['places' => 0, 'packs' => 0]);
        self::assertSame(1, AuditLog::query()->where('action', 'legal.jurisdiction.first_places_added')->count(), 'an act that added nothing was written down');
        self::assertSame('Kuwait, as we write it', $kept->fresh()?->name);

        self::assertSame([0, 0, 0, 0], [
            CountryPackVersion::query()->count(), LegalRule::query()->count(), LegalAuthority::query()->count(), LegalSource::query()->count(),
        ], 'something was said about the law of a place nobody has read');

        $answer = $this->callAs($this->ruleCurator(), 'GET', '/api/v1/legal/jurisdictions/coverage')->assertOk();
        self::assertSame([0, 0], [$answer->json('meta.with_law_in_force'), $answer->json('meta.first_places_missing')]);
        $rows = array_column($answer->json('data'), null, 'code');
        $codes = array_column($rows, 'code', 'id');
        self::assertEqualsCanonicalizing(array_column($places, 'code'), array_keys($rows));
        $document = (string) file_get_contents(base_path('../docs/v4/COUNTRY_RULE_COVERAGE.md'));

        foreach ($places as $place) {
            $row = $rows[$place['code']];
            self::assertSame($place['within'], $codes[$row['parent_id']] ?? null, $place['code']);
            self::assertSame(
                ['in_force' => 0, 'in_preparation' => 0, 'nothing' => count(CountryPack::TOPICS), 'invented' => 0, 'added_not_certified', 'nothing_held', null],
                [...Arr::only($row['held'], ['in_force', 'in_preparation', 'nothing', 'invented']), $row['held']['summary']['code'], $row['support']['code'], $row['certified']],
                $place['code'],
            );

            // The noughts printed in the document are the ones an installation counts.
            self::assertMatchesRegularExpression('/^\| '.preg_quote($place['name'].' ('.$place['name_ar'].')', '/').' \|.*'.preg_quote(
                sprintf('| %d of %d | %d | %s |', $row['held']['in_force'], $row['held']['of'], $row['held']['invented'], $row['support']['en']), '/',
            ).'$/mu', $document);
        }
    }

    #[Test]
    public function a_place_nobody_wrote_anything_about_is_unknown_on_every_subject(): void
    {
        $place = $this->invented();
        $page = $this->callAs($this->userWith([Permissions::LEGAL_VIEW]), 'GET', "/api/v1/legal/jurisdictions/{$place->id}/coverage")->assertOk()->json('data');

        self::assertSame(CountryPack::TOPICS, array_column($page['topics'], 'topic'), 'a subject nobody looked at is left out of the list');

        foreach ($page['topics'] as $topic) {
            self::assertSame([LawOnADay::NOTHING, false, null, null, [], []], [
                $topic['standing']['code'], $topic['has_content'], $topic['effective_from'], $topic['last_verified_on'], $topic['rules'], $topic['sources'],
            ], $topic['topic']);
        }

        self::assertSame([false, 'nothing_held', 0, 'added_not_certified'], [
            $page['jurisdiction']['has_coverage'], $page['support']['code'], $page['summary']['in_force'], $page['summary']['summary']['code'],
        ]);

        // No share of anything is given, so nobody can read one into it.
        self::assertStringNotContainsString('%', (string) json_encode($page));
        // The one word of it there is names rules that state a share of something and whose text nobody has read.
        self::assertSame([], preg_grep('/percent|share|score/', array_filter(array_keys(Arr::dot($page)), static fn (string $key): bool => ! str_ends_with($key, '.unread_shares'))));

        $why = $this->lawOn($place, '2026-06-15')->whyNot();
        self::assertSame([Metric::UNAVAILABLE, Unavailable::NO_LEGAL_COVERAGE, null], [$why?->state, $why?->reason, $why?->value]);
        self::assertSame([], $this->governing($place, '2026-06-15'));
    }

    #[Test]
    public function a_day_before_the_law_began_is_told_when_it_began_and_is_not_handed_the_first_version(): void
    {
        $place = $this->invented();
        $first = $this->rateOf($place, '5');
        $on = function (string $day) use ($place): array {
            $law = $this->lawOn($place, $day);

            return [$law->standing, $law->version?->version_label, $law->nearest?->version_label];
        };

        self::assertSame([LawOnADay::STARTS_LATER, null, '2026.01'], $on('2025-12-31'));
        self::assertSame([LawOnADay::IN_FORCE, '2026.01', null], $on('2026-01-01'));

        $why = $this->lawOn($place, '2025-12-31')->whyNot();
        self::assertSame([Metric::UNAVAILABLE, Unavailable::NO_LEGAL_COVERAGE, ['standing' => LawOnADay::STARTS_LATER]], [$why?->state, $why?->reason, $why?->meta]);
        self::assertNull($this->lawOn($place, '2026-01-01')->whyNot());

        $topics = $this->callAs($this->userWith([Permissions::LEGAL_VIEW]), 'GET', "/api/v1/legal/jurisdictions/{$place->id}/coverage?as_of=2025-12-31")->assertOk()->json('data.topics');
        $said = array_column($topics, null, 'topic')[self::SUBJECT];
        self::assertSame([LawOnADay::STARTS_LATER, false, '2026-01-01'], [$said['standing']['code'], $said['has_content'], $said['effective_from']]);

        // Another version since then does not move the day the law began.
        $second = $this->supersedeApprovedRule($first, self::percent('7'), '2026.07', '2026.07.1', '2026-07-01');
        self::assertSame([LawOnADay::STARTS_LATER, null, '2026.01'], $on('2025-12-31'));
        self::assertSame([LawOnADay::IN_FORCE, '2026.01', null], $on('2026-06-30'));
        self::assertSame([LawOnADay::IN_FORCE, '2026.07', null], $on('2026-07-01'));

        // Taken back, it leaves its days to nobody. The one before it keeps its own and no more.
        $this->assertNoProblems(app(CountryPackRegistry::class)->withdrawVersion(
            CountryPackVersion::query()->findOrFail($second->country_pack_version_id), $this->ruleApprover(), 'Read from the wrong text.',
        )[1], 'withdrawVersion');
        self::assertSame([LawOnADay::IN_FORCE, '2026.01', null], $on('2026-06-30'));
        self::assertSame([LawOnADay::NO_LONGER, null, '2026.07'], $on('2026-07-01'));

        // One approved after that speaks for its own days, for the page as for the rules.
        $third = $this->supersedeApprovedRule($second, self::percent('6'), '2026.09', '2026.09.1', '2026-09-01');
        self::assertSame([LawOnADay::NO_LONGER, null, '2026.07'], $on('2026-08-31'));
        self::assertSame([], $this->governing($place, '2026-08-31'));
        self::assertSame([LawOnADay::IN_FORCE, '2026.09', null], $on('2026-09-01'));
        self::assertSame([(int) $third->id], $this->governing($place, '2026-09-01'));
    }

    // ------------------------------------------------------------- fixtures

    private function invented(): Jurisdiction
    {
        return $this->placeCalled('XA', 'Invented Land');
    }

    private function placeCalled(string $code, string $name): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => 'country', 'country_code' => $code, 'name' => $name, 'name_ar' => 'مكان '.$code,
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    private function rateOf(Jurisdiction $place, string $percent, bool $publish = true): LegalRuleVersion
    {
        return $this->approvedRule($place, RuleOutcome::RATE, self::percent($percent), key: 'vat.standard', packCode: 'XA.vat', topic: self::SUBJECT, publish: $publish);
    }

    /** @return array{rate: string, unit: string} */
    private static function percent(string $rate): array
    {
        return ['rate' => $rate, 'unit' => 'percent'];
    }

    private function lawOn(Jurisdiction $place, string $day): LawOnADay
    {
        return LawOnADay::about((int) $place->id, self::SUBJECT, $day);
    }

    /** @return list<int> the rule versions that govern the day, which is what every figure and duty is worked out from */
    private function governing(Jurisdiction $place, string $day): array
    {
        return array_map(
            static fn (array $pair): int => (int) $pair[1]->id,
            (new RulesInForce)->governingOn((int) $place->id, $day, RuleOutcome::KINDS)['governing'],
        );
    }
}
