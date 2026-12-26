<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\AuthorityInView;
use App\Domain\Access\Book;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyAuthorityDesk;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityAuthorityDesk;
use App\Domain\Access\Escalation;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Chat\ReadScope;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiService;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\Dealings;
use App\Domain\Legal\Derived\DealingsInTheBooks;
use App\Domain\Legal\Derived\Traded;
use App\Domain\Legal\Derived\TradeInTheBooks;
use App\Domain\Legal\Officer\OnBehalfOf;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Navigation\PageAccess;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Planning\Needed;
use App\Domain\Support\KeptAnswer;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Offices\OfficeDesk;
use App\Http\Resources\UserResource;
use App\Models\Approval;
use App\Models\StrategyPlan;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use RuntimeException;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\LinksALegalEntity;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** While a ceiling stands, nobody holds more than its list, however it is asked and whatever was kept before. */
final class AuthorityCeilingTest extends TestCase
{
    use EngagesAnAdviser, LinksALegalEntity, RefreshDatabase, StrategyWorld;

    /** Given to one person for one company, with what it refines. */
    private const FOR_A_COMPANY = P::TAX_VIEW_EXPOSURE;

    private const FOR_AN_ENTITY = P::BOOKS_RECORD;

    private AuthorityCeiling $ceiling;

