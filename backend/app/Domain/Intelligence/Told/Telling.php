<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Support\ReadOnce;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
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
     */
    private function __construct(public ToldSource $source, public array $companies, public array $voices, public array $reaches) {}

    public static function of(string $source, MetricContext $context): self
    {
        $told = ToldSources::all()[$source];
        $companies = $context->entityIds;

        if ($companies === []) {
            return new self($told, [], [], []);
        }

        return ReadOnce::of("who tells {$told->id} for ".implode(',', $companies), static fn (): self => new self(
            $told, $companies, ...self::whoTellTheParts($told, app(SaysWhoSpeaks::class)->of($companies, $told->fact, $told->dataset), app(SaysHowFarItIsRead::class)->of($companies, $told->dataset)),
        ));
    }

    /**
     * Those that tell of the parts as well. A store that never told a line of an order did not sell nothing, and a platform
     * that claims nothing at all was not asked for its claims.
     *
     * @param  list<Voice>  $voices
     * @param  list<Reach>  $reaches
     * @return array{0: list<Voice>, 1: list<Reach>}
     */
    private static function whoTellTheParts(ToldSource $told, array $voices, array $reaches): array
    {
        if ($told->part === null || $reaches === []) {
            return [$voices, $reaches];
        }

        $sources = array_map(static fn (Reach $one): int => $one->source, $reaches);
        $tell = DB::table('connect_sources as s')->whereIn('s.id', $sources)->whereIn('s.legal_entity_id', array_map(static fn (Reach $one): int => $one->company, $reaches))->whereExists(static fn (Builder $any): Builder => $any->from($told->part.' as p')->whereColumn('p.connect_source_id', 's.id'))->pluck('s.id')->all();
        $doIt = static fn (Voice|Reach $one): bool => in_array($one->source, $tell, true);

        return [array_values(array_filter($voices, $doIt)), array_values(array_filter($reaches, $doIt))];
    }

    /** The same for one company alone. */
    public function ofOne(int $company): self
    {
        $its = static fn (Voice|Reach $one): bool => $one->company === $company;

        return new self($this->source, [$company], array_values(array_filter($this->voices, $its)), array_values(array_filter($this->reaches, $its)));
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
     * The first day all of those that are counted are known from. One that is believed from a day on need not be known
     * before it.
     */
    public function from(?string $start = null, ?string $end = null): ?string
    {
        $days = [];

        foreach ($this->heardWithin($start, $end) as [$voice, $reach]) {
            $days[] = $voice->from !== null && $reach->from <= $voice->from ? null : $reach->from;
        }

        return $days === [] ? null : (max($days) ?? min(array_map(static fn (array $one): string => $one[1]->from, $this->heardWithin($start, $end))));
    }

    public function to(?string $start = null, ?string $end = null): ?string
    {
        $heard = $this->heardWithin($start, $end);
        $days = array_values(array_filter(array_map(static fn (array $one): ?string => $one[0]->to !== null && $one[1]->to >= $one[0]->to ? null : $one[1]->to, $heard)));

        return $heard === [] ? null : ($days === [] ? max(array_map(static fn (array $one): string => $one[1]->to, $heard)) : min($days));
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
            $isAsked = ($start === null || $voice->to === null || $voice->to >= $start) && ($end === null || $voice->from === null || $voice->from <= $end);
            $reach = $isAsked ? array_find($this->reaches, static fn (Reach $one): bool => $one->source === $voice->source) : null;
            $reach === null || $found[] = [$voice, $reach];
        }

        return $found;
    }

    /** Why there is no figure at all, where nobody tells anything of it. */
    public function whyNot(): ?Metric
    {
        return $this->voices === [] ? Metric::unavailable($this->companies === [] ? Unavailable::NO_COMPANY_IN_SCOPE : Unavailable::NO_SOURCE_TELLS_IT) : null;
    }

    /** Whether any of these days, both included, is outside of what is known. A day to come is nobody's gap. */
    public function isShortOf(string $start, string $end): bool
    {
        [$from, $to] = [$this->from($start, $end), $this->to($start, $end)];

        return ! $this->source->isStanding && $from !== null && ($start < $from || min($end, CarbonImmutable::now(BusinessTime::zone())->toDateString()) > $to);
    }

    /** Whether none of these days is known. */
    public function knowsNothingOf(string $start, string $end): bool
    {
        [$from, $to] = [$this->from($start, $end), $this->to($start, $end)];

        return ! $this->source->isStanding && ($from === null || $end < $from || $start > $to);
    }

    /**
     * The figure, no surer than what is known of it: which days are read, which company has nobody to tell it, and that
     * something else tells of the same and nobody decided which of them is believed.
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

        if ($this->isShortOf($start, $end)) {
            $words = ['from' => (string) $this->from($start, $end), 'to' => (string) $this->to($start, $end)];
            $figure = $figure->doubted((string) __('enterprise_metrics.doubt.days', $words, 'en'), (string) __('enterprise_metrics.doubt.days', $words, 'ar'), ['known_from' => $words['from'], 'known_to' => $words['to']]);
        }

        if (($without = count($this->without())) > 0) {
            $words = ['without' => $without, 'of' => count($this->companies)];
            $figure = $figure->doubted((string) __('enterprise_metrics.doubt.companies', $words, 'en'), (string) __('enterprise_metrics.doubt.companies', $words, 'ar'), ['companies_without' => $without]);
        }

        $silent = $this->silent();

        if ($silent !== [] && array_any($this->voices, static fn (Voice $one): bool => ! $one->isApproved)) {
            $words = ['names' => implode(', ', array_unique(array_map(static fn (Reach $one): string => $one->name, $silent)))];
            $figure = $figure->doubted((string) __('enterprise_metrics.doubt.also', $words, 'en'), (string) __('enterprise_metrics.doubt.also', $words, 'ar'), ['also_told_by' => count($silent)]);
        }

        return $figure;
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
