<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Keep;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Procedures\Found;
use App\Domain\Enterprise\Procedures\InForce;
use App\Domain\Enterprise\Procedures\Keeping;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\KeepWorld;
use Tests\Support\RecordsALegalEntity;
use Tests\Support\WritesProcedures;
use Tests\TestCase;

/** What rules today is what somebody else said yes to, one version on each day, read by whoever may, and never forgotten for a case of its time. */
final class HowThingsAreDoneTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use KeepWorld;
    use RecordsALegalEntity;
    use RefreshDatabase;
    use WritesProcedures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheKeep([P::LEGAL_APPROVE_ACTIONS, P::FINANCE_VIEW_PROFIT]);
    }

    #[Test]
    public function a_draft_rules_nothing_and_whoever_wrote_it_does_not_say_yes(): void
    {
        $its = $this->on('POST', 'procedures', $this->procedureSays())->assertCreated()->json('data');
        $this->assertSame([null, 'draft'], [$its['holds'], $its['versions'][0]['standing']]);
        $this->assertSame([], $this->found('parcel'));
        $this->on('POST', "procedures/{$its['id']}/approval", ['lock_version' => 1, 'from' => self::day(1), 'review_on' => self::day(-90)])->assertUnprocessable()->assertJsonPath('problems.0', 'begins_in_the_past');
        $this->on('POST', "procedures/{$its['id']}/approval", ['lock_version' => 1, 'from' => self::day(), 'review_on' => self::day()])->assertUnprocessable()->assertJsonPath('problems.0', 'review_after_it_begins');
        $this->on('POST', "procedures/{$its['id']}/approval", ['lock_version' => 1, 'from' => self::day(), 'review_on' => self::day(-90)])->assertOk();
        // What waits is not changed under the eyes of whoever reads it.
        $this->on('PUT', "procedures/{$its['id']}/draft", ['lock_version' => 2] + $this->procedureSays())->assertStatus(409);
        $this->approve($this->insider)->assertUnprocessable();
        $this->assertSame([], $this->found('parcel'));
        $this->approve($this->owner)->assertOk();
        $this->assertCount(1, $this->found('parcel'));
    }

    #[Test]
    public function a_replaced_one_rules_nothing_today_and_is_found_for_a_case_of_last_year(): void
    {
        $year = (int) self::day() - 1;
        $id = $this->holds($this->ours, 'Returned parcels', 'Pay back within 14 days.', $year.'-01-01', self::day(10));
        $this->holds($this->ours, 'Returned parcels', 'Pay back within 3 days.', self::day(9), of: $id);

        $now = $this->on('GET', 'procedures/'.$id)->assertOk()->json('data');
        $held = $this->on('GET', "procedures/{$id}?on_day={$year}-06-01")->assertOk()->json('data');
        $text = static fn (array $its): ?string => array_column($its['versions'], 'text', 'id')[$its['holds']] ?? null;
        $this->assertSame(['Pay back within 3 days.', 'Pay back within 14 days.', null], [$text($now), $text($held), $text($this->on('GET', "procedures/{$id}?on_day=2020-01-01")->json('data'))]);

        // The search finds what holds. Asked about a year that is over it finds what held then, and says so.
        $this->assertCount(1, $this->found('parcels'));
        $found = $this->found("parcels {$year}");
        $this->assertCount(2, $found);
        $this->assertStringContainsString('in force', $found[0]['subtitle']);
        $this->assertStringContainsString('held from', $found[1]['subtitle']);
        $this->assertStringContainsString("on_day={$year}-01-01", $found[1]['to']);
    }

    /** On the first of March, with one to come in April and another in May. */
    #[Test]
    public function one_that_has_not_begun_is_not_told_as_one_that_held_this_year(): void
    {
        $this->travelTo('2026-03-01 09:00:00');
        $id = $this->holds($this->ours, 'Returned parcels', 'Pay back within 14 days.', '2026-01-01', '2026-02-10');
        $this->holds($this->ours, 'Returned parcels', 'Pay back within 9 days.', '2026-02-11', '2026-03-31', of: $id);
        $this->holds($this->ours, 'Returned parcels', 'Pay back within 7 days.', '2026-04-01', '2026-04-30', of: $id);
        $this->holds($this->ours, 'Returned parcels', 'Pay back within 3 days.', '2026-05-01', of: $id);
        $this->assertSame(['Number 1, version 2, in force', 'Number 1, version 1, held from 1 January 2026 to 10 February 2026 and not today'], array_map(static fn (array $one): string => explode(', ', $one['subtitle'], 2)[1], $this->found('parcels 2026')));
        $this->assertSame([true, true, false], $this->inside(fn (InForce $its): array => array_map(fn (int $version): bool => $its->version($this->insider, [$this->ours], $id, $version) !== null, [1, 2, 3])));
    }

    #[Test]
    public function two_versions_whose_days_overlap_cannot_be(): void
    {
        $id = $this->holds($this->ours, 'Returned parcels', 'Pay back within 14 days.', self::day(100));
        $held = (array) DB::table('enterprise_procedure_versions')->where('enterprise_procedure_id', $id)->first();
        $this->assertThrows(fn () => DB::transaction(fn () => DB::table('enterprise_procedure_versions')->insert(['version' => 2, 'from_day' => self::day(5)] + array_diff_key($held, ['id' => true]))));
        $this->assertThrows(fn () => DB::transaction(fn () => DB::table('enterprise_procedure_versions')->insert(['version' => 2, 'from_day' => self::day(200), 'to_day' => self::day(100)] + array_diff_key($held, ['id' => true]))));

        // A new one ends the one before it on the day before.
        $this->on('POST', "procedures/{$id}/versions", $this->procedureSays(['text' => 'Pay back within 3 days.']), $this->owner)->assertCreated();
        $draft = $this->on('GET', 'procedures/'.$id, by: $this->owner)->json('data.versions.0');
        $this->on('POST', "procedures/{$id}/approval", ['lock_version' => $draft['lock_version'], 'from' => self::day(-3), 'review_on' => self::day(-90)], $this->owner)->assertOk();
        $this->approve($this->insider)->assertOk();
        $this->assertSame([[1, self::day(100), self::day(-2)], [2, self::day(-3), null]], DB::table('enterprise_procedure_versions')->where('enterprise_procedure_id', $id)->orderBy('version')->get()->map(static fn (object $one): array => [$one->version, $one->from_day, $one->to_day])->all());
    }

    #[Test]
    public function a_reader_of_one_company_finds_nothing_of_another_by_any_way(): void
    {
        $id = $this->holds($this->theirs, 'Their returned parcels', 'Their secret parcels.', self::day(5));
        $this->on('GET', 'procedures/'.$id)->assertNotFound();
        $this->on('GET', 'procedures/'.$id, company: $this->theirs)->assertNotFound();

        foreach ([['POST', '/versions'], ['PUT', '/draft'], ['PUT', '/about'], ['POST', '/approval'], ['POST', '/end']] as [$method, $what]) {
            $this->on($method, 'procedures/'.$id.$what, $this->procedureSays(['lock_version' => 1, 'from' => self::day(), 'review_on' => self::day(-9), 'last_day' => self::day()]))->assertNotFound();
        }

        $this->assertSame([], $this->found('parcels'));
        $this->assertCount(1, $this->found('parcels', $this->stranger));
        $this->assertStringNotContainsString('Their', json_encode($this->seen('procedures')['blocks']));
        $this->assertNull($this->inside(fn (InForce $its) => $its->on($this->insider, $this->theirs, $id, self::day())));
        $this->assertNull($this->inside(fn (InForce $its) => $its->version($this->insider, [$this->ours, $this->theirs], $id, 1)));
    }

    #[Test]
    public function one_that_asks_for_a_right_is_not_there_for_whoever_lacks_it(): void
    {
        $id = $this->procedure(['title' => 'Which discount is given', 'text' => 'Up to the cost of a parcel.', 'needs' => [P::FINANCE_VIEW_PROFIT]]);
        $this->assertCount(1, $this->found('discount'));
        $this->assertCount(1, self::block($this->seen('procedures'), 'procedures')['rows']);

        $reader = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_KEEP_PROCEDURES], [$this->books['ours']->id]);
        $this->on('GET', 'procedures/'.$id, by: $reader)->assertNotFound();
        $this->on('POST', "procedures/{$id}/versions", $this->procedureSays(), $reader)->assertNotFound();
        $this->assertSame([], $this->found('discount', $reader));
        $this->assertStringNotContainsString('discount', strtolower(json_encode($this->seen('procedures', $reader)['blocks'])));
        // Nor does somebody write one they could not read themselves.
        $this->on('POST', 'procedures', $this->procedureSays(['needs' => [P::FINANCE_VIEW_PROFIT]]), $reader)->assertUnprocessable()->assertJsonPath('problems.0', 'you_would_not_read_it');
        $this->on('POST', 'procedures', $this->procedureSays(['needs' => ['no.such_right']]))->assertUnprocessable();
    }

    /** Two hundred pages, and the answer stands on one of them. */
    #[Test]
    public function of_a_paper_of_two_hundred_pages_the_passage_that_answers_is_told(): void
    {
        $pages = implode("\n", array_map(static fn (int $page): string => "{$page}. Section {$page}\n".str_repeat("The rules of section {$page} are kept by everybody who works there. ", 30).($page === 143 ? "\nA broken bottle is written down and paid back at once." : ''), range(1, 200)));
        $paper = $this->paperThatSays($pages);
        $id = $this->holds($this->ours, 'Handbook of the shop', '', self::day(5), paper: $paper);

        $started = microtime(true);
        $found = $this->inside(fn (InForce $its) => $its->meeting($this->insider, [$this->ours], ['broken', 'bottle'], 5));
        $this->assertLessThan(3.0, microtime(true) - $started);
        $this->assertStringContainsString('A broken bottle is written down', $found[0]->passage);
        $this->assertSame('143. Section 143', $found[0]->heading);
        $this->assertLessThan(1_500, mb_strlen($found[0]->passage));
        $this->assertCount(1, $this->found('broken bottle'));
        $this->assertTrue($this->on('GET', 'procedures/'.$id)->json('data.versions.0.paper_has_words'));

        // Whoever may not open the paper in the archive does not read it here either.
        $reader = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS], [$this->books['ours']->id]);
        $this->assertSame([], $this->found('broken bottle', $reader));
        $this->assertNull($this->on('GET', 'procedures/'.$id, by: $reader)->assertOk()->json('data.versions.0.paper.title'));
    }

    /** The archive reads the same file once more and finds other words in it. Nobody agreed to those. */
    #[Test]
    public function a_paper_that_is_read_again_changes_nothing_of_what_was_agreed(): void
    {
        $paper = $this->paperThatSays('A broken bottle is paid back within 14 days.');
        $id = $this->on('POST', 'procedures', $this->procedureSays(['title' => 'Handbook', 'summary' => null, 'text' => null, 'legal_document_id' => $paper]))->assertCreated()->json('data.id');
        $this->agreeOn('procedures/'.$id);
        $says = fn (): array => array_map(static fn (Found $one): string => $one->passage, $this->inside(fn (InForce $its) => $its->meeting($this->insider, [$this->ours], ['broken', 'bottle'], 5)));
        $told = fn (): array => array_intersect_key($this->on('GET', 'procedures/'.$id)->json('data.versions.0'), ['paper_has_words' => 1, 'paper_says_otherwise' => 1]);
        $this->assertSame(['paper_has_words' => true, 'paper_says_otherwise' => false], $told());

        $this->paperThatSays('A broken bottle is paid back within 14 days.', 2, $paper);
        $this->assertFalse($told()['paper_says_otherwise']);
        $this->paperThatSays('A broken bottle is never paid back.', 3, $paper);
        $this->assertSame(['A broken bottle is paid back within 14 days.'], $says());
        $this->assertTrue($told()['paper_says_otherwise']);

        // What it says now holds once somebody else said yes to another version of it.
        $this->on('POST', "procedures/{$id}/versions", $this->procedureSays(['title' => 'Handbook', 'summary' => null, 'text' => null, 'legal_document_id' => $paper]))->assertCreated();
        $this->agreeOn('procedures/'.$id, self::day(-1));
        $this->travel(1)->days();
        $this->assertSame(['A broken bottle is never paid back.'], $says());
        $this->assertFalse($told()['paper_says_otherwise']);
    }

    #[Test]
    public function nobody_says_yes_to_one_whose_paper_they_may_not_open(): void
    {
        $paper = $this->paperThatSays('The maker is paid within 40 days.', kind: 'contract');
        $id = $this->on('POST', 'procedures', $this->procedureSays(['text' => null, 'legal_document_id' => $paper]), $this->owner)->assertCreated()->json('data.id');
        $this->on('POST', "procedures/{$id}/approval", ['lock_version' => 1, 'from' => self::day(), 'review_on' => self::day(-90)], $this->owner)->assertOk();
        $this->assertFalse($this->on('GET', 'procedures/'.$id)->json('data.versions.0.approval.may_decide'));
        $this->approve($this->insider)->assertForbidden();
        $this->assertNull($this->on('GET', 'procedures/'.$id)->json('data.holds'));
    }

    #[Test]
    public function one_person_asks_more_of_its_readers_and_less_only_with_the_yes_of_somebody_else(): void
    {
        $id = $this->procedure(['title' => 'Which discount is given', 'text' => 'Up to the cost of a parcel.', 'needs' => [P::FINANCE_VIEW_PROFIT]]);
        $about = fn (array $needs): TestResponse => $this->on('PUT', "procedures/{$id}/about", ['needs' => $needs, 'owner_id' => $this->owner->id, 'keeps_months' => null]);
        $values = static fn (?array $its): ?array => $its === null ? null : array_column($its, 'value');
        $reader = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS], [$this->books['ours']->id]);

        $its = $about([])->assertOk()->json('data');
        $this->assertSame([[P::FINANCE_VIEW_PROFIT], []], [$values($its['needs']), $values($its['needs_then'])]);
        $this->assertSame([[2, 'draft', 'Up to the cost of a parcel.'], [1, 'in_force', 'Up to the cost of a parcel.']], array_map(static fn (array $one): array => [$one['version'], $one['standing'], $one['text']], $its['versions']));
        $this->on('GET', 'procedures/'.$id, by: $reader)->assertNotFound();
        $this->assertSame([], $this->found('discount', $reader));

        // Taken back by asking for the same again, and asked for once more beside another right, which holds at once.
        $this->assertNull($about([P::FINANCE_VIEW_PROFIT])->json('data.needs_then'));
        $its = $about([P::LEGAL_VIEW])->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([P::FINANCE_VIEW_PROFIT, P::LEGAL_VIEW], $values($its['needs']));
        $about([])->assertOk();

        $draft = $this->on('GET', 'procedures/'.$id)->json('data.versions.0');
        $this->on('POST', "procedures/{$id}/approval", ['lock_version' => $draft['lock_version'], 'from' => self::day(-1), 'review_on' => self::day(-90)])->assertOk();
        $this->assertSame([], json_decode((string) DB::table('approvals')->orderByDesc('id')->value('payload'), true)['needs_then']);
        $this->approve($this->insider)->assertUnprocessable();
        $this->on('GET', 'procedures/'.$id, by: $reader)->assertNotFound();
        $this->approve($this->owner)->assertOk();

        // It is open now, and the version before it, about which nobody was asked, is not.
        $its = $this->on('GET', 'procedures/'.$id, by: $reader)->assertOk()->json('data');
        $this->assertSame([[], [2], null, true], [$its['needs'], array_column($its['versions'], 'version'), $its['holds'], $its['is_withheld']]);
        $this->travel(1)->days();
        $this->assertCount(1, $this->found('discount', $reader));
        $this->assertFalse($this->on('GET', 'procedures/'.$id, by: $reader)->json('data.is_withheld'));
    }

    #[Test]
    public function words_are_kept_as_long_as_was_said_and_that_it_was_there_for_ever(): void
    {
        $id = $this->holds($this->ours, 'Returned parcels', 'The old secret way.', self::day(900), self::day(400));
        $this->holds($this->ours, 'Returned parcels', 'The new way.', self::day(399), of: $id);
        $work = fn (): int => $this->unattended($this->ours, fn (): int => app(Keeping::class)->work($this->ours->refresh()));
        $this->assertSame(0, $work());
        $this->on('PUT', "procedures/{$id}/about", ['needs' => [], 'owner_id' => $this->insider->id, 'keeps_months' => 6])->assertOk();
        $this->assertSame([1, 0], [$work(), $work()]);
        $old = $this->on('GET', 'procedures/'.$id)->json('data.versions.1');
        $this->assertSame([null, 'replaced', 'Returned parcels'], [$old['text'], $old['standing'], $old['title']]);
        $this->assertNotNull($old['forgotten_on']);
        $this->assertStringNotContainsString('old secret', json_encode(DB::table('enterprise_procedure_versions')->get()));
        $this->assertNotNull(DB::table('enterprise_procedure_versions')->where('version', 1)->value('text_sha256'));
    }

    #[Test]
    public function the_list_says_what_is_due_and_finds_by_words_and_state(): void
    {
        $due = $this->procedure();
        DB::table('enterprise_procedure_versions')->where('enterprise_procedure_id', $due)->update(['from_day' => self::day(100), 'review_on' => self::day(1)]);
        $this->procedure(['title' => 'Greet a customer', 'text' => 'Say good morning.']);
        $this->on('POST', 'procedures', $this->procedureSays(['title' => 'Close the shop', 'text' => 'Turn the key.']))->assertCreated();
        $told = $this->seen('procedures');
        $this->assertSame(['due' => '1', 'in_force' => '2', 'waiting' => '0', 'draft' => '1'], self::tiles($told));
        $states = array_map(static fn (array $one): string => $one['state'], self::cells($told, 'procedures'));
        ksort($states);
        $this->assertSame(['Close the shop' => 'Has a draft', 'Greet a customer' => 'In force', 'Take back an order' => 'Due for review'], $states);
        $this->assertSame(['Greet a customer'], array_keys(self::cells($this->seen('procedures', with: ['search' => 'morning']), 'procedures')));
        $this->assertSame(['Close the shop'], array_keys(self::cells($this->seen('procedures', with: ['state' => 'draft']), 'procedures')));
    }

    /** @return list<array<string, mixed>> what the search of the platform finds of procedures */
    private function found(string $words, ?User $by = null): array
    {
        $groups = $this->actingAs($by ?? $this->insider)->getJson('/api/v1/search?'.http_build_query(['q' => $words]))->assertOk()->json('data.groups');

        return array_column($groups, 'results', 'type')['enterprise.procedures'] ?? [];
    }

    private function paperThatSays(string $words, int $version = 1, ?int $paper = null, string $kind = 'product_certificate'): int
    {
        return $this->unattended($this->ours, function () use ($words, $version, $paper, $kind): int {
            $paper ??= (int) $this->paperOf($this->ours, $kind, 'Invented handbook')->id;
            LegalDocumentExtraction::query()->forceCreate([
                'legal_entity_id' => $this->ours->id, 'legal_document_id' => $paper, 'version' => $version, 'state' => 'extracted', 'reader' => 'fixture', 'reader_version' => '1', 'paged' => true, 'flags' => [], 'characters' => mb_strlen($words), 'pages' => 200, 'text' => $words, 'text_sha256' => hash('sha256', $words), 'source_sha256' => str_repeat('a', 64), 'read_at' => now(),
            ]);

            return $paper;
        });
    }

    private function inside(Closure $does): mixed
    {
        return $this->unattended($this->ours, static fn (): mixed => $does(app(InForce::class)));
    }

    private function inCompanyAsOwner(LegalEntity $company, Closure $does): mixed
    {
        return $this->inCompany($company, $this->owner, $does);
    }
}