    private ?int $office = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheStrategy([P::SALES_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_TAX, P::LEGAL_VIEW]);
        $this->ceiling = app(AuthorityCeiling::class);
    }

    // ── Every way of asking ──────────────────────────────────────────────────────

    #[Test]
    public function no_way_of_asking_finds_a_right_outside_the_list_with_anybody_and_what_is_on_it_is_held_as_before(): void
    {
        $every = array_keys(P::catalogue());
        $people = $this->everyKindOfPerson();
        $everAnswered = [];

        foreach ($people as $kind => $person) {
            $this->readingAs($person, function () use ($kind, $person, $every, &$everAnswered): void {
                $snapshot = ReadScope::for($person, app(CompanyContext::class));

                // Of somebody who is no owner, what is on their account in one way or another.
                $theirs = array_map(static fn (string $one): string => explode(CompanyAuthority::FOR_ONE, $one)[0], $person->authorityOnRecord());

                foreach ($person->is_owner ? $every : array_unique($theirs) as $key) {
                    $ask = fn (): array => $this->askedInEveryWay($person, $key, $snapshot);
                    $before = $ask();
                    $everAnswered += array_filter($before);

                    self::assertSame($before, $this->ceiling->within($every, $ask), "{$key} of {$kind}");
                    self::assertSame([], array_filter($this->ceiling->within(array_values(array_diff($every, [$key])), $ask)), "{$key} of {$kind}");
                }
            });
        }

        // A way that never says yes would pass above without holding anything.
        $ways = array_keys($this->askedInEveryWay($this->owner, P::STRATEGY_VIEW, ReadScope::for($this->owner, app(CompanyContext::class))));
        self::assertSame([], array_diff($ways, array_keys($everAnswered)));
    }

    #[Test]
    public function every_question_the_rights_of_a_company_answer_is_among_those_asked_here(): void
    {
        $asked = array_keys($this->askedInEveryWay($this->owner, P::STRATEGY_VIEW, ReadScope::for($this->owner, app(CompanyContext::class))));

        foreach (get_class_methods(CompanyAuthority::class) as $method) {
            $takes = array_map(static fn ($one): string => $one->getName(), (new ReflectionMethod(CompanyAuthority::class, $method))->getParameters());

            if (array_intersect($takes, ['permission', 'permissions']) !== [] && $method !== 'isAboutTheWhole') {
                self::assertContains($method, $asked, "CompanyAuthority::{$method}() tells who holds what and is not held to the ceiling by a test");
            }
        }
    }

    // ── What it does and does not ────────────────────────────────────────────────

    #[Test]
    public function an_owner_under_it_is_somebody_who_holds_its_list_and_keeps_their_companies(): void
    {
        $companies = CompanyContext::openTo($this->owner);

        $this->ceiling->within([P::SALES_VIEW], function () use ($companies): void {
            self::assertTrue($this->owner->hasPermission(P::SALES_VIEW));
            self::assertFalse($this->owner->hasPermission(P::FINANCE_VIEW));
            self::assertSame([P::SALES_VIEW], $this->owner->grantedPermissionKeys());
            self::assertFalse($this->owner->actsAsOwner());
            // What only an owner may do names no permission, so it is on no list.
            self::assertSame([P::SALES_VIEW], Escalation::mayGive($this->owner));
            self::assertTrue(Escalation::isOwnAuthority($this->owner, $this->owner));
            self::assertSame($companies, CompanyContext::openTo($this->owner));
        });

        self::assertTrue($this->owner->actsAsOwner());
        self::assertTrue($this->owner->hasPermission(P::FINANCE_VIEW));
    }

    #[Test]
    public function it_gives_nothing_to_whoever_lacks_it(): void
    {
        $this->ceiling->within([P::PURCHASES_VIEW, P::ADMIN_VIEW_AUDIT_LOG, P::SALES_VIEW], function (): void {
            self::assertSame([P::SALES_VIEW], $this->insider->grantedPermissionKeys());
        });
    }

    #[Test]
    public function one_inside_another_leaves_what_is_on_both_lists(): void
    {
        $this->ceiling->within([P::SALES_VIEW, P::LEGAL_VIEW], function (): void {
            $this->ceiling->within([P::LEGAL_VIEW, P::FINANCE_VIEW], fn () => self::assertSame([P::LEGAL_VIEW], $this->ceiling->permissions()));

            self::assertSame([P::LEGAL_VIEW, P::SALES_VIEW], $this->ceiling->permissions());
        });

        self::assertNull($this->ceiling->permissions());
    }

    #[Test]
    public function a_refinement_opens_nothing_where_what_it_refines_is_not_on_the_list(): void
    {
        $this->ceiling->within([P::FINANCE_VIEW_TAX], fn () => self::assertFalse($this->owner->hasPermission(P::FINANCE_VIEW_TAX)));
        $this->ceiling->within([P::FINANCE_VIEW, P::FINANCE_VIEW_TAX], fn () => self::assertTrue($this->owner->hasPermission(P::FINANCE_VIEW_TAX)));

        // Each list holds it with another half of what it takes.
        $this->ceiling->within([P::FINANCE_VIEW, P::FINANCE_VIEW_TAX], fn () => $this->ceiling->within([P::FINANCE_VIEW_TAX], fn () => self::assertSame([], $this->ceiling->permissions())));
    }

    #[Test]
    public function an_empty_list_leaves_nobody_anything_and_a_word_nobody_knows_opens_nothing(): void
    {
        $this->ceiling->within([], fn () => self::assertFalse($this->owner->hasPermission(P::SALES_VIEW)));
        $this->ceiling->within(['everything'], fn () => self::assertFalse($this->owner->hasPermission('everything')));
    }

    #[Test]
    public function it_is_lifted_when_the_work_breaks(): void
    {
        ReadOnce::during(function (): void {
            try {
                $this->ceiling->within([P::SALES_VIEW], static fn () => throw new RuntimeException('It broke.'));
                self::fail('The work did not break.');
            } catch (RuntimeException) {
            }

            self::assertFalse($this->ceiling->stands());
            self::assertSame('', $this->ceiling->mark().ReadOnce::mark());
            self::assertTrue($this->owner->hasPermission(P::FINANCE_VIEW));
        });
    }

    #[Test]
    public function what_would_be_read_after_it_is_lifted_is_refused(): void
    {
        $reads = function (): Generator {
            yield $this->owner->hasPermission(P::FINANCE_VIEW);
        };

        $late = [
            $reads, static fn (): Closure => $reads, static fn () => User::query()->cursor(),
            static fn () => StrategyPlan::query(), static fn () => DB::table('users'), fn () => $this->owner->companyAccess(),
            fn () => new UserResource($this->owner), fn () => UserResource::collection([$this->owner]),
            static fn () => response()->streamDownload(static fn () => print ('late'), 'a.csv'),
            static fn (): array => ['of' => ['rows' => User::query()->lazy()]], static fn () => collect([User::query()]),
            static fn () => new Paginator([User::query()], 10),
        ];

        foreach ($late as $late) {
            try {
                $this->ceiling->within([P::SALES_VIEW], $late);
                self::fail('Something that is read later was handed out.');
            } catch (LogicException) {
                self::assertFalse($this->ceiling->stands());
            }
        }
    }

    #[Test]
    public function what_was_read_under_it_comes_out(): void
    {
        $read = ['a word', 4, null, ['rows' => [1.5, [true]]], $this->owner, User::query()->get(), new Paginator([$this->owner], 10), DateRange::preset('this_month'), response()->json(['a' => 1])];

        foreach ($read as $one) {
            self::assertSame($one, $this->ceiling->within([P::SALES_VIEW], static fn (): mixed => $one));
        }
    }

    #[Test]
    public function a_job_put_on_the_queue_under_it_runs_without_it(): void
    {
        config(['queue.default' => 'database']);
        $owner = (int) $this->owner->id;

        $this->ceiling->within([P::SALES_VIEW], static function () use ($owner): void {
            dispatch(static function (): void {
                app(AuthorityCeiling::class)->within([P::LEGAL_VIEW], static fn () => throw new RuntimeException('This one breaks under its own.'));
            });
            dispatch(static function () use ($owner): void {
                Cache::put('what-the-job-saw', User::query()->findOrFail($owner)->hasPermission(P::FINANCE_VIEW) && ! app(AuthorityCeiling::class)->stands());
            });
        });

        self::assertSame(2, DB::table('jobs')->count());
        // A worker ends itself above 128 MB, which a long run of tests is past.
        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0, '--tries' => 1, '--memory' => PHP_INT_MAX]);
        self::assertTrue(Cache::get('what-the-job-saw'));
    }

    // ── What is kept ─────────────────────────────────────────────────────────────

    #[Test]
    public function what_a_person_was_worked_out_to_hold_is_right_on_both_sides_whichever_was_asked_first(): void
    {
        $given = $this->everyKindOfPerson();

        foreach (['for a company' => [self::FOR_A_COMPANY, 'companyPermissions'], 'for an entity' => [self::FOR_AN_ENTITY, 'entityPermissions']] as $kind => [$key, $kept]) {
            $first = $given[$kind]->fresh();
            $this->ceiling->within([P::SALES_VIEW], static fn () => self::assertSame([], $first->{$kept}()));
            self::assertArrayHasKey($key, $first->{$kept}(), $kind);
            $this->ceiling->within([P::SALES_VIEW], static fn () => self::assertSame([], $first->{$kept}()));
        }

        $insider = $this->insider->fresh();
        $this->ceiling->within([P::SALES_VIEW], static fn () => self::assertSame([P::SALES_VIEW], $insider->grantedPermissionKeys()));
        self::assertContains(P::FINANCE_VIEW, $insider->grantedPermissionKeys());
    }

    #[Test]
    public function it_is_part_of_every_key_and_of_none_where_none_stands(): void
    {
        $this->readingAs($this->owner, function (): void {
            $keys = fn (): array => [
                app(CompanyContext::class)->cacheFingerprint(),
                app(LegalEntityContext::class)->cacheFingerprint(),
                $this->figuresOf($this->owner)->fingerprint('one'),
                $this->owner->authorityOnRecord(),
            ];
            $free = $keys();
            $sales = $this->ceiling->within([P::SALES_VIEW], $keys);
            $legal = $this->ceiling->within([P::LEGAL_VIEW], $keys);

            foreach ($free as $at => $key) {
                self::assertCount(3, array_unique([json_encode($key), json_encode($sales[$at]), json_encode($legal[$at])]), 'key '.$at);
            }

            self::assertSame($free, $keys());
            self::assertSame($this->ceiling->within([P::LEGAL_VIEW, P::SALES_VIEW], $keys), $this->ceiling->within([P::SALES_VIEW, P::LEGAL_VIEW], $keys));
        });
    }

    #[Test]
    public function nothing_read_or_kept_on_one_side_is_told_on_the_other(): void
    {
        $sees = fn (): array => ['finance' => $this->owner->hasPermission(P::FINANCE_VIEW)];
        $ways = [
            'read once' => static fn (): array => ReadOnce::of('what the owner sees', $sees),
            'read once in view' => static fn (): array => app(LegalEntityContext::class)->once('what the owner sees', $sees),
            // Told under a key that forgot the ceiling.
            'kept' => static fn (): array => KeptAnswer::of('what-the-owner-sees', 'the same', $sees)[0],
        ];

        ReadOnce::during(function () use ($ways): void {
            foreach ($ways as $name => $ask) {
                foreach ([1, 2] as $time) {
                    self::assertSame(['finance' => true], $ask(), $name);
                    self::assertSame(['finance' => false], $this->ceiling->within([P::SALES_VIEW], $ask), $name);
                }
            }
        });
    }

    #[Test]
    public function a_figure_kept_for_the_owner_is_withheld_from_them_under_it(): void
    {
        $this->readingAs($this->owner, function (): void {
            $told = fn (): string => (string) json_encode(app(KpiService::class)->dashboard($this->figuresOf($this->owner)));
            $before = $told();
            $under = $this->ceiling->within([P::SALES_VIEW], $told);

            self::assertStringNotContainsString('not_permitted', $before);
            self::assertStringContainsString('not_permitted', $under);
            self::assertStringNotContainsString('not_permitted', $told());
        });
    }

    // ── Records and people ───────────────────────────────────────────────────────

    #[Test]
    public function a_record_that_takes_a_right_outside_the_list_is_not_there(): void
    {
        $this->readingAs($this->owner, function (): void {
            $counted = fn (): array => array_map(
                static fn (array $needs): int => (int) DB::query()->fromSub(StrategyPlan::query()->toBase(), 'seen')->whereJsonContains('needs', $needs)->count(),
                [[P::FINANCE_VIEW], [P::SALES_VIEW]],
            );
            $this->planThatNeeds(P::FINANCE_VIEW);
            $this->planThatNeeds(P::SALES_VIEW);

            self::assertSame([1, 1], $counted());
            self::assertSame([0, 1], $this->ceiling->within([P::SALES_VIEW], $counted));
        });

        // Nobody at the screen reads past it either.
        $seen = fn (): int => StrategyPlan::query()->count();
        self::assertSame(2, $this->unattended($this->ours, $seen));
        self::assertSame(1, $this->ceiling->within([P::SALES_VIEW], fn (): int => $this->unattended($this->ours, $seen)));
    }

    #[Test]
    public function work_done_for_nobody_asks_for_the_figures_the_list_opens_and_for_no_other(): void
    {
        $nobody = fn (Closure $ask): mixed => app(CompanyContext::class)->runOver([(int) $this->books['ours']->id], $ask);
        $refused = static function (array $asked): bool {
            try {
                AnalyticsQuery::forNobody($asked, MetricContext::from(app(CompanyContext::class), DateRange::preset('this_month'), 'KWD'));

                return false;
            } catch (InvalidAnalyticsQuery $why) {
                return $why->status === 403;
            }
        };
        // The first figure behind each permission, and one that is cut and filtered by a customer.
        $asks = [];

        foreach (MetricRegistry::ids() as $id) {
            $asks[MetricRegistry::get($id)->permission] ??= ['metrics' => [$id]];
        }

        self::assertGreaterThan(10, count($asks));
        $every = array_keys(P::catalogue());

        foreach ($asks as $permission => $asked) {
            self::assertFalse($nobody(static fn (): bool => $refused($asked)), $permission);
            self::assertFalse($this->ceiling->within($every, static fn (): bool => $nobody(static fn (): bool => $refused($asked))), $permission);
            self::assertTrue($this->ceiling->within(array_values(array_diff($every, [$permission])), static fn (): bool => $nobody(static fn (): bool => $refused($asked))), $permission);
        }

        foreach ([['metrics' => ['revenue'], 'dimensions' => ['customer']], ['metrics' => ['revenue'], 'filters' => ['customer' => [900]]]] as $asked) {
            self::assertFalse($this->ceiling->within([P::SALES_VIEW, P::SALES_VIEW_CUSTOMERS], static fn (): bool => $nobody(static fn (): bool => $refused($asked))));
            self::assertTrue($this->ceiling->within([P::SALES_VIEW], static fn (): bool => $nobody(static fn (): bool => $refused($asked))));
        }

        $measures = static fn (): array => array_unique(array_merge(...array_map(BudgetMeasure::permissions(...), BudgetMeasure::readableBy(null))));
        self::assertSame([P::SALES_VIEW], array_values($this->ceiling->within([P::SALES_VIEW], $measures)));
        self::assertGreaterThan(1, count($measures()));
    }

    #[Test]
    public function a_figure_of_a_company_is_withheld_from_work_done_for_nobody_as_from_the_owner(): void
    {
        $this->mirror('ours')->invoice('S/1', '2026-05-04', ['untaxed' => '1000.500']);
        $of = fn (string $id): Closure => fn (): array => [
            ($figure = app(CompanyFigures::class)->metric($this->ours, $id, DateRange::of('2026-05-01', '2026-05-31'))->metric)->isAvailable(), $figure->reason,
        ];

        self::assertSame([true, null], $this->unattended($this->ours, $of('invoiced_total')));

        foreach (['invoiced_total', 'outstanding_balance'] as $id) {
            self::assertSame([false, Unavailable::NOT_PERMITTED], $this->ceiling->within([P::SALES_VIEW], fn (): array => $this->unattended($this->ours, $of($id))));
            self::assertSame([false, Unavailable::NOT_PERMITTED], $this->ceiling->within([P::SALES_VIEW], fn (): array => $this->readingAs($this->owner, $of($id))));
        }

        $list = [P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE, P::FINANCE_VIEW];
        self::assertSame([true, null], $this->ceiling->within($list, fn (): array => $this->unattended($this->ours, $of('invoiced_total'))));
    }

    #[Test]
    public function whom_a_company_dealt_with_is_withheld_where_it_is_shown_and_read_where_a_rule_asks(): void
    {
        $books = [(int) $this->books['ours']->id];
        $says = fn (bool $isShown, string $figure): ?string => $this->unattended($this->ours, fn (): ?string => (in_array($figure, [DealingFigure::OPERATING_EXPENSES], true)
            ? new Traded(app(TradeInTheBooks::class), null, $isShown) : new Dealings(app(DealingsInTheBooks::class), null, $isShown)
        )->figure($figure, $this->ours, $books, CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-05-31'), 'KWD')->amount->reason);

        foreach ([DealingFigure::SALES_ABROAD, DealingFigure::OPERATING_EXPENSES] as $figure) {
            self::assertNotSame(Unavailable::NOT_PERMITTED, $says(true, $figure));
            self::assertSame(Unavailable::NOT_PERMITTED, $this->ceiling->within([P::SALES_VIEW], fn (): ?string => $says(true, $figure)));
            self::assertSame($says(false, $figure), $this->ceiling->within([P::SALES_VIEW], fn (): ?string => $says(false, $figure)));
        }
    }

    #[Test]
    public function tasks_and_requests_of_the_strategy_center_are_there_for_nobody_only_where_the_list_opens_it(): void
    {
        $kind = app(TaskSubjects::class)->aboutTheWhole()[0];

        foreach ([$kind, Task::GENERAL] as $one) {
            Task::query()->withoutGlobalScopes()->forceCreate(['kind' => $one, 'title' => $one, 'scope_kind' => Task::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->ours->id, 'origin' => Task::BY_A_SCHEDULE]);
        }

        foreach ([ApprovalOperation::STRATEGY_DECISION_APPROVE, ApprovalOperation::PAYMENT_AUTHORISE] as $one) {
            Approval::query()->withoutGlobalScopes()->forceCreate([
                'operation' => $one, 'scope_kind' => Approval::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->ours->id, 'status' => Approval::PENDING,
                'payload' => [], 'payload_digest' => ApprovalDigest::of([]), 'requested_by' => $this->owner->id, 'subject_type' => 'x', 'subject_id' => 1,
            ]);
        }

        $listed = static fn (): array => [Task::query()->orderBy('id')->pluck('kind')->all(), Approval::query()->orderBy('id')->pluck('operation')->all()];
        $all = [[$kind, Task::GENERAL], [ApprovalOperation::STRATEGY_DECISION_APPROVE, ApprovalOperation::PAYMENT_AUTHORISE]];
        $rest = [[Task::GENERAL], [ApprovalOperation::PAYMENT_AUTHORISE]];

        foreach ([fn (): array => $this->unattended($this->ours, $listed), fn (): array => $this->readingAs($this->owner, $listed)] as $read) {
            self::assertSame($all, $read());
            self::assertSame($all, $this->ceiling->within([P::STRATEGY_VIEW], $read));
            self::assertSame($rest, $this->ceiling->within([P::LEGAL_VIEW], $read));
        }
    }

    #[Test]
    public function a_page_that_takes_a_right_outside_the_list_is_not_offered_to_the_owner(): void
    {
        $pages = fn (): array => array_intersect(['finance', 'sales'], array_keys(app(PageAccess::class)->for($this->owner)));

        self::assertSame(['finance', 'sales'], array_values($pages()));
        self::assertSame(['sales'], array_values($this->ceiling->within([P::SALES_VIEW], $pages)));
    }

    #[Test]
    public function an_officer_that_works_on_behalf_of_the_owner_stops_at_a_ceiling_around_it_and_obeys_one_inside(): void
    {
        $run = fn (array $needs, Closure $work): array => app(OnBehalfOf::class)->run((int) $this->owner->id, (int) $this->ours->id, $needs, $work);
        $sees = static fn (User $who): array => [$who->hasPermission(P::LEGAL_VIEW), $who->hasPermission(P::FINANCE_VIEW)];

        self::assertSame([[true, true], null], $run([P::LEGAL_VIEW], $sees));
        self::assertSame([[true, false], null], $this->ceiling->within([P::LEGAL_VIEW], fn (): array => $run([P::LEGAL_VIEW], $sees)));
        self::assertSame([[true, false], null], $run([P::LEGAL_VIEW], fn (User $who): array => $this->ceiling->within([P::LEGAL_VIEW], static fn (): array => $sees($who))));
        self::assertSame([null, OnBehalfOf::NOT_PERMITTED], $this->ceiling->within([P::SALES_VIEW], fn (): array => $run([P::LEGAL_VIEW], $sees)));
    }

    // ── The world ────────────────────────────────────────────────────────────────

    /** @return array<string, User> one for each way a right comes to somebody */
    private function everyKindOfPerson(): array
    {
        $company = $this->letInto($this->userWith([P::LEGAL_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_TAX, P::SALES_VIEW], [$this->books['ours']->id]));
        $entity = $this->letInto($this->userWith([P::LEGAL_VIEW, P::SALES_VIEW], [$this->books['ours']->id]), $this->ownBooks);

        foreach ([P::TAX_VIEW_REGISTRATIONS, self::FOR_A_COMPANY] as $key) {
            [, $problems] = app(CompanyAuthorityDesk::class)->give($this->owner, $company, $key, [(int) $this->books['ours']->id], 'They keep its tax', null, null);
            self::assertSame([], $problems, $key);
        }

        foreach ([P::BOOKS_VIEW_STATEMENTS, self::FOR_AN_ENTITY] as $key) {
            [, $problems] = app(EntityAuthorityDesk::class)->give($this->owner, $entity, $key, $this->ownBooks, 'They keep its books', null);
            self::assertSame([], $problems, $key);
        }

        $adviser = $this->adviserFromOutside();
        $this->engage($adviser, $this->ours);

        return ['owner' => $this->owner, 'role' => $this->insider, 'for a company' => $company->fresh(), 'for an entity' => $entity->fresh(), 'from outside' => $adviser];
    }

    /** @return array<string, bool> by the question, whether something answers that this person holds the right */
    private function askedInEveryWay(User $who, string $key, ReadScope $snapshot): array
    {
        $company = (int) $this->books['ours']->id;
        $entities = [(int) $this->ours->id, (int) $this->ownBooks->id];
        $some = static fn (Closure $holds): bool => array_any($entities, static fn (int $id): bool => $holds($id));
        $isAmong = static fn (iterable $people): bool => collect($people)->contains('id', $who->id);

        return [
            'hasPermission' => $who->hasPermission($key),
            'hasAnyPermission' => $who->hasAnyPermission($key),
            'firstMissing' => $who->firstMissing([$key]) === null,
            'mayTakeAway' => $who->mayTakeAway([$key]),
            'mayReadFiguresOf' => $who->mayReadFiguresOf($key),
            'grantedPermissionKeys' => in_array($key, $who->grantedPermissionKeys(), true),
            'companyPermissions' => isset($who->companyPermissions()[$key]),
            'entityPermissions' => isset($who->entityPermissions()[$key]),
            'covers' => app(AuthorityInView::class)->about([$company], static fn (): bool => app(AuthorityInView::class)->covers($who, $key)),
            'holds' => CompanyAuthority::holds($who, $key, $company),
            'holdsForAll' => CompanyAuthority::holdsForAll($who, $key, [$company]),
            'companyIdsHolding' => CompanyAuthority::companyIdsHolding($who, $key) !== [],
            'peopleHolding' => $isAmong(CompanyAuthority::peopleHolding($key, $company)),
            'whatOpened' => CompanyAuthority::whatOpened($who, [$key], [$company]) !== [],
            'holdsForAnOffice' => CompanyAuthority::holdsForAnOffice($who, $key, $this->office()),
            'holdsForEntity' => $some(static fn (int $id): bool => CompanyAuthority::holdsForEntity($who, $key, $id)),
            'holdsAt' => $some(static fn (int $id): bool => CompanyAuthority::holdsAt($who, $key, Book::ofEntity($id))),
            'peopleHoldingAt' => $some(static fn (int $id): bool => $isAmong(CompanyAuthority::peopleHoldingAt($key, Book::ofEntity($id)))),
            'holdsSomewhere' => CompanyAuthority::holdsSomewhere($who, $key),
            'coversEntity' => $some(static fn (int $id): bool => CompanyAuthority::coversEntity($who, $key, $id)),
            'a point of a plan' => $some(static fn (int $id): bool => Needed::holds($who, [$key], $id)),
            'a point of a plan, for nobody' => Needed::holds(null, [$key], $entities[0]),
            'a question asked before' => $snapshot->holds($key, [$company]),
            'a question asked now' => ReadScope::for($who, app(CompanyContext::class))->holds($key, [$company]),
            'a figure' => $this->figuresOf($who)->can($key),
        ];
    }

    /** The office of the company this is asked about, which is asked for the companies in it. */
    private function office(): int
    {
        return $this->office ??= (int) app(OfficeDesk::class)->forCompany($this->ours, $this->owner)->id;
    }

    private function figuresOf(User $who): MetricContext
    {
        return MetricContext::from(app(CompanyContext::class), DateRange::preset('this_month'), 'KWD');
    }

    private function planThatNeeds(string $permission): void
    {
        StrategyPlan::query()->forceCreate(['legal_entity_id' => $this->ours->id, 'needs' => [$permission], 'name' => 'A plan', 'started_by' => $this->owner->id]);
    }
}
