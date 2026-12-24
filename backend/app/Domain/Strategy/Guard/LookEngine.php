<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\Insights\Watch\OwnBooksMonths;
use App\Domain\Intelligence\Insights\Watch\ShapeOfBusiness;
use App\Domain\Intelligence\Insights\Watch\SourcesStand;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Ports\CompanyBooks;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use Carbon\CarbonImmutable;
use Closure;
use Throwable;

/**
 * One look of one guardian over one company.
 *
 * What it asks for is asked of the engines that exist, one after another, and each answer is written down
 * before the next question. A look that was cut off goes on with the questions that are left.
 */
final class LookEngine
{
    /** New incidents of one kind in one look. The rest is counted and has its turn next time. */
    public const NEW_AT_MOST = 5;

    /** So many failures in a row set a question aside. */
    public const SET_ASIDE_AFTER = 3;

    /** After as many days it is tried once more. */
    private const TRIED_AGAIN_AFTER_DAYS = 7;

    private const MONTHS_OF_OWN_BOOKS = 12;

    /** @var array<string, mixed> what is the same for every guardian of one turn */
    private array $kept = [];

    public function __construct(
        private readonly Questions $questions,
        private readonly BooksOfACompany $books,
        private readonly CompanyContext $companies,
        private readonly SourcesStand $sources,
        private readonly ShapeOfBusiness $shape,
        private readonly CompanyFigures $figures,
        private readonly OtherParts $others,
        private readonly Diagnosis $diagnosis,
        private readonly IncidentBook $incidents,
        private readonly Ways $ways,
        private readonly ForecastBook $forecasts,
    ) {}

    /** Forgets what was read for the last company. */
    public function begin(): void
    {
        $this->kept = [];
    }

    /**
     * @param  Closure(): bool  $hasTimeLeft
     * @return list<array{incident: StrategyIncident, what: string}> what is news
     */
    public function look(Knowledge $who, StrategyGuardian $guardian, StrategyGuardRun $run, CarbonImmutable $today, Closure $hasTimeLeft): array
    {
        $watching = new Watching($guardian, $this->questions);
        $books = $this->once('books', fn (): CompanyBooks => $this->books->of($who->company));

        if ($books->whyNotRead !== null) {
            $this->end($run, StrategyGuardRun::HELD, ['no_books' => 1], [['question' => null, 'state' => 'no_books', 'count' => 0, 'why' => $books->whyNotRead->toKept()]]);

            return [];
        }

        $days = Watching::days($guardian, $today);
        $over = self::partsOf($books);
        $standing = $books->keptHere ? [] : $this->standing($books);
        $run->forceFill(['coverage' => array_values(array_map(static fn (SourceStanding $one): array => $one->toKept(), $standing)), 'data_as_of' => self::asOf($standing)])->save();
        $checks = array_column($run->checks, null, 'question');
        $findings = [];
        $isWhole = true;

        foreach ($watching->questions() as $key => $question) {
            if ($key === Questions::SOURCES || isset($checks[$key]) || ($question->engine === 'OwnBooksMonths') !== $books->keptHere && $key !== Questions::OUTSIDE) {
                continue;
            }

            if (! $hasTimeLeft()) {
                $isWhole = false;

                break;
            }

            [$checks[$key], $found] = $this->ask($who, $watching, $question, $over, $standing, $days, $today);
            $findings = [...$findings, ...$found];
            $run->forceFill(['checks' => array_values($checks)])->save();
        }

        $news = $this->record($who, $guardian, $run, $findings, $over, $days);
        $settled = 0;

        if ($isWhole) {
            $asked = array_filter($watching->questions(), static fn (Question $one): bool => in_array($checks[$one->key]['state'] ?? 'not_asked', ['found', 'nothing', 'good', 'does_not_apply', 'not_asked'], true));
            $notAsked = array_diff_key($watching->questions(), $asked);
            // A cause two questions share is over only where both were answered.
            $causes = array_diff(array_map(static fn (Question $one): string => $one->cause, $asked), array_map(static fn (Question $one): string => $one->cause, $notAsked), [$this->questions->get(Questions::SOURCES)?->cause]);
            $still = StrategyIncident::query()->whateverItNeeds()->where('guardian_id', $guardian->id)->where('last_seen_at', '>=', $run->started_at)->pluck('id')->all();
            $settled = $this->incidents->settle($guardian, array_values(array_unique($causes)), $still);
            $this->ahead($guardian, $run, $over, $standing, $days);
        }

        $states = array_count_values(array_column($checks, 'state'));
        $this->end($run, match (true) {
            ! $isWhole => StrategyGuardRun::PARTLY,
            $checks !== [] && ($states['held'] ?? 0) === count($checks) => StrategyGuardRun::HELD,
            default => StrategyGuardRun::DONE,
        }, [...$states, 'incidents' => count($news), 'settled' => $settled], array_values($checks));

        return array_values(array_filter($news, static fn (array $one): bool => $one['what'] !== IncidentBook::SAME));
    }

