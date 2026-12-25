<?php

declare(strict_types=1);

namespace App\Http\Resources\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Strategy\Chances\ChanceDesk;
use App\Domain\Strategy\Chances\ChancePages;
use App\Domain\Strategy\Chances\ChanceScore;
use App\Domain\Strategy\Chances\ChancesTold;
use App\Domain\Strategy\Chances\ChanceWords as Words;
use App\Domain\Strategy\Chances\Finders\Answer;
use App\Domain\Strategy\Chances\FollowUp;
use App\Domain\Strategy\Chances\LawOfThePlace;
use App\Domain\Strategy\Chances\StagesOfAnOpportunity;
use App\Domain\Strategy\Chances\WhatAPaperShows;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Models\LegalEntity;
use App\Models\StrategyOpportunity as One;
use App\Models\StrategyOpportunityLook;
use App\Models\StrategyOpportunityMove as Move;
use App\Models\StrategyOpportunityReading;
use App\Models\StrategyOpportunityReview;
use App\Models\StrategyOpportunitySign;
use App\Models\StrategyPaper;
use App\Models\StrategyPaperVersion;
use App\Models\User;

/** How opportunities, their steps and their papers are told, each to the reader who asks. */
final readonly class ChanceAnswer
{
    public function __construct(
        private ChanceScore $score, private ScoreDesk $scores, private StagesOfAnOpportunity $stages, private EvidenceDesk $evidence, private LawOfThePlace $law, private StrategyTasks $tasks, private ApprovalGate $gate, private ChancesTold $told, private EntityClock $clock,
    ) {}

    /** @return array<string, mixed> one of a list */
    public function row(One $one, LegalEntity $company, User $reader, ?Score $score = null): array
    {
        $score ??= $this->score->forReader($one, $reader);
        $why = array_values(array_filter($one->why_us, fn (array $its): bool => $this->score->mayRead($reader, (int) $company->id, $its['needs'])))[0] ?? null;

        return [
            'id' => (int) $one->id, 'title' => $one->titled['en'], 'title_ar' => $one->titled['ar'], 'type' => Words::coded('types', $one->type), 'scope' => Words::coded('scopes', $one->scope), 'country' => $one->country,
            'stage' => Words::coded('stages', $one->stage), 'round' => $one->round, 'reopened' => $one->reopened_times > 0,
            'score' => ['value' => $score->value, 'coverage' => $score->coverage, 'why_none' => $score->whyNone], 'blockers' => $score->blockers, 'why_us' => $why === null ? null : Said::fromKept($why['said']),
            'owner' => self::person($one->owner), 'next_step' => $one->next_step, 'next_step_on' => $one->next_step_on?->toDateString(), 'next_review_on' => $one->next_review_on?->toDateString(), 'deferred_until' => $one->deferred_until?->toDateString(),
            'found_on' => $one->found_on->toDateString(), 'last_seen_on' => $one->last_seen_on->toDateString(), 'found_by' => $one->finder === null ? 'person' : 'center', 'joined_to' => $one->joined_to_id === null ? null : (int) $one->joined_to_id,
            'link' => ChancePages::one($one),
        ];
    }

    /** @return array<string, mixed> everything of one opportunity */
    public function whole(One $one, Knowledge $who, User $reader): array
    {
        $company = $who->company;
        $score = $this->score->forReader($one, $reader);
        $may = static fn (string $permission): bool => CompanyAuthority::holdsForEntity($reader, $permission, (int) $company->id);
        $law = $this->law->standing($one);
        $waiting = $one->moves()->where('state', Move::WAITING)->with(['approval', 'person', 'madeBy', 'paperVersion'])->first();
        $first = $one->says['first_step']['said'] ?? null;

        return [
            ...$this->row($one, $company, $reader, $score), 'revision' => (int) $one->revision, 'is_settled' => in_array($one->stage, One::SETTLED, true), 'stages' => Words::list('stages', One::STAGES),
            'score' => $score, 'score_about' => Said::of('strategy_chances.about'), 'score_parts' => array_combine($parts = array_column($score->parts, 'key'), array_map(static fn (string $part): Said => Said::of('strategy_chances.score.parts.'.$part), $parts)), 'trend' => $this->scores->trend(ChanceScore::MODEL, $company, $one),
            'confidence' => ['level' => $one->confidence['level'], 'because' => Said::allFromKept($one->confidence['because'])],
            'why_us' => array_values(array_map(static fn (array $its): Said => Said::fromKept($its['said']), array_filter($one->why_us, fn (array $its): bool => $this->score->mayRead($reader, (int) $company->id, $its['needs'])))),
            'first_step' => $first === null ? null : Said::fromKept($first),
            'offers' => array_values(array_map(static fn ($offer): array => ['key' => $offer->key, 'name' => $offer->name('en'), 'name_ar' => $offer->name('ar')], array_filter($who->offers(), static fn ($offer): bool => in_array($offer->key, $one->offer_keys, true)))),
            'twins' => $one->twins()->orderBy('id')->limit(5)->get()->map(static fn (One $other): array => ['id' => (int) $other->id, 'title' => $other->titled['en'], 'title_ar' => $other->titled['ar'], 'stage' => Words::coded('stages', $other->stage), 'link' => ChancePages::one($other)])->all(),
            'says' => array_map(fn (string $field): array => $this->says($field, $one->says[$field] ?? null, $company, $reader), ChanceDesk::FIELDS),
            'law' => ['state' => $law->state, 'said' => $law->said(), 'country' => $one->country ?? $company->country_code, 'as_of' => $law->asOf, 'blockers' => $law->blockers, 'conditions' => $law->conditions, 'references' => $law->references],
            'signs' => $one->signs()->orderByDesc('seen_on')->orderByDesc('id')->limit(50)->get()->map(fn (StrategyOpportunitySign $sign): array => self::sign($sign, $may(Permissions::SALES_VIEW_CUSTOMERS)))->all(),
            'evidence' => EvidenceAnswer::of($this->evidence->of($one, $reader)),
            'moves' => $one->moves()->with(['person', 'madeBy', 'decidedBy', 'sign'])->orderByDesc('id')->limit(100)->get()->map(self::move(...))->all(),
            'waits_for' => $waiting === null ? null : $this->asked($waiting, $one, $reader),
            'papers' => $one->papers()->orderByDesc('id')->get()->map(fn (StrategyPaper $paper): array => $this->paperRow($paper->setRelation('opportunity', $one), $company, $reader))->all(),
            'tasks' => $this->tasks->about($one, $reader),
            'next' => $one->joined_to_id !== null ? [] : array_map(fn (string $to): array => [
                'to' => Words::coded('stages', $to), 'conditions' => $this->stages->conditions($one, $to, $who, $reader), 'takes_a_reason' => StagesOfAnOpportunity::takesAReason($one->stage, $to), 'takes_a_yes' => $to === One::AWAITING,
                'takes_a_day' => $to === One::DEFERRED, 'takes_evidence' => $to === One::COMPLETED,
            ], StagesOfAnOpportunity::from($one->stage)),
            'withheld' => $this->isWithheld($reader, $company), 'may' => ['prepare' => $may(Permissions::STRATEGY_PREPARE), 'see_money' => $may(Permissions::STRATEGY_VIEW_FINANCE), 'approve' => $may(Permissions::STRATEGY_APPROVE)],
        ];
    }

    /** What came in against what was agreed, and what was concluded. */
    public function followUp(One $one, LegalEntity $company, User $reader): array
    {
        $agreed = FollowUp::agreed($one);
        $isShown = $agreed === null || $this->score->mayRead($reader, (int) $company->id, $agreed->needs);
        $read = ! $isShown || $agreed === null ? collect() : $one->readings()->where('round', $one->round)->with('readBy')->get()->keyBy(static fn (StrategyOpportunityReading $its): string => $its->measure.'|'.$its->days_to->toDateString());

        return [
            'withheld' => ! $isShown, 'is_followed' => in_array($one->stage, FollowUp::FOLLOWED, true), 'paper_version' => ! $isShown || $agreed === null ? null : ['paper_id' => (int) $agreed->strategy_paper_id, 'version' => (int) $agreed->version],
            'measures' => ! $isShown ? [] : array_map(static fn (array $measure): array => [
                'key' => $measure['key'], 'name' => $measure['name'], 'metric' => $measure['metric'] ?? null, 'is_counted_by_hand' => ($measure['metric'] ?? null) === null, 'currency' => $measure['currency'] ?? null, 'over_days' => (int) $measure['over_days'], 'is_better' => $measure['is_better'],
                'baseline' => ['value' => $measure['baseline']['value'], 'days' => $measure['baseline']['days'], 'why_none' => $measure['baseline']['why'] === null ? null : Said::fromKept($measure['baseline']['why'])],
                'checkpoints' => array_map(static function (array $point) use ($read, $measure): array {
                    $its = $read->get($measure['key'].'|'.$point['on']);

                    return [...$point, 'reading' => $its === null ? null : self::reading($its)];
                }, $measure['checkpoints']),
            ], $agreed?->content['measures'] ?? []),
            'reviews' => $one->reviews()->with('writtenBy')->orderByDesc('id')->get()->map(self::review(...))->all(),
            'ways' => array_map(static fn (string $way): array => Words::coded('ways', $way), FollowUp::WAYS),
        ];
    }

    /** @return array<string, mixed> one of a list of papers */
    public function paperRow(StrategyPaper $paper, LegalEntity $company, User $reader): array
    {
        $newest = $paper->versions()->orderByDesc('version')->first();
        $opportunity = $paper->opportunity;

        return [
            'id' => (int) $paper->id, 'name' => $paper->name, 'round' => $paper->round, 'version' => $newest === null ? null : (int) $newest->version, 'written_on' => $newest?->created_at->toIso8601String(), 'by' => $newest?->madeBy?->name,
            'verdict' => $newest === null ? null : $this->outcome($newest, $company, $reader), 'gaps' => $newest === null ? null : $this->gaps($newest, $company, $reader), 'review' => $newest === null ? null : self::reviewed($newest, $paper),
            'needed' => $newest?->figures['needed'] ?? null, 'opportunity' => $opportunity === null ? null : ['id' => (int) $opportunity->id, 'title' => $opportunity->titled['en'], 'title_ar' => $opportunity->titled['ar'], 'stage' => Words::coded('stages', $opportunity->stage)],
            'link' => ChancePages::paper($paper), 'out_of_date' => $opportunity === null ? null : self::outOfDate($opportunity, $newest),
        ];
    }

    /** Whom it is about was joined with another since it was written, and nobody has written it again. Why is told where that party is. */
    private static function outOfDate(One $one, ?StrategyPaperVersion $version): ?Said
    {
        return StagesOfAnOpportunity::isOfBefore($one, $version) ? Said::of('strategy_chances.paper_is_of_before') : null;
    }

    /** @return array<string, mixed> one version, to the letter */
    public function version(StrategyPaperVersion $version, LegalEntity $company, User $reader, ?StrategyPaper $paper = null): array
    {
        $isShown = fn (array $its): bool => $this->score->mayRead($reader, (int) $company->id, $its['needs']);
        $content = $version->content;
        $people = User::query()->whereKey(array_filter([$content['responsible_id'] ?? null, ...array_column($content['roadmap'] ?? [], 'person_id')]))->pluck('name', 'id');

        return [
            'id' => $version->exists ? (int) $version->id : null, 'version' => $version->exists ? (int) $version->version : null, 'language' => $version->language, 'digest' => $version->digest, 'written_on' => $version->created_at?->toIso8601String(), 'by' => $version->madeBy?->name,
            'content' => $content, 'people' => $people->map(static fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all(),
            'figures' => $version->figures, 'criteria' => array_map(static fn (array $its): array => [...$its, 'label' => Words::of('measures', $its['measure'])], $version->verdict['criteria']),
            'gaps' => $this->gaps($version, $company, $reader), 'verdict' => $this->outcome($version, $company, $reader),
            'law' => $isShown(['needs' => [Permissions::LEGAL_VIEW]]) ? ['withheld' => false, ...array_diff_key($version->law ?? [], ['digest' => 1])] : ['withheld' => true],
            'evidence' => EvidenceAnswer::of($this->evidence->among($company, array_map(intval(...), $content['evidence_ids'] ?? []), $reader)),
            'engine_version' => $version->engine_version, 'about' => Said::of('strategy_chances.about_paper'), 'review' => $version->exists && $paper !== null ? self::reviewed($version, $paper) : null,
        ];
    }

    /**
     * What a paper lacks, as far as this reader may be told. That something may be left out follows from their rights.
     *
     * @return array{rows: list<array{key: string, said: Said}>, withheld: bool}
     */
    private function gaps(StrategyPaperVersion $version, LegalEntity $company, User $reader): array
    {
        return [
            'rows' => array_values(array_map(static fn (array $its): array => ['key' => $its['key'], 'said' => Said::fromKept($its['said'])], array_filter($version->gaps, fn (array $its): bool => $this->score->mayRead($reader, (int) $company->id, $its['needs'])))),
            'withheld' => ! $this->score->mayRead($reader, (int) $company->id, [Permissions::LEGAL_VIEW]),
        ];
    }

    /**
     * What a paper comes to. Whoever may not read the law is told what follows without it, and where nothing else
     * speaks against it, that they see no outcome, whether the law allows it, forbids it or was never looked at.
     * A paper whose last day is over comes to nothing any more.
     *
     * @return array<string, mixed>
     */
    private function outcome(StrategyPaperVersion $version, LegalEntity $company, User $reader): array
    {
        $gaps = $this->gaps($version, $company, $reader);

        if (WhatAPaperShows::isOver($version, $this->clock->today($company)->toDateString())) {
            return [...Words::coded('verdicts', WhatAPaperShows::OUT_OF_DATE), 'because' => [Said::of('strategy_chances.against.out_of_date', ['on' => $version->content['until']])], 'withheld' => $gaps['withheld']];
        }

        $because = array_values(array_filter($gaps['withheld'] ? $version->verdict['but_for_the_law'] ?? $version->verdict['because'] : $version->verdict['because'], fn (array $its): bool => $this->score->mayRead($reader, (int) $company->id, $its['needs'])));
        $speaksAgainst = array_filter($because, static fn (array $its): bool => ! str_starts_with($its['said']['key'], 'strategy_chances.for.') && ! str_starts_with($its['said']['key'], 'strategy_chances.beside.'));
        $state = match (true) {
            ! $gaps['withheld'] => $version->verdict['state'],
            $gaps['rows'] !== [] => WhatAPaperShows::OPEN,
            $speaksAgainst !== [] => WhatAPaperShows::NO_GO,
            default => null,
        };

        return $state === null
            ? [...Words::coded('verdicts', WhatAPaperShows::OPEN), 'because' => [Said::of('strategy_chances.against.law_not_shown')], 'withheld' => true]
            : [...Words::coded('verdicts', $state), 'because' => array_map(static fn (array $its): Said => Said::fromKept($its['said']), $because), 'withheld' => $gaps['withheld']];
    }

    /** @return array{value: string, label: Said} whether anybody said yes to this very version */
    public static function reviewed(StrategyPaperVersion $version, StrategyPaper $paper): array
    {
        $step = Move::query()->whateverItNeeds()->where('legal_entity_id', $version->legal_entity_id)->where('paper_version_id', $version->id)->whereIn('state', [Move::WAITING, Move::APPROVED])->orderByDesc('id')->value('state');

        return Words::coded('file.reviewed', match (true) {
            $step === Move::APPROVED => 'approved',
            $step === Move::WAITING => 'waiting',
            (int) $version->version < (int) $paper->newest_version => 'older',
            default => 'draft',
        });
    }

    /** @return array<string, mixed> what each question of a look came to, as far as its reader may be told */
    public function look(StrategyOpportunityLook $look, LegalEntity $company, User $reader): array
    {
        return [
            'id' => (int) $look->id, 'state' => Words::coded('looks', $look->state), 'started_at' => $look->started_at->toIso8601String(), 'done_at' => $look->done_at?->toIso8601String(), 'by' => $look->asked_by === null ? null : User::query()->withTrashed()->find($look->asked_by)?->name,
            'questions' => array_map(function (array $check) use ($company, $reader): array {
                $label = __('strategy_chances.questions.'.$check['question']) === 'strategy_chances.questions.'.$check['question'] ? 'other' : $check['question'];
                $of = ['question' => ['value' => $check['question'], 'label' => Words::of('questions', $label)]];

                // The state of a question about figures somebody may not see would tell them of the figures.
                return $this->score->mayRead($reader, (int) $company->id, $check['needs'])
                    ? [...$of, 'answer' => Words::coded('answers', $check['state']), 'why' => $check['why'] === null ? null : Said::fromKept($check['why']), 'until' => $check['until'], 'came' => in_array($check['state'], Answer::ANSWERED, true) ? $check['came'] : null]
                    : [...$of, 'answer' => Words::coded('answers', 'withheld'), 'why' => Said::of('strategy_chances.looked.withheld'), 'until' => null, 'came' => null];
            }, $look->checks),
        ];
    }

    /** @return array<string, mixed> */
    public static function review(StrategyOpportunityReview $one): array
    {
        return [
            'id' => (int) $one->id, 'round' => $one->round, 'kind' => Words::coded('reviews', $one->kind), 'on' => $one->on_day->toDateString(), 'stood' => array_map(static fn (array $its): array => [...$its, 'state' => Words::coded('readings', $its['state'])], $one->stood),
            'reasons' => $one->reasons, 'chosen' => $one->chosen === null ? null : Words::coded('ways', $one->chosen), 'outcome' => $one->outcome === null ? null : Words::coded('outcomes', $one->outcome), 'lesson' => $one->lesson, 'language' => $one->language,
            'next_review_on' => $one->next_review_on?->toDateString(), 'by' => $one->writtenBy?->name,
        ];
    }

    /** @return array<string, mixed> */
    public static function reading(StrategyOpportunityReading $one): array
    {
        return [
            'id' => (int) $one->id, 'state' => Words::coded('readings', $one->state), 'value' => $one->actual['value'], 'currency' => $one->actual['currency'], 'why_none' => ($one->actual['why'] ?? null) === null ? null : Said::fromKept($one->actual['why']),
            'variance' => $one->variance, 'days' => [$one->days_from->toDateString(), $one->days_to->toDateString()], 'note' => $one->note, 'by' => $one->readBy?->name, 'read_at' => $one->read_at->toIso8601String(),
        ];
    }

    /** Whoever holds less than all of it may miss some, whether there are any or not. */
    public function isWithheld(User $reader, LegalEntity $company): bool
    {
        return $this->told->seesOnlyAPart($reader, (int) $company->id);
    }

    /** @return array<string, mixed> */
    private function says(string $field, ?array $its, LegalEntity $company, User $reader): array
    {
        $of = ['field' => $field, 'label' => Words::of('fields', $field)];
        $needs = in_array($field, ChanceDesk::OF_MONEY, true) ? [Permissions::STRATEGY_VIEW_FINANCE] : [];

        // Before anything else: whether somebody said something about money is about money.
        if (! $this->score->mayRead($reader, (int) $company->id, [...$needs, ...$its['needs'] ?? []])) {
            return [...$of, 'state' => 'withheld', 'why' => Said::of('strategy_chances.missing.not_shown')];
        }

        if ($its === null) {
            return [...$of, 'state' => 'nobody_said', 'why' => Said::of('strategy_chances.missing.nobody_said')];
        }

        $by = $its['by'] ?? null;

        return [
            ...$of, 'state' => $its['state'], 'why' => null, ...array_diff_key($its, ['needs' => 1, 'by' => 1, 'state' => 1, 'level' => 1, 'basis' => 1]),
            ...(isset($its['level']) ? ['level' => Words::coded('levels', $its['level'])] : []), 'basis' => isset($its['basis']) ? Words::coded('basis', $its['basis']) : null, 'by' => $by === null ? null : User::query()->withTrashed()->find($by)?->name,
        ];
    }

    /** @return array<string, mixed> */
    private function asked(Move $move, One $one, User $reader): array
    {
        $approval = $move->approval;

        return [
            ...self::move($move), 'digest' => $move->digest, 'title' => $move->asked['title'] ?? $one->titled['en'], 'paper' => $move->paperVersion === null ? null : ['id' => (int) $move->paperVersion->strategy_paper_id, 'version' => (int) $move->paperVersion->version, 'digest' => $move->paperVersion->digest],
            'assumptions' => $move->asked['assumptions'] ?? [], 'may_answer' => $approval !== null && $this->gate->mayAnswer($reader, $approval), 'may_take_back' => $approval !== null && (int) $approval->requested_by === (int) $reader->id,
        ];
    }

    /** @return array<string, mixed> */
    private static function sign(StrategyOpportunitySign $one, bool $mayReadCustomers): array
    {
        $largest = $mayReadCustomers ? $one->figures[StrategyOpportunitySign::LARGEST_CUSTOMER]['name'] ?? null : null;
        $told = static fn (string $locale): string => $one->told[$locale].($largest === null ? '' : ' '.Said::of('strategy_chances.largest_customer', ['name' => $largest])->in($locale));

        // Another part of the platform wrote it, with its days as a file has them.
        $method = static fn (string $locale): ?string => isset($one->method[$locale]) ? Said::daysInWords($one->method[$locale], $locale) : null;

        return [
            'id' => (int) $one->id, 'round' => $one->round, 'title' => $one->titled['en'], 'title_ar' => $one->titled['ar'], 'body' => $told('en'), 'body_ar' => $told('ar'), 'method' => $method('en'), 'method_ar' => $method('ar'),
            'strength' => Words::coded('strengths', $one->strength), 'is_material' => $one->is_material, 'days' => $one->days_from === null ? null : [$one->days_from->toDateString(), $one->days_to->toDateString()], 'data_as_of' => $one->data_as_of?->toIso8601String(),
            'limitations' => $one->limitations, 'link' => $one->link, 'seen_on' => $one->seen_on->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    private static function move(Move $one): array
    {
        return [
            'id' => (int) $one->id, 'round' => $one->round, 'kind' => Words::coded('moves', $one->kind), 'from' => $one->from_stage === null ? null : Words::coded('stages', $one->from_stage), 'to' => Words::coded('stages', $one->to_stage), 'state' => Words::coded('move_states', $one->state),
            'said' => $one->said === null ? null : Said::fromKept($one->said), 'because' => $one->because, 'sign_id' => $one->sign?->id, 'person' => self::person($one->person), 'due_on' => $one->due_on?->toDateString(),
            'budget' => $one->budget === null ? null : ['amount' => $one->budget, 'currency' => $one->currency], 'is_outside' => $one->is_outside, 'evidence_id' => $one->evidence_id, 'approval_id' => $one->approval_id,
            'by' => $one->madeBy?->name, 'at' => $one->created_at->toIso8601String(), 'answered_by' => $one->decidedBy?->name, 'answered_at' => $one->decided_at?->toIso8601String(),
        ];
    }

    /** @return array{id: int, name: string}|null */
    private static function person(?User $one): ?array
    {
        return $one === null ? null : ['id' => (int) $one->id, 'name' => $one->name];
    }
}
