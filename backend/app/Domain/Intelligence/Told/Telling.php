<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Support\ReadOnce;
use App\Domain\Support\TellsAny;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Whom a figure over told facts is asked of: the sources that speak, those that tell the same and are not counted, the
 * companies in view that have none, and from when to when all of it is known.
 */
final readonly class Telling
{
    /**
     * @param  list<int>  $companies
     * @param  list<Voice>  $voices
     * @param  list<Reach>  $reaches  of every source that tells of it, heard or not
     * @param  list<int>  $unread  sources that would be heard, and nothing of them was ever read whole
     * @param  list<Reach>  $partless  those that are believed for the whole and never told a part of it
     * @param  list<Voice>  $elsewhere  who is believed in the companies that had one of these sources before or after
     */
    private function __construct(public ToldSource $source, public array $companies, public array $voices, public array $reaches, private Lives $lives, private array $unread = [], private array $partless = [], private array $elsewhere = []) {}

    public static function of(string $source, MetricContext $context): self
    {
        $told = ToldSources::all()[$source];
        $companies = $context->entityIds;

        if ($companies === []) {
            return new self($told, [], [], [], Lives::of([]));
        }

        return ReadOnce::of("who tells {$told->id} for ".implode(',', $companies), static fn (): self => self::ask($told, $companies));
    }

    /** @param  non-empty-list<int>  $companies */
    private static function ask(ToldSource $told, array $companies): self
    {
        $speakers = app(SaysWhoSpeaks::class);
        $voices = $speakers->of($companies, $told->fact, $told->dataset);
        $reaches = app(SaysHowFarItIsRead::class)->of($companies, $told->dataset);
        $lives = Lives::of(array_values(array_unique(array_map(static fn (Voice|Reach $one): int => $one->source, [...$voices, ...$reaches]))));

        if ($told->isStanding) {
            // How things stand is told by whoever still tells, and is believed today: what was handed back stands as nobody knows.
            $today = CarbonImmutable::now(BusinessTime::zone())->toDateString();
            $voices = array_values(array_filter($voices, static fn (Voice $one): bool => $one->isWithin($today, $today)));
            [$voices, $reaches] = array_map(static fn (array $those): array => array_values(array_filter($those, static fn (Voice|Reach $one): bool => ! $lives->isOver($one->source))), [$voices, $reaches]);
        }

        $read = array_values(array_filter($reaches, static fn (Reach $one): bool => ! $one->isNothingYet()));
        $known = array_map(static fn (Reach $one): int => $one->source, $read);
        $unread = array_values(array_unique(array_filter(array_map(static fn (Voice|Reach $one): int => $one->source, [...$voices, ...$reaches]), static fn (int $one): bool => ! in_array($one, $known, true))));
        // Somebody may be believed whom nobody reads. As long as others are, that is a gap in the figure and no nought.
        $voices = array_values(array_filter($voices, static fn (Voice $one): bool => in_array($one->source, $known, true) || ($one->isApproved && $read === [] && ! $told->isStanding)));

        [$voices, $reaches, $partless] = self::whoTellTheParts($told, $voices, $read);
        $beyond = array_values(array_diff(array_unique(array_map($lives->company(...), array_merge(...array_map($lives->others(...), array_map(static fn (Voice $one): int => $one->source, $voices))))), $companies));

        return new self($told, $companies, $voices, $reaches, $lives, $unread, $partless, $beyond === [] ? [] : $speakers->of($beyond, $told->fact, $told->dataset));
    }

    /**
     * Those that tell of the parts as well. A store that never told a line of an order did not sell nothing, and a platform
     * that claims nothing at all was not asked for its claims: they are left out, and named beside what the others tell.
     *
     * @param  list<Voice>  $voices
     * @param  list<Reach>  $reaches
     * @return array{0: list<Voice>, 1: list<Reach>, 2: list<Reach>}
     */
    private static function whoTellTheParts(ToldSource $told, array $voices, array $reaches): array
    {
        if ($told->part === null || $reaches === []) {
            return [$voices, $reaches, []];
        }

        $sources = array_map(static fn (Reach $one): int => $one->source, $reaches);
        $tell = DB::table('connect_sources as s')->whereIn('s.id', $sources)->whereIn('s.legal_entity_id', array_map(static fn (Reach $one): int => $one->company, $reaches))
            ->whereRaw(TellsAny::of($told->part, 's'))->pluck('s.id')->all();
        $doIt = static fn (Voice|Reach $one): bool => in_array($one->source, $tell, true);
        $heard = array_map(static fn (Voice $one): int => $one->source, $voices);

        return [array_values(array_filter($voices, $doIt)), array_values(array_filter($reaches, $doIt)), array_values(array_filter($reaches, static fn (Reach $one): bool => ! $doIt($one) && in_array($one->source, $heard, true)))];
    }

    /** SQL: whether a row `f` is of a source that is believed for this day. */
    public function believes(string $day): string
    {
        return (new Heard($this->voices, $this->lives))->isBelieved('f', $day);
    }

    /** @return array<int, string> by source: the day it was last read whole on, without those of which nobody says it */
    public function wholeOn(): array
    {
        $days = [];

        foreach ($this->counted() as $one) {
            if ($one->readOn !== null) {
                $days[$one->source] = $one->readOn;
            }
        }

        return $days;
    }

    /** Whose word counts, also against that of a company that had the same source before or after. */
    public function counts(): Heard
    {
        return new Heard([...$this->voices, ...$this->elsewhere], $this->lives);
    }

    /** The same for one company alone. */
    public function ofOne(int $company): self
    {
        $its = static fn (Voice|Reach $one): bool => $one->company === $company;

        return new self(
            $this->source, [$company], array_values(array_filter($this->voices, $its)), array_values(array_filter($this->reaches, $its)), $this->lives,
            array_values(array_filter($this->unread, fn (int $one): bool => $this->lives->company($one) === $company)), array_values(array_filter($this->partless, $its)), $this->elsewhere,
        );
    }

    /** The same for one source alone. */
    public function ofSource(int $source): self
    {
        $its = static fn (Voice|Reach $one): bool => $one->source === $source;

        return new self(
            $this->source, $this->companies, array_values(array_filter($this->voices, $its)), array_values(array_filter($this->reaches, $its)), $this->lives,
            array_values(array_intersect($this->unread, [$source])), array_values(array_filter($this->partless, $its)), $this->elsewhere,
        );
    }

    /**
     * The same, with how far each is read as whoever asks knows it to be meant.
     *
     * @param  Closure(Reach): Reach  $meant
     */
    public function reaching(Closure $meant): self
    {
        return new self($this->source, $this->companies, $this->voices, array_map($meant, $this->reaches), $this->lives, $this->unread, $this->partless, $this->elsewhere);
    }

    /** @return list<int> the numbers of the sources that are counted */
    public function heard(): array
    {
        return array_values(array_unique(array_map(static fn (Voice $one): int => $one->source, $this->voices)));
    }

    /** @return list<Reach> those that tell of the same and are not counted */
    public function silent(): array
    {
        $heard = $this->heard();

        return array_values(array_filter($this->reaches, static fn (Reach $one): bool => ! in_array($one->source, $heard, true)));
    }

    /** @return list<int> companies in view that nobody told anything of this of */
    public function without(): array
    {
        return array_values(array_diff($this->companies, array_map(static fn (Voice $one): int => $one->company, $this->voices)));
    }

    /**
     * The first day all of those that are counted are known from, of those that are heard on any of these days. One that
     * somebody else had before, or that is believed from a day on, need not be known before that.
     */
    public function from(?string $start = null, ?string $end = null): ?string
    {
        $heard = $this->heardWithin($start, $end);
        $days = array_filter($heard, fn (array $one): bool => $one[1]->from > $this->owesFrom($one[0]));

        return match (true) {
            $heard === [] => null,
            $days === [] => min(array_map(static fn (array $one): string => $one[1]->from, $heard)),
            default => max(array_map(static fn (array $one): string => $one[1]->from, $days)),
        };
    }

    /** The last day all of them are known to. One that was read to its end, or to the last day it is believed for, is known for good. */
    public function to(?string $start = null, ?string $end = null): ?string
    {
        $heard = $this->heardWithin($start, $end);
        $days = array_filter($heard, fn (array $one): bool => $one[1]->to < ($this->owesTo($one[0]) ?? '9999-12-31'));

        return match (true) {
            $heard === [] => null,
            $days === [] => max(array_map(static fn (array $one): string => $one[1]->to, $heard)),
            default => min(array_map(static fn (array $one): string => $one[1]->to, $days)),
        };
    }

    /**
     * Those that are counted on any of these days, each with how far it is read.
     *
     * @return list<array{0: Voice, 1: Reach}>
     */
    private function heardWithin(?string $start, ?string $end): array
    {
        $found = [];

        foreach ($this->voices as $voice) {
            $isAsked = ($start === null || ($this->owesTo($voice) ?? $start) >= $start) && ($end === null || $this->owesFrom($voice) <= $end);
            $reach = $isAsked ? array_find($this->reaches, static fn (Reach $one): bool => $one->source === $voice->source) : null;
            $reach === null || $found[] = [$voice, $reach];
        }

        return $found;
    }

    /** @return list<Reach> how far each of them is read whose word is counted */
    private function counted(): array
    {
        $heard = $this->heard();

        return array_values(array_filter($this->reaches, static fn (Reach $one): bool => in_array($one->source, $heard, true)));
    }

    /** The first day this one is asked for: since it was the company's, and since it is believed. */
    private function owesFrom(Voice $voice): string
    {
        return max($this->lives->since($voice->source) ?? '', $voice->from ?? '');
    }

    /** And the last, none where neither ends. */
    private function owesTo(Voice $voice): ?string
    {
        $days = array_filter([$this->lastDayOf($voice->source), $voice->to], static fn (?string $one): bool => $one !== null);

        return $days === [] ? null : min($days);
    }

    /** Why there is no figure at all, where nobody tells anything of it. */
    public function whyNot(): ?Metric
    {
        return $this->voices === [] ? Metric::unavailable($this->companies === [] ? Unavailable::NO_COMPANY_IN_SCOPE : Unavailable::NO_SOURCE_TELLS_IT) : null;
    }

    /** Whether any of these days, both included, is outside of what is known. A day to come is nobody's gap. */
    public function isShortOf(string $start, string $end): bool
    {
        return $this->shortOf($start, $end) !== [];
    }

    /** Whether none of the days from this one on has come yet, of a fact that has a day. */
    public function isStillToCome(string $start): bool
    {
        return ! $this->source->isStanding && $start > CarbonImmutable::now(BusinessTime::zone())->toDateString();
    }

    /** Whether none of these days is known of anybody. */
    public function knowsNothingOf(string $start, string $end): bool
    {
        return ! $this->source->isStanding && array_all($this->counted(), fn (Reach $one): bool => array_all($this->believed($one->source), static fn (Voice $its): bool => max($start, $one->from, $its->from ?? '') > min($end, $one->to, $its->to ?? $end)));
    }

    /**
     * Those that are counted and not known for all the days they owe: from when they were given to when they ended, and
     * within the days they are believed for.
     *
     * @return list<Reach>
     */
    private function shortOf(string $start, string $end): array
    {
        if ($this->source->isStanding) {
            return [];
        }

        $end = min($end, CarbonImmutable::now(BusinessTime::zone())->toDateString());

        return array_values(array_filter($this->counted(), fn (Reach $one): bool => array_any($this->believed($one->source), function (Voice $its) use ($one, $start, $end): bool {
            [$first, $last] = [max($start, $this->owesFrom($its)), min($end, $this->owesTo($its) ?? $end)];

            return $first <= $last && ($first < $one->from || $last > $one->to);
        })));
    }

    /** @return list<Voice> */
    private function believed(int $source): array
    {
        return array_values(array_filter($this->voices, static fn (Voice $one): bool => $one->source === $source));
    }

    /** The last whole day a source was this company's, none where it still is. */
    private function lastDayOf(int $source): ?string
    {
        return ($until = $this->lives->until($source)) === null ? null : CarbonImmutable::parse($until)->subDay()->toDateString();
    }

    /** The figure of these days as far as they are known: none of days to come or of days nobody read, and otherwise no surer than what is known of them. */
    public function asFarAsItIsKnown(Metric $figure, string $start, string $end, ?MetricDefinition $of = null): Metric
    {
        return match (true) {
            $this->isStillToCome($start) => Metric::missing(Unavailable::NO_ACTIVITY, 'These days have not come yet.', 'لم تأتِ هذه الأيام بعد.'),
            $this->knowsNothingOf($start, $end) => Metric::unavailable(Unavailable::BEFORE_COVERAGE),
            default => $this->marked($figure, $start, $end, $of),
        };
    }

    /**
     * The figure, no surer than what is known of it: which days are read, who tells the whole and not its parts, which
     * company has nobody to tell it, and that something else tells of the same and nobody decided which of them is believed.
     */
    public function marked(Metric $figure, string $start, string $end, ?MetricDefinition $of = null): Metric
    {
        $doubts = $of === null ? [] : app(SaysWhatIsDoubted::class)->of($this, $of, $start, $end);
        $none = array_find($doubts, static fn (Doubt $one): bool => $one->isNothingLeft);

        if ($none !== null) {
            return Metric::missing(Unavailable::DATA_NOT_AVAILABLE, $none->en, $none->ar, $none->meta);
        }

        if (! $figure->isAvailable()) {
            return $figure;
        }

        foreach ($doubts as $doubt) {
            $figure = $figure->doubted($doubt->en, $doubt->ar, $doubt->meta);
        }

        if (($short = $this->shortOf($start, $end)) !== []) {
            $known = ['from' => (string) $this->from($start, $end), 'to' => (string) $this->to($start, $end)];
            $isAll = count($short) === count($this->heardWithin($start, $end)) && count(array_unique(array_map(static fn (Reach $one): string => $one->from.$one->to, $short))) === 1;
            $figure = $isAll ? self::doubt($figure, $known['from'] <= Reach::FROM_THE_BEGINNING ? 'days_until' : 'days', static fn (string $in): array => array_map(static fn (string $day): string => Reach::day($day, $in), $known), ['known_from' => $known['from'], 'known_to' => $known['to']])
                : self::doubt($figure, 'some_days', static fn (string $in): array => ['names' => implode($in === 'ar' ? '، ' : ', ', array_map(static fn (Reach $one): string => $one->name.' ('.$one->inWords($in).')', $short))], ['known_from' => $known['from'], 'known_to' => $known['to']]);
        }

        // One that ended before these days, or was somebody else's then, is missing from nothing.
        if (($unread = array_values(array_filter($this->unread, fn (int $one): bool => max($start, $this->lives->since($one) ?? '') <= min($end, $this->lastDayOf($one) ?? $end)))) !== []) {
            $figure = self::doubt($figure, 'unread', ['names' => implode(', ', array_unique(array_map($this->lives->name(...), $unread)))], ['sources_unread' => count($unread)]);
        }

        if (($partless = array_values(array_filter($this->partless, static fn (Reach $one): bool => $one->from <= $end && $one->to >= $start))) !== []) {
            $figure = self::doubt($figure, 'parts', ['names' => implode(', ', array_unique(array_map(static fn (Reach $one): string => $one->name, $partless)))], ['sources_without_parts' => count($partless)]);
        }

        if (($without = count($this->without())) > 0) {
            $figure = self::doubt($figure, 'companies', ['without' => $without, 'of' => count($this->companies)], ['companies_without' => $without]);
        }

        [$also, $later] = $this->leftOut($start, $end);

        if ($also !== []) {
            $figure = self::doubt($figure, 'also', ['names' => implode(', ', array_unique(array_map(static fn (Reach $one): string => $one->name, $also)))], ['also_told_by' => count($also)]);
        }

        if ($later !== []) {
            $figure = self::doubt($figure, 'later', ['names' => implode(', ', array_unique(array_map(static fn (Reach $one): string => $one->name, $later)))], ['came_later' => count($later)]);
        }

        return $figure;
    }

    /**
     * Those that tell of these days and are not counted: where nobody decided between them, and where they came after
     * the days were decided or closed. Whom a decision passed over is no doubt about it.
     *
     * @return array{0: list<Reach>, 1: list<Reach>}
     */
    private function leftOut(string $start, string $end): array
    {
        $asked = $this->source->isStanding ? $this->voices : array_values(array_filter($this->voices, static fn (Voice $one): bool => $one->isWithin($start, $end)));
        $heard = array_map(static fn (Voice $one): int => $one->source, $asked);
        $isKnown = fn (Reach $one): bool => $this->source->isStanding || ($one->from <= $end && $one->to >= $start);
        $later = array_values(array_filter($this->reaches, static fn (Reach $one): bool => $isKnown($one) && array_any($asked, static fn (Voice $its): bool => in_array($one->source, $its->later, true)
            && ($its->from === null || $its->from <= $one->to) && ($its->to === null || $its->to >= $one->from))));
        // One that has the word on later days only takes over from another, and is no doubt about the days before.
        $comesNext = array_diff(array_map(static fn (Voice $one): int => $one->source, array_filter($this->voices, static fn (Voice $one): bool => $one->from !== null && $one->from > $end)), array_map(static fn (Voice $one): int => $one->source, array_filter($this->voices, static fn (Voice $one): bool => $one->to !== null && $one->to < $start)));
        $also = array_values(array_filter($this->reaches, static fn (Reach $one): bool => ! in_array($one, $later, true) && ! in_array($one->source, [...$heard, ...$comesNext], true) && $isKnown($one)
            && array_any($asked, static fn (Voice $its): bool => $its->company === $one->company && ! $its->isApproved)));

        return [$also, $later];
    }

    /**
     * @param  array<string, string|int>|(Closure(string): array<string, string|int>)  $words  as they are, or in each language
     * @param  array<string, string|int>  $meta
     */
    private static function doubt(Metric $figure, string $why, array|Closure $words, array $meta): Metric
    {
        $in = static fn (string $locale): string => (string) __('enterprise_metrics.doubt.'.$why, $words instanceof Closure ? $words($locale) : $words, $locale);

        return $figure->doubted($in('en'), $in('ar'), $meta);
    }

    /** @return array<string, mixed> what stands beside the answer: who was asked, and how much of the days they know */
    public function told(): array
    {
        $approved = $this->voices !== [] && array_all($this->voices, static fn (Voice $one): bool => $one->isApproved);

        return [
            'fact' => $this->source->fact, 'dataset' => $this->source->dataset, 'authority' => $this->voices === [] ? null : ($approved ? 'approved' : 'usual'),
            'authority_version' => $approved ? max(array_map(static fn (Voice $one): int => (int) $one->version, $this->voices)) : null,
            'known_from' => $this->from(), 'known_to' => $this->to(), 'companies_without' => $this->without(),
            'sources' => array_map(fn (Reach $one): array => ['id' => $one->source, 'company' => $one->company, 'name' => $one->name, 'from' => $one->from, 'to' => $one->to, 'counts' => in_array($one->source, $this->heard(), true)], $this->reaches),
        ];
    }
}
