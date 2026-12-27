<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\Insights\Watch\Clue;
use App\Domain\Intelligence\Insights\Watch\KnowsWhatStands;
use App\Domain\Intelligence\Insights\Watch\OwnBooksMonths;
use App\Domain\Intelligence\Insights\Watch\RestsOnWhatWasSet;
use App\Domain\Intelligence\Insights\Watch\SaysWhatItCouldNotCompare;
use App\Domain\Intelligence\Insights\Watch\ShapeOfBusiness;
use App\Domain\Intelligence\Insights\Watch\SourcesStand;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Domain\Intelligence\Insights\Watch\WhatStands;
use App\Domain\Intelligence\Insights\Watch\WhyItMoved;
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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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

    /** Of nothing it asked about it is known whether it is over. */
    private const ALL_OPEN = [['book' => null, 'subject' => null]];

    /** The last look before a source fell silent may be so much younger than what it told last. */
    private const DAYS_TO_NOTICE = 2;

    /** @var ?Collection<string, Collection<int, StrategyIncident>> what the matters of the guardian that looks were before, by their cause */
    private ?Collection $stands = null;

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
        private readonly Together $together,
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

        if ($guardian->guardian === Guardians::ENTERPRISE) {
            $checks = $this->together->look($who, $guardian);
            $this->end($run, StrategyGuardRun::DONE, array_count_values(array_column($checks, 'state')), $checks);

            return [];
        }

        $books = $this->once('books', fn (): CompanyBooks => $this->books->of($who->company));
        $isConnected = Guardians::isConnected($guardian->guardian);

        // What a source tells of a company is there with books and without them.
        if ($books->whyNotRead !== null && ! $isConnected) {
            $this->end($run, StrategyGuardRun::HELD, ['no_books' => 1], [['question' => null, 'state' => 'no_books', 'count' => 0, 'why' => $books->whyNotRead->toKept()]]);

            return [];
        }

        $days = Watching::days($guardian, $today);
        $over = $isConnected ? [$this->wholeCompany($who, $books)] : self::partsOf($books);
        $standing = match (true) {
            $isConnected => $this->connected($who, $watching, $days),
            $books->keptHere => [],
            default => $this->standing($books),
        };
        $run->forceFill(['coverage' => array_values(array_map(static fn (SourceStanding $one): array => $one->toKept(), $standing)), 'data_as_of' => self::asOf($standing)])->save();
        $checks = array_column($run->checks, null, 'question');
        $findings = [];
        $isWhole = true;
        $this->stands = null;

        foreach ($watching->questions() as $key => $question) {
            if ($key === Questions::SOURCES || isset($checks[$key]) || (! $isConnected && ($question->engine === 'OwnBooksMonths') !== $books->keptHere && $key !== Questions::OUTSIDE)) {
                continue;
            }

            if (! $hasTimeLeft()) {
                $isWhole = false;

                break;
            }

            [$checks[$key], $found] = $this->ask($who, $watching, $question, $over, $standing, $days, $today);
            $findings = [...$findings, ...$found];
            $run->forceFill(['updated_at' => now()])->save();
        }

        $news = $this->record($who, $guardian, $run, $findings, $over, $days, array_values($checks));
        $settled = 0;

        if ($isWhole) {
            $causes = array_diff(array_map(static fn (Question $one): string => $one->cause, $watching->questions()), [$this->questions->get(Questions::SOURCES)?->cause]);
            // A cause two questions share is over only where both were answered, for the books and the member it is about.
            $open = array_merge(...array_values(array_map(static fn (Question $one): array => array_map(
                static fn (array $of): array => ['cause' => $one->cause, ...$of], self::leftOpen($checks[$one->key] ?? null),
            ), $watching->questions())));
            $still = StrategyIncident::query()->whateverItNeeds()->where('legal_entity_id', $guardian->legal_entity_id)->seenBy($guardian)->where('last_seen_at', '>=', $run->started_at)->get(['id', 'parts', 'legal_entity_id'])
                // One that only another guardian found in this turn is over for this one.
                ->filter(static fn (StrategyIncident $one): bool => $run->started_at->startOfSecond()->lessThanOrEqualTo($one->parts[$guardian->guardian]['at'] ?? $run->started_at))->pluck('id')->all();
            $settled = $this->incidents->settle($guardian, array_values(array_unique($causes)), $still, $open);
            $this->ahead($guardian, $run, $over, $days);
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
        // What a reader has to be allowed to see is kept with the answer: that there was something is an answer too.
        $told = fn (string $state, int $count = 0, ?array $why = null, ?array $open = null, array $needs = []): array => [
            'question' => $question->key, 'state' => $state, 'count' => $count, 'why' => $why,
            'open' => $open ?? self::leftOpen(['state' => $state]), 'needs' => array_values(array_unique([...$this->questions->needs($question), ...$needs])),
        ];
        $needsOf = static fn (array $found): array => array_merge(...array_map(static fn (Finding $one): array => $one->needs, $found));
        $guardian = $watching->guardian;
        $struggle = $guardian->struggles[$question->key] ?? null;

        if (($struggle['times'] ?? 0) >= self::SET_ASIDE_AFTER && CarbonImmutable::parse($struggle['last'])->addDays(self::TRIED_AGAIN_AFTER_DAYS)->isFuture()) {
            return [$told('set_aside'), []];
        }

        // It rests on more days than the others: then on how its sources were read for all of them.
        if ($question->restsOnDays > 2 * $days->days()) {
            $standing = [...array_diff_key($standing, array_flip($question->sources)), ...$this->questions->broughtBy($question->key)?->standing($who->company, $question->sources, $days, $question->restsOnDays) ?? []];
        }

        // Nobody tells of it here: that is no silence of a source, and nothing anybody has to repair. What was found while somebody did is not over by that.
        if ($question->isConnected && array_diff($question->sources, array_keys($standing)) !== []) {
            return [$told('does_not_apply', 0, null, self::ALL_OPEN), []];
        }

        $does = $question->isConnected ? [] : array_filter(array_map(static fn (string $source): ?string => ShapeOfBusiness::BEHIND[$source] ?? null, $question->sources));

        if ($standing !== [] && $does !== [] && array_diff($does, $this->once('shape', fn (): array => $this->shape->of(array_merge(...array_column($over, 'companies'))))) !== []) {
            return [$told('does_not_apply'), []];
        }

        $bad = array_filter($question->sources, static fn (string $source): bool => in_array(($standing[$source] ?? null)?->state, SourceStanding::CANNOT_BE_TRUSTED, true));

        if ($bad !== []) {
            return [$told('held', 0, self::heldBy($bad)), []];
        }

        $its = array_intersect_key($standing, array_flip($question->sources));

        // Where nothing is known of the days before, all of these days would look new.
        if ($question->isHeldAgainstBefore && ($late = array_keys(array_filter($its, static fn (SourceStanding $one): bool => $one->readBackTo !== null && $one->readBackTo > $days->previous()->startDate()))) !== []) {
            return [$told('held', 0, self::heldBy($late, 'nothing_before')), []];
        }

        // One that told of it once and does no more cannot say that what it told is over.
        $silent = array_filter(array_map(static fn (SourceStanding $one): ?CarbonImmutable => $one->silentSince, $its));
        $notSeenSince = $silent === [] ? [] : [['book' => null, 'subject' => null, 'seen_until' => max($silent)->addDays(self::DAYS_TO_NOTICE)->toIso8601String()]];

        try {
            if ($question->key === Questions::OUTSIDE) {
                $outside = $this->others->findings($who, $question, $days);
                $found = $outside->findings;
                $state = match (true) {
                    ! $outside->isWhole => 'failed',
                    $found !== [] => 'found',
                    default => $outside->silent === [] ? 'nothing' : 'unavailable',
                };

                // What a part told that says nothing now is not over: nobody read whether it still is so.
                return [$told($state, count($found), $outside->silent === [] ? null : self::notHeard($outside->silent), $outside->isWhole ? $this->toldBy($guardian, $question, $outside->silent) : null, $needsOf($found)), $found];
            }

            [$state, $found, $why, $open, $needs] = $standing === [] && $question->engine === 'OwnBooksMonths'
                ? $this->ownBooks($who, $watching, $question, $days, $today)
                : $this->figures($who, $watching, $question, $over, array_merge(...array_column($over, 'companies')), $days, self::asOf(array_intersect_key($standing, array_flip($question->sources)) ?: $standing));
            $this->struggles($guardian, $question->key, false);

            return [$told($state, count($found), $why, $open === null || $notSeenSince === [] ? $open : [...$open, ...$notSeenSince], [...$needs, ...$needsOf($found)]), $found];
        } catch (Throwable $e) {
            report($e);
            $this->struggles($guardian, $question->key, true);

            return [$told('failed'), []];
        }
    }

    /**
     * @param  list<array{id: int|null, name: string|null, currency: string|null, companies: list<int>}>  $over
     * @param  list<int>  $companies
     * @return array{0: string, 1: list<Finding>, 2: array<string, mixed>|null, 3: list<array{book: int|null, subject: string|null}>, 4: list<string>}
     */
    private function figures(Knowledge $who, Watching $watching, Question $question, array $over, array $companies, DateRange $days, ?CarbonImmutable $asOf): array
    {
        $detector = $this->questions->detector($question->key);
        $limits = $watching->limits($question, $detector->scales());
        $asked = $detector->tuned($limits);
        $found = [];
        [$good, $why, $open, $held, $notCompared] = [0, null, [], [], 0];

        foreach ($over as $part) {
            $asks = $asked instanceof KnowsWhatStands ? $asked->knowing($this->whatStands($who, $watching, $question, $part['id'])) : clone $asked;

            if ($asks instanceof RestsOnWhatWasSet) {
                $from = $this->over($part, $days, $asks->restsOn(...));
                $stands = $this->standingOf(array_values(array_unique($from)), $companies);
                $late = array_filter($from, static fn (string $source): bool => self::isDoubtful($stands[$source] ?? null));
                $held = [...$held, ...array_values($late)];
                $asOf = self::asOf($stands);

                if ($late !== []) {
                    $open[] = ['book' => $part['id'], 'subject' => null];

                    if (count($late) === count($from)) {
                        continue;
                    }

                    $asks = $asks->leavingOut(array_keys($late));
                }
            }

            $answer = $this->over($part, $days, static fn (MetricContext $context): array|Unavailable => $asks->detect($context, null));

            if ($answer instanceof Unavailable) {
                $why ??= $part['name'] === null ? $answer->said : ['en' => $part['name'].': '.$answer->said['en'], 'ar' => $part['name'].': '.$answer->said['ar']];
                $open[] = ['book' => $part['id'], 'subject' => null];

                continue;
            }

            $unknown = $asks instanceof SaysWhatItCouldNotCompare ? $asks->notCompared() : [];
            $notCompared += count($unknown);
            $open = [...$open, ...array_map(static fn (string $one): array => ['book' => $part['id'], 'subject' => $question->forEach ? $one : null], $unknown)];

            // A list cut at its length says nothing of what stands below it.
            if ($question->forEach && count($answer) >= (int) ($limits['at_most'] ?? self::NEW_AT_MOST)) {
                $open[] = ['book' => $part['id'], 'subject' => null];
            }

            foreach ($answer as $one) {
                if (Finding::isGoodNews($question, $one)) {
                    $good++;

                    continue;
                }

                $needs = array_values(array_unique([...$this->questions->needs($question), ...$detector->alsoNeeds($one)]));
                $found[] = Finding::of($question, $one, $limits, $needs, $days, $asOf, $part['id'], $part['name']);
            }
        }

        $why = match (true) {
            $held !== [] => self::heldBy(array_unique($held)),
            $why !== null => $why,
            $notCompared > 0 => Said::of('strategy_guard.not_compared', ['count' => (string) $notCompared])->toKept(),
            default => null,
        };

        return [match (true) {
            $found !== [] => 'found',
            $held !== [] => 'held',
            $why !== null => 'unavailable',
            default => $good > 0 ? 'good' : 'nothing',
        }, $found, $why, $open, []];
    }

    /** @return array{0: string, 1: list<Finding>, 2: array<string, mixed>|null, 3: list<array{book: int|null, subject: string|null}>|null, 4: list<string>} */
    private function ownBooks(Knowledge $who, Watching $watching, Question $question, DateRange $days, CarbonImmutable $today): array
    {
        $over = DateRange::of($today->startOfMonth()->subMonths(self::MONTHS_OF_OWN_BOOKS), $today->startOfMonth()->subDay());
        $line = fn (string $figure): array => $this->once('own.'.$figure, fn (): array => $this->figures->series($who->company, $figure, 'month', $over));
        [$income, $costs] = [$line('ledger_revenue'), $line('operating_expenses')];
        $months = array_map(static fn ($one, $cost): array => ['on' => $one->days->startDate(), 'income' => $one->metric, 'costs' => $cost->metric], $income, $costs);
        $limits = $watching->limits($question, ['percent', 'points', 'urgent']);
        $answer = OwnBooksMonths::look($question->key, $months, $limits);

        $needs = $this->figures->needs($who->company, ['ledger_revenue', 'operating_expenses']);

        if ($answer instanceof Unavailable) {
            return ['unavailable', [], $answer->said, null, $needs];
        }

        $found = array_map(static fn (Insight $one): Finding => Finding::of($question, $one, $limits, $needs, $days, null, null, null), $answer);

        return [$found === [] ? 'nothing' : 'found', $found, null, [], $needs];
    }

    /**
     * Of what this answer does not tell whether it is over: null is all of it.
     *
     * @param  array<string, mixed>|null  $check  null where the question means nothing for these books
     * @return list<array{book: int|null, subject: string|null, seen_until?: string}>
     */
    private static function leftOpen(?array $check): array
    {
        return $check['open'] ?? (in_array($check['state'] ?? 'nothing', ['found', 'nothing', 'good', 'does_not_apply'], true) ? [] : self::ALL_OPEN);
    }

    /** What became of the earlier answers to one question, as it was before this look. */
    private function whatStands(Knowledge $who, Watching $watching, Question $question, ?int $book): WhatStands
    {
        $this->stands ??= StrategyIncident::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->whereIn('cause', $watching->causes())
            ->where(static fn ($either) => $either->whereIn('state', [...StrategyIncident::LIVE, ...StrategyIncident::PUT_OFF])->orWhereRaw("events::text <> '[]'"))
            ->get(['id', 'legal_entity_id', 'cause', 'subject', 'state', 'events', 'book_id'])->groupBy('cause');
        [$subjects, $open, $judged] = [[], [], []];

        foreach ($this->stands[$question->cause] ?? [] as $one) {
            if ($one->book_id !== $book) {
                continue;
            }

            $isClosed = $one->state === StrategyIncident::CLOSED;
            $isOpen = ! $isClosed && $one->state !== StrategyIncident::SETTLED;

            if ($isOpen && $one->subject !== null) {
                $subjects[] = $one->subject;
            }

            foreach ($one->events as $its) {
                if ($its['part'] !== $question->key) {
                    continue;
                }

                if ($isClosed || ($its['is_judged'] ?? false)) {
                    $judged[$its['id']] = $isClosed;
                } elseif ($isOpen) {
                    $open[$its['id']] = $its['on'];
                }
            }
        }

        return new WhatStands($subjects, $open, $judged);
    }

    /**
     * @param  array<string>  $sources
     * @return array<string, mixed>
     */
    private static function heldBy(array $sources, string $said = 'held'): array
    {
        $names = static fn (string $locale): string => implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (string $one): string => (string) __('strategy_guard.sources.'.$one, [], $locale), $sources));

        return Said::of('strategy_guard.'.$said, ['sources' => ['en' => $names('en'), 'ar' => $names('ar')]])->toKept();
    }

    /**
     * @param  list<string>  $silent
     * @return array<string, mixed>
     */
    private static function notHeard(array $silent): array
    {
        $names = static fn (string $locale): string => implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (string $one): string => (string) __('strategy_guard.outside.parts.'.$one, [], $locale), $silent));

        return Said::of('strategy_guard.outside.not_heard', ['parts' => ['en' => $names('en'), 'ar' => $names('ar')]])->toKept();
    }

    /**
     * What is still open of what these parts told.
     *
     * @param  list<string>  $parts
     * @return list<array{book: int|null, subject: string|null}>
     */
    private function toldBy(StrategyGuardian $guardian, Question $question, array $parts): array
    {
        return $parts === [] ? [] : StrategyIncident::query()->whateverItNeeds()->where('guardian_id', $guardian->id)->where('cause', $question->cause)
            ->where(static function ($any) use ($parts): void {
                $any->whereIn('impact->figures->section', $parts);

                foreach ($parts as $part) {
                    $any->orWhereJsonContains('events', [['part' => $part]]);
                }
            })->pluck('subject')->map(static fn (string $subject): array => ['book' => null, 'subject' => $subject])->values()->all();
    }

    private static function isDoubtful(?SourceStanding $stands): bool
    {
        return $stands === null || in_array($stands->state, SourceStanding::CANNOT_BE_TRUSTED, true);
    }

    /**
     * How the sources stand that no question names, since they follow from what a company set or watches.
     *
     * @param  list<string>  $sources
     * @param  list<int>  $companies
     * @return array<string, SourceStanding>
     */
    private function standingOf(array $sources, array $companies): array
    {
        $stands = [];

        foreach ($sources as $one) {
            $stands[$one] = $this->once('standing.'.$one, fn (): ?SourceStanding => $this->sources->of([$one], $companies)[$one] ?? null);
        }

        return array_filter($stands);
    }

    /**
     * What was found and that it was asked are written down together: a question counts as answered only
     * where its answer is kept.
     *
     * @param  list<Finding>  $findings
     * @param  list<array{id: int|null, name: string|null, currency: string|null, companies: list<int>}>  $over
     * @param  list<array<string, mixed>>  $checks
     * @return list<array{incident: StrategyIncident, what: string}>
     */
    private function record(Knowledge $who, StrategyGuardian $guardian, StrategyGuardRun $run, array $findings, array $over, DateRange $days, array $checks): array
    {
        $company = (int) $who->company->id;
        $byKey = [];

        foreach ($findings as $one) {
            $byKey[$one->key($company)][] = $one;
        }

        $known = StrategyIncident::query()->whateverItNeeds()->where('legal_entity_id', $company)->whereIn('key', array_keys($byKey))->pluck('key')->flip();
        $new = [];
        $ready = [];

        foreach ($byKey as $key => $its) {
            usort($its, static fn (Finding $a, Finding $b): int => Watching::rank($a->severity) <=> Watching::rank($b->severity));
            $first = $its[0];

            if (! isset($known[$key]) && ($new[$first->question->cause] = ($new[$first->question->cause] ?? 0) + 1) > self::NEW_AT_MOST) {
                continue;
            }

            $part = array_values(array_filter($over, static fn (array $one): bool => $one['id'] === $first->bookId))[0] ?? null;
            $hasBooks = $part !== null && $part['companies'] !== [] && $first->question->key !== Questions::OUTSIDE;
            $doubtful = $first->question->isConnected || ! $hasBooks || $first->question->why === null ? [] : $this->doubtful($first->question->why, array_merge(...array_column($over, 'companies')));
            $clues = $first->question->isConnected ? $this->besides($who, $first->question, $days) : (! $hasBooks || $first->question->why === null ? []
                : $this->once('clues.'.$first->question->why.'.'.$first->bookId.'.'.$days->key(), fn (): array => $this->beside($part, $days, fn (MetricContext $context): array => $this->diagnosis->of($first->question, $context, $doubtful)) ?? []));
            $books = $hasBooks && ! $first->question->isConnected ? $this->once('whatif.'.$first->bookId.'.'.$days->key(), fn (): ?array => $this->beside($part, $days, fn (MetricContext $context): array => $this->ways->books($context))) : null;
            $ready[] = [$its, $clues, $books];
        }

        return DB::transaction(function () use ($who, $guardian, $run, $ready, $checks): array {
            $told = [];

            foreach ($ready as [$its, $clues, $books]) {
                [$incident, $what] = $this->incidents->record($who, $guardian, $run, $its, $clues);
                // What can be done is laid beside it by whoever found it first: another part of the same matter does not change it each day.
                if ($incident->guardian_id === $guardian->id) {
                    $this->ways->offer($incident, $its[0], $books, $what !== IncidentBook::SAME);
                }

                $told[] = ['incident' => $incident, 'what' => $what];
            }

            $run->forceFill(['checks' => $checks])->save();

            return $told;
        });
    }

    /**
     * What is laid beside a finding. Where it cannot be asked for, the finding stands without it.
     *
     * @template T
     *
     * @param  array{id: int|null, name: string|null, currency: string|null, companies: list<int>}  $part
     * @param  Closure(MetricContext): T  $ask
     * @return T|null
     */
    private function beside(array $part, DateRange $days, Closure $ask): mixed
    {
        try {
            return $this->over($part, $days, $ask);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * The figures beside a finding whose own books were not read well enough to say anything by them.
     *
     * @param  list<int>  $companies
     * @return list<string>
     */
    private function doubtful(string $why, array $companies): array
    {
        $from = WhyItMoved::readFrom($why);
        $stands = $this->standingOf(array_values(array_unique($from)), $companies);

        return array_keys(array_filter($from, static fn (string $source): bool => self::isDoubtful($stands[$source] ?? null)));
    }

    /**
     * What is said today of the months ahead is kept, so that it can be laid beside what comes in.
     *
     * @param  list<array{id: int|null, name: string|null, currency: string|null, companies: list<int>}>  $over
     */
    private function ahead(StrategyGuardian $guardian, StrategyGuardRun $run, array $over, DateRange $days): void
    {
        $metric = ForecastBook::OF[$guardian->guardian] ?? null;

        if ($metric === null || count($over) !== 1 || $over[0]['companies'] === []
            || self::isDoubtful($this->standingOf([MetricRegistry::get($metric)->source], $over[0]['companies'])[MetricRegistry::get($metric)->source] ?? null)) {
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

    /**
     * What else could explain it, as whoever brought the question knows. That nobody can tell now keeps no finding back.
     *
     * @return list<array<string, mixed>> as {@see Diagnosis::of()} gives them, with a sentence in place of a figure
     */
    private function besides(Knowledge $who, Question $question, DateRange $days): array
    {
        $by = $question->why === null ? null : $this->questions->broughtBy($question->key);

        return $by === null ? [] : $this->once('besides.'.$question->why.'.'.$days->key(), static function () use ($by, $question, $who, $days): array {
            try {
                return array_map(static fn (array $one): array => [
                    'key' => $one['key'], 'role' => Clue::ALTERNATIVE, 'metric' => null, 'said' => $one['said']->toKept(), 'now' => null, 'before' => null, 'change' => null, 'in_points' => false,
                    'days' => [$days->startDate(), $days->endDate()], 'days_before' => [$days->previous()->startDate(), $days->previous()->endDate()], 'needs' => $one['needs'],
                ], $by->besides($question, $who->company, $days));
            } catch (Throwable $e) {
                report($e);

                return [];
            }
        });
    }

    /**
     * The company as its own sources tell of it: one, whatever books it has.
     *
     * @return array{id: int|null, name: string|null, currency: string|null, companies: list<int>}
     */
    private function wholeCompany(Knowledge $who, CompanyBooks $books): array
    {
        return ['id' => null, 'name' => null, 'currency' => $books->currency ?? $books->inOdoo[0]['currency'] ?? null, 'companies' => CompanyAuthority::companiesBehind((int) $who->company->id)];
    }

    /** @return array<string, SourceStanding> of everything the questions of this guardian rest on */
    private function connected(Knowledge $who, Watching $watching, DateRange $days): array
    {
        $asked = array_unique(array_merge([], ...array_map(static fn (Question $one): array => $one->sources, array_values($watching->questions()))));
        sort($asked);
        $standing = [];

        foreach ($asked === [] ? [] : $watching->questions() as $question) {
            $by = $this->questions->broughtBy($question->key);
            $by === null || $standing += $this->once('connected.'.$by::class.'.'.implode(',', $asked).'.'.$days->key(), static fn (): array => $by->standing($who->company, array_values($asked), $days));
        }

        return $standing;
    }

    /** @return array<string, SourceStanding> of every source a question that means something here rests on */
    private function standing(CompanyBooks $books): array
    {
        return $this->once('standing', function () use ($books): array {
            $does = $this->once('shape', fn (): array => $this->shape->of($books->companyIds()));
            $asked = array_unique(array_merge(...array_map(static fn (Question $one): array => $one->isConnected ? [] : $one->sources, array_values($this->questions->all()))));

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
