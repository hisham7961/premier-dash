<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Isolation;

use App\Domain\Access\Permissions as P;
use App\Domain\Research\Allowance;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\WebSearch;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Jobs\Strategy\CarryOnResearch;
use App\Jobs\Strategy\HoldTheBoard;
use App\Jobs\Strategy\LookAgain;
use App\Jobs\Strategy\LookAtAnAsset;
use App\Jobs\Strategy\LookAtAPlace;
use App\Jobs\Strategy\LookAtMarkets;
use App\Jobs\Strategy\LookAtRivals;
use App\Jobs\Strategy\LookAtTheBrowser;
use App\Jobs\Strategy\TakeATurn;
use App\Jobs\Strategy\TakeInAPageAboutUs;
use App\Jobs\Strategy\TakeInAPublicPage;
use App\Jobs\Strategy\WriteABrief;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsTheCenter;
use Tests\TestCase;

/**
 * Work of the center that waits in a queue: for whom it is done when it is its turn, and what it reaches.
 *
 * The kinds of work are read from their folder, so one added tomorrow is tried tomorrow.
 */
final class WhatWaitsInTheQueueTest extends TestCase
{
    use FillsTheCenter;
    use RefreshDatabase;

    /** @var \ArrayObject<int, string> what was asked for outside */
    private \ArrayObject $asked;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheStrategy();
        $this->nobodyAnswersOutside();
    }

    /** @return iterable<string, array{0: class-string}> */
    public static function kindsOfWork(): iterable
    {
        foreach (glob(__DIR__.'/../../../../app/Jobs/Strategy/*.php') ?: [] as $file) {
            // It asks how the browser of the installation is, and is about no company.
            if (basename($file, '.php') !== class_basename(LookAtTheBrowser::class)) {
                yield basename($file, '.php') => ['App\\Jobs\\Strategy\\'.basename($file, '.php')];
            }
        }
    }

    /** @param  class-string  $kind */
    #[Test]
    #[DataProvider('kindsOfWork')]
    public function work_that_names_the_records_of_another_company_reaches_none_of_them(string $kind): void
    {
        $this->fill($this->ours, 100_000);
        $this->fill($this->theirs, 300_000);
        $theirs = self::rowsOf($this->theirs);

        for ($nth = 1; $nth <= self::FEW; $nth++) {
            foreach ($this->jobsOf($kind, (int) $this->ours->id, 300_000 + $nth) as $job) {
                try {
                    $this->app->call([$job, 'handle']);
                } catch (ModelNotFoundException) {
                    // It is not there for this company, and the work ends with that.
                }

                method_exists($job, 'failed') && $job->failed(new \RuntimeException('Cut off'));
            }
        }

        $this->assertSame([], array_diff_assoc(self::rowsOf($this->theirs), $theirs));
        $this->assertStringNotContainsString('300001', json_encode($this->whatWasWrittenAbout('300001'), JSON_THROW_ON_ERROR));
    }

    /** @param  class-string  $kind */
    #[Test]
    #[DataProvider('kindsOfWork')]
    public function work_for_a_company_the_center_was_turned_off_for_meanwhile_does_nothing(string $kind): void
    {
        $this->fill($this->ours, 100_000);
        $this->turnFor($this->ours, false);
        $before = self::rowsOf($this->ours);

        for ($nth = 1; $nth <= self::FEW; $nth++) {
            foreach ($this->jobsOf($kind, (int) $this->ours->id, 100_000 + $nth) as $job) {
                $this->app->call([$job, 'handle']);
            }
        }

        $this->assertSame([], array_diff_assoc(self::rowsOf($this->ours), $before));
        $this->assertSame([], $this->asked->getArrayCopy());
    }

    /** @return iterable<string, array{0: class-string, 1: string}> with what it takes to ask for it */
    public static function workSomebodyAsksFor(): iterable
    {
        yield 'a run of research' => [CarryOnResearch::class, P::STRATEGY_MANAGE_WATCHLISTS];
        yield 'a look at what is followed' => [LookAgain::class, P::STRATEGY_MANAGE_WATCHLISTS];
        yield 'a look at a site of ours' => [LookAtAPlace::class, P::STRATEGY_MANAGE_WATCHLISTS];
        yield 'a page about us' => [TakeInAPageAboutUs::class, P::STRATEGY_MANAGE_WATCHLISTS];
        yield 'a reading of a competitor' => [LookAtRivals::class, P::STRATEGY_MANAGE_WATCHLISTS];
        yield 'a reading of a market' => [LookAtMarkets::class, P::STRATEGY_MANAGE_WATCHLISTS];
        yield 'an address of ours' => [LookAtAnAsset::class, P::STRATEGY_MANAGE_ASSETS];
        yield 'a meeting of the board' => [HoldTheBoard::class, P::STRATEGY_PREPARE];
        yield 'a brief' => [WriteABrief::class, P::STRATEGY_PREPARE];
    }

    /** @param  class-string  $kind */
    #[Test]
    #[DataProvider('workSomebodyAsksFor')]
    public function what_somebody_asked_for_is_done_only_while_they_may_still_ask_for_it(string $kind, string $permission): void
    {
        $everything = [P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES, P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_MANAGE_ASSETS, P::STRATEGY_PREPARE];
        $person = $this->letInto($this->userWith($everything, [$this->books['gulf']->id, $this->books['riyadh']->id]));
        $this->fill($this->twoBooks, 100_000);
        $this->askedBy($person);
        $work = fn (): array => [$this->changes($kind, $person), $this->asked->getArrayCopy()];

        // The right to it, one of the two sets of books, the account itself.
        foreach ([
            fn () => $person->permissionOverrides()->detach(DB::table('permissions')->where('key', $permission)->pluck('id')->all()),
            fn () => $person->companies()->detach($this->books['riyadh']->id),
            fn () => $person->forceFill(['is_active' => false])->save(),
        ] as $taken) {
            DB::beginTransaction();
            $taken();
            $this->assertSame([[], []], $work());
            DB::rollBack();
        }

        $this->assertNotSame([[], []], $work(), 'nothing would have been done for anybody');
    }

    #[Test]
    public function every_kind_of_work_that_is_given_a_person_is_among_them(): void
    {
        $named = [];

        foreach (self::kindsOfWork() as [$kind]) {
            foreach ((new \ReflectionMethod($kind, '__construct'))->getParameters() as $one) {
                // That it was asked for at all is a yes or a no, and nobody's name.
                if ((string) $one->getType() !== 'bool' && preg_match('/user|asked|person|by$/i', $one->getName()) === 1) {
                    $named[] = $kind;
                }
            }
        }

        $this->assertSame([], array_diff($named, array_column(iterator_to_array(self::workSomebodyAsksFor()), 0)));
        $this->assertGreaterThan(4, count($named));
    }

    /** @return list<string> the tables about the company that the work changed */
    private function changes(string $kind, User $person): array
    {
        $before = self::rowsOf($this->twoBooks);

        for ($nth = 1; $nth <= self::FEW; $nth++) {
            foreach ($this->jobsOf($kind, (int) $this->twoBooks->id, 100_000 + $nth, (int) $person->id) as $job) {
                $this->app->call([$job, 'handle']);
            }
        }

        return array_values(array_diff(array_keys(array_diff_assoc(self::rowsOf($this->twoBooks), $before)), self::SAYS_THAT_IT_WAS_NOT_DONE));
    }

    /** Where the end of a run or a meeting that was not carried on is written. */
    private const SAYS_THAT_IT_WAS_NOT_DONE = ['strategy_research_runs', 'strategy_board_sessions', 'strategy_decision_steps', 'user_entity_permissions'];

    private function askedBy(User $person): void
    {
        DB::table('strategy_research_runs')->update(['asked_by' => $person->id]);
        // A meeting that waits has heard nobody yet.
        DB::table('strategy_board_results')->delete();
        DB::table('strategy_board_voices')->delete();
        DB::table('strategy_board_sessions')->update(['called_by' => $person->id]);
        DB::table('strategy_markets')->where('id', 100_001)->update(['kind' => 'country', 'country' => 'KW']);
    }

    /** @return list<object> of one kind, with each number of a record in the place of every number it takes */
    private function jobsOf(string $kind, int $company, int $record, ?int $person = null): array
    {
        if ($kind === TakeATurn::class) {
            return array_map(static fn (TakesATurn $part): TakeATurn => new TakeATurn($company, $part->name(), '2027-06-15'), iterator_to_array($this->app->tagged(TakesATurn::class), false));
        }

        $given = [];
        $isAsked = null;

        foreach ((new \ReflectionMethod($kind, '__construct'))->getParameters() as $at => $one) {
            if ((string) $one->getType() === 'bool') {
                $isAsked = $one->getName();

                continue;
            }

            $given[$one->getName()] = match (true) {
                $at === 0 => $company,
                $kind === TakeInAPageAboutUs::class && $one->getName() === 'versionId' => null,
                preg_match('/user|asked|person|by$/i', $one->getName()) === 1 => $person ?? (int) $this->insider->id,
                in_array((string) $one->getType(), ['int', '?int'], true) => $record,
                $one->getName() === 'address' => 'https://quay.example.test/about-us',
                $one->getName() === 'recordType' => null,
                $one->getName() === 'kind' => 'daily',
                in_array($one->getName(), ['from', 'to'], true) => '2027-06-14',
                default => $this->fail($kind.' takes '.$one->getName().', and this test has none. Add one that means something.'),
            };
        }

        // Work that somebody asked for is done at once, and what follows from a change takes its place in the day of the adviser.
        if ($isAsked !== null) {
            return [new $kind(...$given, ...[$isAsked => true]), new $kind(...$given, ...[$isAsked => false])];
        }

        return $kind === TakeInAPublicPage::class
            ? array_map(static fn (string $type): object => new $kind(...['recordType' => $type] + $given), TakeInAPublicPage::KNOWS)
            : [new $kind(...$given)];
    }

    /** @return array<string, int> in which tables of the center a number stands outside the company it is of */
    private function whatWasWrittenAbout(string $number): array
    {
        $found = [];

        foreach (array_keys(self::rowsOf($this->ours)) as $table) {
            $count = str_starts_with($table, 'strategy_') ? DB::table($table)->where('legal_entity_id', $this->ours->id)->whereRaw("row_to_json({$table})::text like ?", ['%'.$number.'%'])->count() : 0;
            $count === 0 || $found[$table.' '.$number] = $count;
        }

        return $found;
    }

    private function nobodyAnswersOutside(): void
    {
        $this->asked = $asked = new \ArrayObject;
        $this->app->instance(PageReader::class, new readonly class($asked) implements PageReader
        {
            public function __construct(private \ArrayObject $asked) {}

            public function read(PageRequest $request, Allowance $allowance): PageRead
            {
                $this->asked->append($request->address);

                return new PageRead(PageRead::FAILED, 'no_answer', null, null, null, CarbonImmutable::now());
            }
        });
        $this->app->instance(WebSearch::class, new readonly class($asked) implements WebSearch
        {
            public function __construct(private \ArrayObject $asked) {}

            public function find(SearchRequest $request, Allowance $allowance): SearchAnswer
            {
                $this->asked->append($request->words);

                return new SearchAnswer(SearchAnswer::ANSWERED, adapter: 'invented');
            }
        });
    }
}
