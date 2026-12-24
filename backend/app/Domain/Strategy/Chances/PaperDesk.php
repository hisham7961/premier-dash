<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\WhoseRates;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Watching\WhoCanOwn;
use App\Models\StrategyEvidence;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunityMove;
use App\Models\StrategyPaper;
use App\Models\StrategyPaperVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Writes feasibility papers. A version says what it says for good, and a change is another version. */
final readonly class PaperDesk
{
    public function __construct(
        private WhatAPaperShows $reading,
        private LawOfThePlace $law,
        private EvidenceDesk $evidence,
        private CompanyFigures $figures,
        private FigureRead $read,
        private ChanceScore $score,
        private EntityClock $clock,
        private AuditLogger $audit,
    ) {}

    /**
     * What a paper would say, kept nowhere.
     *
     * @param  array<string, mixed>  $content
     * @return StrategyPaperVersion|list<string> what stands in the way
     */
    public function work(Knowledge $who, StrategyOpportunity $of, array $content, string $language, User $by): StrategyPaperVersion|array
    {
        [$needs, $problems] = $this->needs($who, $of, $content, $by);
        [$figures, $wrong] = $problems === [] ? $this->reading->figures($content, WhoseRates::of((int) $who->company->id)) : [[], []];

        if ([...$problems, ...$wrong] !== []) {
            return [...$problems, ...$wrong];
        }

        $country = LawOfThePlace::country($of);
        $law = $this->law->standing($of);
        $content = [...$content, 'measures' => array_map(fn (array $one): array => [...$one, 'baseline' => $this->baseline($who, $one)], array_values($content['measures'] ?? []))];
        $gaps = $this->reading->gaps($content, $figures, $law);
        $says = [
            'language' => $language, 'content' => $content, 'figures' => $figures, 'gaps' => $gaps, 'verdict' => $this->reading->verdict($who, $of, $content, $figures, $gaps, $law),
            'law' => WhatAPaperShows::law($law, $country, $this->clock->today($who->company)->toDateString()), 'engine_version' => $figures['alternatives'][$figures['chosen']]['engine_version'] ?? null,
            'profile_version_id' => $who->versionId,
        ];

        return new StrategyPaperVersion([...$says, 'legal_entity_id' => $who->company->id, 'made_by' => $by->id, 'needs' => $needs]);
    }

    /**
     * @param  array<string, mixed>  $content
     * @param  int|null  $after  the version it was written on, where the paper stands already
     * @return StrategyPaperVersion|list<string>
     */
    public function write(Knowledge $who, StrategyOpportunity $of, ?StrategyPaper $paper, string $name, array $content, string $language, ?int $after, User $by): StrategyPaperVersion|array
    {
        $version = $this->work($who, $of, $content, $language, $by);

        if (is_array($version)) {
            return $version;
        }

        $kept = DB::transaction(function () use ($of, $paper, $name, $after, $by, $version): StrategyPaperVersion|array {
            $of = StrategyOpportunity::query()->lockForUpdate()->findOrFail($of->id);

            if (! in_array($of->stage, StrategyOpportunity::OPEN, true)) {
                return ['it_is_settled'];
            }

            if ($of->moves()->whateverItNeeds()->where('state', StrategyOpportunityMove::WAITING)->exists()) {
                return ['waits_for_an_answer'];
            }

            $paper = $paper === null
                ? StrategyPaper::query()->create(['legal_entity_id' => $of->legal_entity_id, 'opportunity_id' => $of->id, 'round' => $of->round, 'name' => $name, 'started_by' => $by->id, 'needs' => $version->needs])
                : StrategyPaper::query()->lockForUpdate()->findOrFail($paper->id);

            if ($paper->round !== $of->round) {
                return ['paper_of_an_older_round'];
            }

            if ((int) $paper->newest_version !== ($after ?? 0)) {
                return ['somebody_wrote_a_newer_one'];
            }

            $number = (int) $paper->newest_version + 1;
            $version->forceFill(['strategy_paper_id' => $paper->id, 'version' => $number, 'digest' => self::digest($version, $number)])->save();
            $paper->forceFill(['newest_version' => $number, 'name' => $name, 'needs' => array_values(array_unique([...$paper->needs, ...$version->needs]))])->save();

            foreach (StrategyEvidence::query()->where('legal_entity_id', $of->legal_entity_id)->whereKey($version->content['evidence_ids'] ?? [])->get() as $evidence) {
                $this->evidence->attach($version, $evidence, EvidenceKind::SUPPORTS);
            }

            $this->audit->log('strategy.paper.written', $paper, ['version' => $number, 'opportunity_id' => (int) $of->id], actor: $by);

            return $version;
        });

        if ($kept instanceof StrategyPaperVersion) {
            $this->score->assess($of->refresh(), $who, $this->clock->today($who->company));
        }

        return $kept;
    }

    /** What somebody read, to the letter. */
    public static function digest(StrategyPaperVersion $version, int $number): string
    {
        // As the database gives it back: an empty list and a number in a text read the same before and after.
        return hash('sha256', json_encode(self::inOrder([
            $number, $version->language, $version->content, $version->figures, $version->gaps, $version->verdict, $version->law, $version->engine_version,
        ]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array{0: list<string>, 1: list<string>} what its reader has to hold, and what stands in the way
     */
    private function needs(Knowledge $who, StrategyOpportunity $of, array $content, User $by): array
    {
        $problems = [];
        $ids = array_values(array_unique(array_map(intval(...), $content['evidence_ids'] ?? [])));
        $evidence = $this->evidence->among($who->company, $ids, $by)->rows;

        if ($evidence->count() !== count($ids)) {
            $problems[] = 'evidence_not_found';
        }

        $metrics = array_values(array_unique(array_filter(array_column($content['measures'] ?? [], 'metric'))));
        $unknown = array_diff($metrics, CompanyFigures::ids()) !== [];
        $needs = $unknown ? [] : $this->figures->needs($who->company, $metrics);

        if ($unknown || ! $this->score->mayRead($by, (int) $who->company->id, $needs)) {
            $problems[] = 'measure_not_found';
        }

        foreach (array_filter([$content['responsible_id'] ?? null, ...array_column($content['roadmap'] ?? [], 'person_id')]) as $person) {
            $one = User::query()->find($person);

            if ($one === null || ! WhoCanOwn::isOne($one, $who)) {
                $problems[] = 'person_not_here';
            }
        }

        $chosen = array_filter($content['alternatives'], static fn (array $one): bool => $one['is_chosen'] ?? false);
        $problems = [...$problems, ...(count($chosen) > 1 ? ['one_way_is_chosen'] : []), ...(in_array(WhatAPaperShows::DO_NOTHING, array_column($content['alternatives'], 'key'), true) ? [] : ['doing_nothing_is_a_way'])];

        return [array_values(array_unique([Permissions::STRATEGY_VIEW_FINANCE, ...$of->needs, ...$needs, ...$evidence->flatMap(static fn (StrategyEvidence $one): array => $one->needs)->all()])), array_values(array_unique($problems))];
    }

    /**
     * What a measure stands at before anything is done, over as many days as it will be read over.
     *
     * @param  array<string, mixed>  $measure
     * @return array{value: string|null, days: array{0: string, 1: string}|null, why: array<string, mixed>|null}
     */
    private function baseline(Knowledge $who, array $measure): array
    {
        if (($measure['metric'] ?? null) === null) {
            return ['value' => null, 'days' => null, 'why' => null];
        }

        $last = CarbonImmutable::parse($this->clock->today($who->company)->toDateString())->subDay();
        [$figure, $why] = $this->read->over($who, $measure['metric'], $days = DateRange::of($last->subDays((int) $measure['over_days'] - 1)->toDateString(), $last->toDateString()));

        return ['value' => $figure?->metric->decimal(), 'days' => [$days->startDate(), $days->endDate()], 'why' => $why?->toKept()];
    }

    private static function inOrder(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::inOrder(...), $value);
    }
}