    /**
     * Whether the figures can be trusted at all, asked once for all guardians of a turn. Bad data are one
     * incident, however many questions they kept from being asked.
     *
     * @return list<array{incident: StrategyIncident, what: string}>
     */
    public function gate(Knowledge $who, StrategyGuardian $operational, StrategyGuardRun $run, CarbonImmutable $today): array
    {
        $books = $this->once('books', fn (): CompanyBooks => $this->books->of($who->company));
        $question = $this->questions->get(Questions::SOURCES);

        if ($question === null || $books->keptHere || $books->whyNotRead !== null || in_array(Questions::SOURCES, $operational->left_out, true)) {
            return [];
        }

        $bad = array_filter($this->standing($books), static fn (SourceStanding $one): bool => in_array($one->state, SourceStanding::CANNOT_BE_TRUSTED, true));

        if ($bad === []) {
            $this->incidents->settle($operational, [$question->cause], []);

            return [];
        }

        $words = static fn (string $line, string $locale): string => (string) __('strategy_guard.data_late.'.$line, [
            'sources' => implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (SourceStanding $one): string => __('strategy_guard.sources.'.$one->source, [], $locale).' ('.__('strategy_guard.standing.'.$one->state, [], $locale).')', $bad)),
        ], $locale);
        $say = static fn (string $line): array => ['en' => $words($line, 'en'), 'ar' => $words($line, 'ar')];
        $days = DateRange::of($today->subDay(), $today->subDay());
        // A first reading that is under way is nothing anybody has to repair.
        $isOnlyArriving = array_filter($bad, static fn (SourceStanding $one): bool => $one->state !== SourceStanding::ARRIVING) === [];
        $finding = new Finding(
            $question, $isOnlyArriving ? 'low' : 'high', 'flat', $say('title'), $say('body'), $say('method'), ['said' => $say('action'), 'where' => null],
            ['sources' => array_values(array_map(static fn (SourceStanding $one): array => $one->toKept(), $bad))], [], [], [], null, $days, self::asOf($bad),
        );
        [$incident, $what] = $this->incidents->record($who, $operational, $run, [$finding], []);
        $this->ways->offer($incident, $finding, null, $what !== IncidentBook::SAME);

        return $what === IncidentBook::SAME ? [] : [['incident' => $incident, 'what' => $what]];
    }

    /**
     * @param  list<array{id: int|null, name: string|null, currency: string|null, companies: list<int>}>  $over
     * @param  array<string, SourceStanding>  $standing
     * @return array{0: array<string, mixed>, 1: list<Finding>}
     */
    private function ask(Knowledge $who, Watching $watching, Question $question, array $over, array $standing, DateRange $days, CarbonImmutable $today): array
    {
        $told = static fn (string $state, int $count = 0, ?array $why = null): array => ['question' => $question->key, 'state' => $state, 'count' => $count, 'why' => $why];
        $guardian = $watching->guardian;
        $struggle = $guardian->struggles[$question->key] ?? null;

        if (($struggle['times'] ?? 0) >= self::SET_ASIDE_AFTER && CarbonImmutable::parse($struggle['last'])->addDays(self::TRIED_AGAIN_AFTER_DAYS)->isFuture()) {
            return [$told('set_aside'), []];
        }

        if ($question->key === Questions::OUTSIDE) {
            $found = $this->others->findings($who, $question, $days);

            return [$told($found === [] ? 'nothing' : 'found', count($found)), $found];
        }

        $does = array_filter(array_map(static fn (string $source): ?string => ShapeOfBusiness::BEHIND[$source] ?? null, $question->sources));

        if ($standing !== [] && $does !== [] && array_diff($does, $this->once('shape', fn (): array => $this->shape->of(array_merge(...array_column($over, 'companies'))))) !== []) {
            return [$told('does_not_apply'), []];
        }

        $bad = array_filter($question->sources, static fn (string $source): bool => in_array(($standing[$source] ?? null)?->state, SourceStanding::CANNOT_BE_TRUSTED, true));

        if ($bad !== []) {
            $names = static fn (string $locale): string => implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (string $one): string => (string) __('strategy_guard.sources.'.$one, [], $locale), $bad));

            return [$told('held', 0, Said::of('strategy_guard.held', ['sources' => ['en' => $names('en'), 'ar' => $names('ar')]])->toKept()), []];
        }

        try {
            [$state, $found, $why] = $standing === [] && $question->engine === 'OwnBooksMonths'
                ? $this->ownBooks($who, $watching, $question, $days, $today)
                : $this->figures($watching, $question, $over, $days, self::asOf(array_intersect_key($standing, array_flip($question->sources)) ?: $standing));
            $this->struggles($guardian, $question->key, false);

            return [$told($state, count($found), $why), $found];
        } catch (Throwable $e) {
            report($e);
            $this->struggles($guardian, $question->key, true);

            return [$told('failed'), []];
        }
    }

    /**
     * @param  list<array{id: int|null, name: string|null, currency: string|null, companies: list<int>}>  $over
     * @return array{0: string, 1: list<Finding>, 2: array<string, mixed>|null}
     */
    private function figures(Watching $watching, Question $question, array $over, DateRange $days, ?CarbonImmutable $asOf): array
    {
        $detector = $this->questions->detector($question->key);
        $limits = $watching->limits($question, $detector->scales());
        $asked = $detector->tuned($limits);
        $found = [];
        [$good, $why] = [0, null];

        foreach ($over as $part) {
            $answer = $this->over($part, $days, static fn (MetricContext $context): array|Unavailable => $asked->detect($context, null));

            if ($answer instanceof Unavailable) {
                $why ??= $answer->said;

                continue;
            }

            foreach ($answer as $one) {
                if (Finding::isGoodNews($question, $one)) {
                    $good++;

                    continue;
                }

                $needs = array_values(array_unique([...($question->ways === 'data' ? [] : [Permissions::STRATEGY_VIEW_FINANCE]), ...array_filter([$detector->permission()]), ...$detector->alsoNeeds($one)]));
                $found[] = Finding::of($question, $one, $limits, $needs, $days, $asOf, $part['id'], $part['name']);
            }
        }

        return [$found !== [] ? 'found' : ($good > 0 ? 'good' : ($why !== null ? 'unavailable' : 'nothing')), $found, $found === [] && $good === 0 ? $why : null];
    }

    /** @return array{0: string, 1: list<Finding>, 2: array<string, mixed>|null} */
    private function ownBooks(Knowledge $who, Watching $watching, Question $question, DateRange $days, CarbonImmutable $today): array
    {
        $over = DateRange::of($today->startOfMonth()->subMonths(self::MONTHS_OF_OWN_BOOKS), $today->startOfMonth()->subDay());
        $line = fn (string $figure): array => $this->once('own.'.$figure, fn (): array => $this->figures->series($who->company, $figure, 'month', $over));
        [$income, $costs] = [$line('ledger_revenue'), $line('operating_expenses')];
        $months = array_map(static fn ($one, $cost): array => ['on' => $one->days->startDate(), 'income' => $one->metric, 'costs' => $cost->metric], $income, $costs);
        $limits = $watching->limits($question, ['percent', 'points', 'urgent']);
        $answer = OwnBooksMonths::look($question->key, $months, $limits);

        if ($answer instanceof Unavailable) {
            return ['unavailable', [], $answer->said];
        }

        $needs = $this->figures->needs($who->company, ['ledger_revenue', 'operating_expenses']);
        $found = array_map(static fn (Insight $one): Finding => Finding::of($question, $one, $limits, $needs, $days, null, null, null), $answer);

        return [$found === [] ? 'nothing' : 'found', $found, null];
    }

    /**
     * @param  list<Finding>  $findings
     * @param  list<array{id: int|null, name: string|null, currency: string|null, companies: list<int>}>  $over
     * @return list<array{incident: StrategyIncident, what: string}>
     */
    private function record(Knowledge $who, StrategyGuardian $guardian, StrategyGuardRun $run, array $findings, array $over, DateRange $days): array
    {
        $company = (int) $who->company->id;
        $byKey = [];

        foreach ($findings as $one) {
            $byKey[$one->key($company)][] = $one;
        }

        $known = StrategyIncident::query()->whateverItNeeds()->where('legal_entity_id', $company)->whereIn('key', array_keys($byKey))->pluck('key')->flip();
        $new = [];
        $told = [];

        foreach ($byKey as $key => $its) {
            usort($its, static fn (Finding $a, Finding $b): int => Watching::rank($a->severity) <=> Watching::rank($b->severity));
            $first = $its[0];

            if (! isset($known[$key]) && ($new[$first->question->cause] = ($new[$first->question->cause] ?? 0) + 1) > self::NEW_AT_MOST) {
                continue;
            }

            $part = array_values(array_filter($over, static fn (array $one): bool => $one['id'] === $first->bookId))[0] ?? null;
            $hasBooks = $part !== null && $part['companies'] !== [] && $first->question->key !== Questions::OUTSIDE;
            $clues = ! $hasBooks || $first->question->why === null ? []
                : $this->once('clues.'.$first->question->why.'.'.$first->bookId, fn (): array => $this->over($part, $days, fn (MetricContext $context): array => $this->diagnosis->of($first->question, $context)));
            [$incident, $what] = $this->incidents->record($who, $guardian, $run, $its, $clues);
            $books = $hasBooks ? $this->once('whatif.'.$first->bookId.'.'.$days->key(), fn (): array => $this->over($part, $days, fn (MetricContext $context): array => $this->ways->books($context))) : null;
            $this->ways->offer($incident, $first, $books, $what !== IncidentBook::SAME);

            $told[] = ['incident' => $incident, 'what' => $what];
        }

        return $told;
    }

    /**
     * What is said today of the months ahead is kept, so that it can be laid beside what comes in.
     *
     * @param  list<array{id: int|null, name: string|null, currency: string|null, companies: list<int>}>  $over
     * @param  array<string, SourceStanding>  $standing
     */
    private function ahead(StrategyGuardian $guardian, StrategyGuardRun $run, array $over, array $standing, DateRange $days): void
    {
        $metric = ForecastBook::OF[$guardian->guardian] ?? null;

        if ($metric === null || count($over) !== 1 || $over[0]['companies'] === []
            || in_array(($standing[MetricRegistry::get($metric)->source] ?? null)?->state, [null, ...SourceStanding::CANNOT_BE_TRUSTED], true)) {
            return;
        }

        try {
            $this->over($over[0], $days, fn (MetricContext $context) => $this->forecasts->make($guardian, $metric, $context, $run->data_as_of));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @template T
     *
     * @param  array{id: int|null, name: string|null, currency: string|null, companies: list<int>}  $part
     * @param  Closure(MetricContext): T  $ask
     * @return T
     */
    private function over(array $part, DateRange $days, Closure $ask): mixed
    {
        return $this->companies->runOver($part['companies'], fn (): mixed => $ask(MetricContext::from($this->companies, $days, $part['currency'])));
    }

    /** @return array<string, SourceStanding> of every source a question that means something here rests on */
    private function standing(CompanyBooks $books): array
    {
        return $this->once('standing', function () use ($books): array {
            $does = $this->once('shape', fn (): array => $this->shape->of($books->companyIds()));
            $asked = array_unique(array_merge(...array_map(static fn (Question $one): array => $one->sources, array_values($this->questions->all()))));

            return $this->sources->of(array_values(array_filter(
                $asked, static fn (string $source): bool => ! isset(ShapeOfBusiness::BEHIND[$source]) || in_array(ShapeOfBusiness::BEHIND[$source], $does, true),
            )) ?: [FactSource::SALES_LINES], $books->companyIds());
        });
    }

    /**
     * Books whose figures cannot be added are watched one by one: two currencies have no common total here.
     *
     * @return list<array{id: int|null, name: string|null, currency: string|null, companies: list<int>}>
     */
    private static function partsOf(CompanyBooks $books): array
    {
        return $books->whyNotAdded === null
            ? [['id' => null, 'name' => null, 'currency' => $books->currency ?? $books->inOdoo[0]['currency'] ?? null, 'companies' => $books->companyIds()]]
            : array_map(static fn (array $one): array => ['id' => (int) $one['company_id'], 'name' => $one['name'], 'currency' => $one['currency'], 'companies' => [(int) $one['company_id']]], $books->inOdoo);
    }

    /** @param  array<string, SourceStanding>  $standing */
    private static function asOf(array $standing): ?CarbonImmutable
    {
        $read = array_filter(array_map(static fn (SourceStanding $one): ?CarbonImmutable => $one->lastRead, $standing));

        return $read === [] ? null : min($read);
    }

    private function struggles(StrategyGuardian $guardian, string $question, bool $failed): void
    {
        $struggles = $guardian->struggles;

        if (! $failed && ! isset($struggles[$question])) {
            return;
        }

        unset($struggles[$question]);
        $guardian->forceFill(['struggles' => $failed
            ? [...$struggles, $question => ['times' => ($guardian->struggles[$question]['times'] ?? 0) + 1, 'last' => now()->toIso8601String()]]
            : $struggles])->save();
    }

    /**
     * @param  array<string, int>  $counts
     * @param  list<array<string, mixed>>  $checks
     */
    private function end(StrategyGuardRun $run, string $state, array $counts, array $checks): void
    {
        $run->forceFill(['state' => $state, 'counts' => $counts, 'checks' => $checks, 'finished_at' => now()])->save();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    private function once(string $what, Closure $read): mixed
    {
        return array_key_exists($what, $this->kept) ? $this->kept[$what] : $this->kept[$what] = $read();
    }
}
