<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyCapitalOption;
use App\Models\StrategyCapitalTie;
use App\Models\StrategyEvidence;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a company would use capital for: written down, asked for, taken back, and what became of it.
 *
 * Asking lays it beside the others of the group. Nothing is reserved, moved or paid by any of it.
 */
final readonly class OptionDesk
{
    /** What an option is, beside how it stands. A change of any of it makes the comparisons that held it say so. */
    private const CONTENT = ['title', 'act', 'subject', 'country', 'activity', 'because', 'starts_on', 'amount', 'amount_low', 'amount_high', 'currency', 'amount_basis', 'amount_source', 'plan'];

    /** From where to where a person may take it. */
    private const MOVES = [
        StrategyCapitalOption::ASKED => [StrategyCapitalOption::DRAFT, StrategyCapitalOption::WITHDRAWN, StrategyCapitalOption::TURNED_DOWN],
        StrategyCapitalOption::WITHDRAWN => [StrategyCapitalOption::DRAFT, StrategyCapitalOption::ASKED],
        StrategyCapitalOption::WENT_AHEAD => [StrategyCapitalOption::ASKED],
        StrategyCapitalOption::TURNED_DOWN => [StrategyCapitalOption::ASKED],
    ];

    public function __construct(private EvidenceDesk $evidence, private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $said  as the request checked it
     * @param  string|null  $requestKey  the same request sent twice writes one
     * @return array{0: StrategyCapitalOption|null, 1: list<string>}
     */
    public function write(Knowledge $who, array $said, User $by, ?string $requestKey = null): array
    {
        $evidence = $this->evidenceOf($who, $said['evidence_ids'] ?? [], $by);

        if ($evidence === null) {
            return [null, ['unknown_evidence']];
        }

        return DB::transaction(function () use ($who, $said, $by, $requestKey, $evidence): array {
            $content = self::content($said);
            $its = [...$content, 'language' => $said['language'], 'digest' => self::digest($content), 'profile_version_id' => $who->versionId, 'needs' => [Permissions::STRATEGY_VIEW_FINANCE]];
            $of = ['legal_entity_id' => $who->company->id, 'created_by' => $by->id, 'request_key' => $requestKey];
            $option = $requestKey === null
                ? StrategyCapitalOption::query()->create([...$of, ...$its])
                : StrategyCapitalOption::query()->createOrFirst($of, $its);

            if ($option->wasRecentlyCreated) {
                $evidence->each(fn ($one) => $this->evidence->attach($option, $one, EvidenceKind::SUPPORTS));
                $this->audit->log('strategy.capital_option.written', $option, actor: $by);
            }

            return [$option->refresh(), []];
        });
    }

    /**
     * @param  array<string, mixed>  $said
     * @return list<string>
     */
    public function change(Knowledge $who, StrategyCapitalOption $option, array $said, int $version, User $by): array
    {
        $evidence = $this->evidenceOf($who, $said['evidence_ids'] ?? [], $by);

        if ($evidence === null) {
            return ['unknown_evidence'];
        }

        return DB::transaction(function () use ($who, $option, $said, $version, $by, $evidence): array {
            $held = StrategyCapitalOption::query()->lockForUpdate()->findOrFail($option->id);
            $content = self::content($said);
            $digest = self::digest($content);

            if ($held->version !== $version) {
                return ['changed_meanwhile'];
            }

            if (! in_array($held->state, StrategyCapitalOption::OPEN, true)) {
                return ['is_over'];
            }

            $evidence->each(fn ($one) => $this->evidence->attach($held, $one, EvidenceKind::SUPPORTS));

            if ($digest === $held->digest) {
                return $evidence->isEmpty() ? ['nothing_changes'] : [];
            }

            if ($held->state === StrategyCapitalOption::ASKED && ! self::saysWhatItTakes($content)) {
                return ['say_what_it_takes'];
            }

            $held->forceFill([...$content, 'language' => $said['language'], 'digest' => $digest, 'profile_version_id' => $who->versionId, 'version' => $version + 1, 'updated_by' => $by->id])->save();
            $this->audit->log('strategy.capital_option.changed', $held, context: ['version' => $held->version], actor: $by);

            return [];
        });
    }

    /** @return list<string> */
    public function move(StrategyCapitalOption $option, string $to, ?string $because, int $version, User $by): array
    {
        return DB::transaction(function () use ($option, $to, $because, $version, $by): array {
            $held = StrategyCapitalOption::query()->lockForUpdate()->findOrFail($option->id);

            return match (true) {
                // The same step asked for twice is taken once.
                $held->state === $to => [],
                $held->version !== $version => ['changed_meanwhile'],
                ! in_array($held->state, self::MOVES[$to] ?? [], true) => ['not_from_here'],
                $to === StrategyCapitalOption::ASKED && ! self::saysWhatItTakes($held->only(self::CONTENT)) => ['say_what_it_takes'],
                $to !== StrategyCapitalOption::ASKED && trim((string) $because) === '' => ['say_why'],
                default => $this->moved($held, $to, $because, $by),
            };
        });
    }

    /** @return list<string> what may be done from here */
    public static function next(StrategyCapitalOption $option): array
    {
        return array_keys(array_filter(self::MOVES, static fn (array $from): bool => in_array($option->state, $from, true)));
    }

    /**
     * What two options have to do with each other. Both are in reach of whoever says it.
     *
     * @return array{0: StrategyCapitalTie|null, 1: list<string>}
     */
    public function tie(StrategyCapitalOption $one, StrategyCapitalOption $other, string $kind, string $because, string $language, User $by): array
    {
        if ($one->is($other)) {
            return [null, ['two_options']];
        }

        return DB::transaction(function () use ($one, $other, $kind, $because, $language, $by): array {
            // Whoever ties the same two at once waits here, and then finds the tie.
            StrategyCapitalOption::query()->whereKey([$one->id, $other->id])->orderBy('id')->lockForUpdate()->get(['id']);
            $is = StrategyCapitalTie::query()->whereNull('ended_at')->where('kind', $kind)
                ->whereIn('option_id', [$one->id, $other->id])->whereIn('other_option_id', [$one->id, $other->id])->first();

            if ($is !== null) {
                return $kind === StrategyCapitalTie::DEPENDS_ON && (int) $is->option_id !== (int) $one->id ? [null, ['depends_the_other_way']] : [$is, []];
            }

            $tie = StrategyCapitalTie::query()->create(['option_id' => $one->id, 'other_option_id' => $other->id, 'kind' => $kind, 'because' => $because, 'language' => $language, 'created_by' => $by->id]);
            $this->logBoth($tie, [$one, $other], 'strategy.capital_tie.said', $by);

            return [$tie, []];
        });
    }

    /** @return list<string> */
    public function untie(StrategyCapitalTie $tie, string $because, User $by): array
    {
        return DB::transaction(function () use ($tie, $because, $by): array {
            $held = StrategyCapitalTie::query()->lockForUpdate()->findOrFail($tie->id);

            if ($held->ended_at === null) {
                $held->forceFill(['ended_at' => now(), 'ended_by' => $by->id, 'ended_because' => $because])->save();
                $this->logBoth($held, StrategyCapitalOption::query()->whereKey([$held->option_id, $held->other_option_id])->get()->all(), 'strategy.capital_tie.taken_back', $by);
            }

            return [];
        });
    }

    /** @return list<string> */
    private function moved(StrategyCapitalOption $held, string $to, ?string $because, User $by): array
    {
        $isAsked = $to === StrategyCapitalOption::ASKED;
        $held->forceFill([
            'state' => $to, 'state_because' => $isAsked ? null : trim((string) $because), 'version' => $held->version + 1, 'updated_by' => $by->id,
            ...($isAsked ? ['asked_by' => $by->id, 'asked_at' => now()] : []),
        ])->save();
        $this->audit->log('strategy.capital_option.'.$to, $held, context: ['version' => $held->version], actor: $by);

        return [];
    }

    /**
     * In the trail of each company, told to whoever holds both: whoever holds one need not know of the other.
     *
     * @param  list<StrategyCapitalOption>  $options
     */
    private function logBoth(StrategyCapitalTie $tie, array $options, string $action, User $by): void
    {
        $companies = array_values(array_unique(array_map(static fn (StrategyCapitalOption $one): int => (int) $one->legal_entity_id, $options)));

        foreach ($options as $option) {
            $this->audit->log($action, $option, context: ['legal_entity_ids' => $companies, 'tie' => (int) $tie->id, 'kind' => $tie->kind], actor: $by);
        }
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, StrategyEvidence>|null null where one is not there or not theirs to see
     */
    private function evidenceOf(Knowledge $who, array $ids, User $by): ?Collection
    {
        $rows = $ids === [] ? collect() : $this->evidence->among($who->company, $ids, $by)->rows;

        return count(array_unique($ids)) === $rows->count() ? $rows : null;
    }

    /** @param  array<string, mixed>  $content */
    private static function saysWhatItTakes(array $content): bool
    {
        return $content['plan'] !== null || $content['amount'] !== null;
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array<string, mixed>
     */
    private static function content(array $said): array
    {
        $its = array_replace(array_fill_keys(self::CONTENT, null), array_intersect_key($said, array_flip(self::CONTENT)));
        $its['country'] = $its['country'] === null ? null : strtoupper($its['country']);
        $its['currency'] = $its['currency'] === null ? null : strtoupper($its['currency']);

        foreach (['amount', 'amount_low', 'amount_high'] as $amount) {
            // 100 and 100.00 are one amount, and no change of it.
            $its[$amount] = $its[$amount] === null ? null : (string) BigDecimal::of($its[$amount])->toScale(6);
        }

        $its['starts_on'] = $its['starts_on'] === null ? null : $its['starts_on'].'-01';

        return $its;
    }

    /** @param  array<string, mixed>  $content */
    private static function digest(array $content): string
    {
        ksort($content);

        return hash('sha256', json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
