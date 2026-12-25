<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Insights\Watch\SourcesStand;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Domain\Strategy\Contracts\AddsToABrief;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyBrief;
use App\Models\StrategyEvidence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes a brief: every part of the center is asked for the same days, on nobody's behalf, and what they say is
 * kept as it was said, each fact with the permissions it takes.
 *
 * Four answers are told apart and never one for another: a part told something, it looked and nothing changed,
 * it cannot say, or it failed. It is called inside the one company, from work nobody waits for.
 */
final readonly class BriefMaker
{
    /** Of one part a brief holds the gravest points, and how many more there are. The figures of the books are never cut. */
    private const MOST_OF_A_PART = 12;

    /**
     * @param  iterable<SpeaksInABrief>  $parts
     * @param  iterable<AddsToABrief>  $added
     */
    public function __construct(
        private iterable $parts,
        private LinesOfABrief $lines,
        private EvidenceDesk $evidence,
        private BooksOfACompany $books,
        private SourcesStand $sources,
        private iterable $added = [],
    ) {}

    /**
     * The brief of these days as things are known now. Where nothing is known better, it is the one that is there.
     *
     * @param  CarbonImmutable|null  $notBefore  one that was written before this moment does not stand for this one, whatever it says
     */
    public function make(Knowledge $who, string $kind, DateRange $days, string $because, ?User $askedBy = null, ?CarbonImmutable $notBefore = null): StrategyBrief
    {
        [$sections, $quiet] = $this->heard($who, $days);
        [$lines, $noLines] = $this->drawn($who, $kind, $days);

        return $this->keep($who, [
            'kind' => $kind, 'slot' => BriefKinds::slot($days), 'days_from' => $days->startDate(), 'days_to' => $days->endDate(),
            'sections' => $sections, 'charts' => $lines, 'because' => $because, 'asked_by' => $askedBy?->id,
        ], [...$quiet, 'lines_failed' => $noLines], $notBefore);
    }

    /**
     * The brief of something grave that happened, with that alone in it.
     *
     * @param  array<string, mixed>  $section  as `heard()` gives it, with only these facts
     */
    public function makeOfAnEvent(Knowledge $who, DateRange $days, array $section, string $severity, string $slot): StrategyBrief
    {
        $needs = array_values(array_unique(array_merge(...array_column($section['facts'], 'needs'))));

        return $this->keep($who, [
            'kind' => BriefKinds::EVENT, 'slot' => $slot, 'days_from' => $days->startDate(), 'days_to' => $days->endDate(),
            'sections' => [$section], 'charts' => [], 'because' => StrategyBrief::BY_AN_EVENT, 'severity' => $severity, 'needs' => $needs,
        ], ['asked' => 1, 'silent' => [], 'failed' => [], 'lines_failed' => false]);
    }

    /**
     * What every part says of these days. Only a brief leaves out what is beyond its length, and counts it with what
     * it takes to read it. Whoever looks for what is grave gets all of it.
     *
     * @return array{0: list<array<string, mixed>>, 1: array{asked: int, silent: list<array<string, mixed>|null>, failed: list<array<string, mixed>|null>}}
     */
    public function heard(Knowledge $who, DateRange $days, bool $graveOnly = false): array
    {
        $sections = $silent = $failed = [];
        $asked = 0;

        foreach ([...$this->parts, ...$this->othersFor($who, $graveOnly)] as $part) {
            // Figures of the books are told and not judged, so nothing grave ever comes from them.
            if ($graveOnly && $part instanceof FiguresOfTheDays) {
                continue;
            }

            $asked++;

            try {
                // A part that breaks a statement takes nothing with it that others have done.
                $said = DB::transaction(static fn (): ?BriefPart => $part->part(new BriefAsk($who, $days, wantsAll: true)));
            } catch (Throwable $e) {
                report($e);
                $failed[] = $part::class;

                continue;
            }

            if ($said === null) {
                $silent[] = $part::class;

                continue;
            }

            $facts = $this->facts($who->company, $said);
            $kept = $graveOnly || $part instanceof FiguresOfTheDays ? $facts : array_slice($facts, 0, self::MOST_OF_A_PART);
            $sections[] = [
                'by' => self::markOf($part::class), 'section' => $said->section, 'title' => $said->title->toKept(), 'nothing_changed' => $said->nothingChanged,
                'facts' => $kept, 'more' => self::counted(array_slice($facts, count($kept))),
            ];
        }

        $names = $silent === [] && $failed === [] ? [] : $this->namesFromBefore((int) $who->company->id);
        $named = static fn (array $classes): array => array_map(static fn (string $class): ?array => $names[self::markOf($class)] ?? null, $classes);

        // The gravest first. What did not change comes after what did.
        usort($sections, static fn (array $a, array $b): int => self::gravest($a) <=> self::gravest($b));

        return [$sections, ['asked' => $asked, 'silent' => $named($silent), 'failed' => $named($failed)]];
    }

    /** @return list<AddsToABrief> centers beside this one that work for the company; what is grave is for the parts of this center to say */
    private function othersFor(Knowledge $who, bool $graveOnly): array
    {
        return $graveOnly ? [] : array_values(array_filter([...$this->added], static fn (AddsToABrief $one): bool => $one->speaksOf($who->company)));
    }

    public static function rank(string $severity): int
    {
        return Severity::rank($severity);
    }

    /** @param  array<string, mixed>  $section */
    private static function gravest(array $section): int
    {
        return $section['facts'] === [] ? count(Severity::ALL) + 1 : min(array_map(static fn (array $one): int => self::rank($one['severity']), $section['facts']));
    }

    /** @return list<array<string, mixed>> */
    private function facts(LegalEntity $company, BriefPart $said): array
    {
        $rests = StrategyEvidence::query()->whateverItNeeds()->where('legal_entity_id', $company->id)
            ->whereKey(array_merge(...array_map(static fn (BriefFact $one): array => $one->evidenceIds, $said->facts)))->get(['id', 'needs'])->keyBy('id');

        $facts = array_map(static function (BriefFact $one) use ($rests, $said): array {
            $ids = array_values(array_unique(array_filter($one->evidenceIds, static fn (int $id): bool => $rests->has($id))));

            return [
                'key' => substr(hash('sha256', json_encode([$said->section, $one->said->toKept(), $one->on, $one->link], JSON_THROW_ON_ERROR)), 0, 24),
                'said' => $one->said->toKept(), 'severity' => $one->severity, 'on' => $one->on, 'link' => $one->link, 'evidence_ids' => $ids,
                'figure' => $one->figure === null ? null : json_decode(json_encode($one->figure, JSON_THROW_ON_ERROR), true, 32, JSON_THROW_ON_ERROR),
                'about' => self::about($said->section, $one), 'is_unknown' => $one->isUnknown, 'waits' => $one->waits,
                'needs' => array_values(array_unique([...$one->needs, ...$one->figure->needs ?? [], ...array_merge(...array_map(static fn (int $id): array => $rests[$id]->needs, $ids))])),
            ];
        }, $said->facts);

        usort($facts, static fn (array $a, array $b): int => self::rank($a['severity']) <=> self::rank($b['severity']));

        return $facts;
    }

    /**
     * What a fact is about, without how it stands today: a figure in the sentence moves and the thing is the same. A
     * part whose sentences or links do not tell one thing from another says it itself.
     */
    private static function about(string $section, BriefFact $fact): string
    {
        $about = $fact->about ?? [$fact->link, preg_replace('/\p{Nd}[\p{Nd}.,:%\/-]*/u', '#', json_encode($fact->said->toKept(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))];

        return substr(hash('sha256', json_encode([$section, $about], JSON_THROW_ON_ERROR)), 0, 40);
    }

    /**
     * @param  list<array<string, mixed>>  $facts
     * @return list<array{needs: list<string>, count: int}>
     */
    private static function counted(array $facts): array
    {
        $by = [];

        foreach ($facts as $one) {
            $needs = $one['needs'];
            sort($needs);
            $key = implode(',', $needs);
            $by[$key] = ['needs' => $needs, 'count' => ($by[$key]['count'] ?? 0) + 1];
        }

        return array_values($by);
    }

    /** @return array{0: list<array<string, mixed>>, 1: bool} the lines, and whether they could not be drawn */
    private function drawn(Knowledge $who, string $kind, DateRange $days): array
    {
        try {
            return [DB::transaction(fn (): array => $this->lines->of($who, $kind, $days)), false];
        } catch (Throwable $e) {
            report($e);

            return [[], true];
        }
    }

    /**
     * @param  array<string, mixed>  $brief
     * @param  array<string, mixed>  $quiet
     */
    private function keep(Knowledge $who, array $brief, array $quiet, ?CarbonImmutable $notBefore = null): StrategyBrief
    {
        $company = (int) $who->company->id;
        $digest = hash('sha256', json_encode([$brief['sections'], $brief['charts'], $quiet, $who->versionId], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($who, $brief, $quiet, $company, $digest, $notBefore): StrategyBrief {
            $of = ['legal_entity_id' => $company, 'kind' => $brief['kind'], 'slot' => $brief['slot']];
            $last = StrategyBrief::query()->whateverItNeeds()->where($of)->orderByDesc('edition')->first();

            $stands = $last !== null && ($notBefore === null || $last->made_at->greaterThanOrEqualTo($notBefore));

            if ($last !== null && ($brief['kind'] === BriefKinds::EVENT || ($stands && $last->digest === $digest))) {
                return $last;
            }

            $made = StrategyBrief::query()->whateverItNeeds()->createOrFirst([...$of, 'edition' => ($last->edition ?? 0) + 1], [
                ...$brief, 'digest' => $digest, 'profile_version_id' => $who->versionId, 'made_at' => now(),
                'coverage' => [...$quiet, 'sources' => $this->sourcesOf($who->company), 'profile_version' => $who->isWritten() ? $who->version : null],
            ]);

            if ($made->wasRecentlyCreated) {
                $ids = array_merge(...array_map(static fn (array $section): array => array_merge(...array_column($section['facts'], 'evidence_ids')), $brief['sections']));

                foreach (StrategyEvidence::query()->whateverItNeeds()->where('legal_entity_id', $company)->whereKey($ids)->get() as $proof) {
                    $this->evidence->attach($made, $proof, EvidenceKind::SUPPORTS);
                }
            }

            return $made;
        });
    }

    /** @return list<array<string, mixed>> how the books stood when it was written */
    private function sourcesOf(LegalEntity $company): array
    {
        $books = $this->books->of($company);

        return $books->keptHere || $books->whyNotRead !== null ? [] : array_values(array_map(
            static fn (SourceStanding $one): array => ['source' => $one->source, 'state' => $one->state, 'last_read' => $one->lastRead?->utc()->toIso8601String()],
            $this->sources->of([FactSource::INVOICES, FactSource::RESULT_LINES], $books->companyIds()),
        ));
    }

    /**
     * What the parts called themselves in earlier briefs, so that one that is silent today has a name.
     *
     * @return array<string, array<string, mixed>>
     */
    private function namesFromBefore(int $company): array
    {
        $names = [];

        foreach (StrategyBrief::query()->whateverItNeeds()->where('legal_entity_id', $company)->orderByDesc('id')->limit(30)->pluck('sections') as $sections) {
            foreach ($sections as $one) {
                $names[$one['by']] ??= $one['title'];
            }
        }

        return $names;
    }

    private static function markOf(string $class): string
    {
        return substr(hash('sha256', $class), 0, 16);
    }
}
