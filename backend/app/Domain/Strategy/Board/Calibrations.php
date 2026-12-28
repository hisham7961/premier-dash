<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Contracts\CountsWhatCame;
use App\Domain\Strategy\Said;
use App\Models\StrategyBoardSession;
use App\Models\StrategyCalibration;
use App\Models\StrategyRecommendationMark;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What people thought of the recommendations of one kind, and what follows once somebody agreed: they are
 * told as one step less sure. It changes no score, no fact and no question, and it reaches no other company.
 */
final readonly class Calibrations
{
    /** Fewer marks than this say nothing about a kind. */
    public const LEAST_MARKS = 5;

    /** So many of a hundred marked as wrong or beside the point. */
    public const LEAST_WRONG = 50;

    private const AGAINST = ['wrong', 'irrelevant'];

    public function __construct(private AuditLogger $audit) {}

    /** @return array{0: StrategyRecommendationMark|null, 1: list<string>} */
    public function mark(StrategyBoardSession $session, string $mark, ?string $because, User $by): array
    {
        return DB::transaction(function () use ($session, $mark, $because, $by): array {
            $held = StrategyBoardSession::query()->whateverItNeeds()->lockForUpdate()->findOrFail($session->id);

            if ($held->state !== StrategyBoardSession::HEARD) {
                return [null, ['the_board_was_not_heard']];
            }

            $its = StrategyRecommendationMark::query()->whateverItNeeds()->where('session_id', $held->id)->where('by_id', $by->id)->whereNull('taken_back_at')->first();

            if ($its !== null && $its->mark === $mark && $its->because === $because) {
                return [$its, []];
            }

            $its?->forceFill(['taken_back_at' => now()])->save();
            $row = StrategyRecommendationMark::query()->create([
                'legal_entity_id' => $held->legal_entity_id, 'session_id' => $held->id, 'kind' => $held->decision()->whateverItNeeds()->value('kind'), 'mark' => $mark, 'because' => $because, 'by_id' => $by->id, 'needs' => $held->needs ?? [],
            ]);
            $this->audit->log('strategy.board.marked', $held, ['mark' => ['from' => $its?->mark, 'to' => $mark]], [], actor: $by);
            $this->look((int) $held->legal_entity_id, $row->kind);

            return [$row, []];
        });
    }

    public function takeBack(StrategyBoardSession $session, User $by): bool
    {
        return DB::transaction(function () use ($session, $by): bool {
            $its = StrategyRecommendationMark::query()->whateverItNeeds()->lockForUpdate()->where('session_id', $session->id)->where('by_id', $by->id)->whereNull('taken_back_at')->first();

            if ($its === null) {
                return false;
            }

            $its->forceFill(['taken_back_at' => now()])->save();
            $this->audit->log('strategy.board.marked', $session, ['mark' => ['from' => $its->mark, 'to' => null]], [], actor: $by);
            $this->look((int) $its->legal_entity_id, $its->kind);

            return true;
        });
    }

    /** Counted anew from the marks that stand, so one that was taken back counts no more from that moment. */
    public function isLessSure(int $company, string $kind): bool
    {
        return StrategyCalibration::query()->whateverItNeeds()->where('legal_entity_id', $company)->where('kind', $kind)->where('state', StrategyCalibration::IN_FORCE)->exists()
            && self::isOften(self::counts($company, $kind));
    }

    /** @return list<string> */
    public function decide(StrategyCalibration $calibration, bool $isTaken, string $note, User $by): array
    {
        return DB::transaction(function () use ($calibration, $isTaken, $note, $by): array {
            $held = StrategyCalibration::query()->whateverItNeeds()->lockForUpdate()->findOrFail($calibration->id);

            // One in force may be taken out of force; one that was dismissed is not brought back.
            if ($held->state !== StrategyCalibration::SUGGESTED && ! ($held->state === StrategyCalibration::IN_FORCE && ! $isTaken)) {
                return ['not_in_this_state'];
            }

            if ($isTaken && ! self::isOften(self::counts((int) $held->legal_entity_id, $held->kind))) {
                return ['marks_do_not_say_so_any_more'];
            }

            $before = $held->state;
            $held->forceFill([
                'state' => $isTaken ? StrategyCalibration::IN_FORCE : ($before === StrategyCalibration::IN_FORCE ? StrategyCalibration::ENDED : StrategyCalibration::DISMISSED),
                'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $note, 'ended_at' => $isTaken ? null : now(),
            ])->save();
            $this->audit->log('strategy.board.calibrated', $held, ['state' => ['from' => $before, 'to' => $held->state]], ['kind' => $held->kind], actor: $by);
            $calibration->setRawAttributes($held->getAttributes(), true);

            return [];
        });
    }

    /**
     * The marks that stand. One of somebody who may not see the center of this company any more counts no more.
     *
     * @return Collection<int, StrategyRecommendationMark>
     */
    private static function standing(int $company, string $kind): Collection
    {
        return StrategyRecommendationMark::query()->whateverItNeeds()->with(['by.role.permissions', 'by.permissionOverrides'])->where('legal_entity_id', $company)->where('kind', $kind)->whereNull('taken_back_at')->orderBy('id')->get()
            ->filter(static fn (StrategyRecommendationMark $one): bool => $one->by->is_active && CompanyAuthority::holdsForEntity($one->by, Permissions::STRATEGY_VIEW, $company))->values();
    }

    /** @return array<string, int> by mark */
    public static function counts(int $company, string $kind): array
    {
        if (self::isOfAFigure($kind)) {
            $its = app(CountsWhatCame::class)->of($company, $kind);

            return ['wrong' => count($its['outside']), 'useful' => count($its['inside'])] + array_fill_keys(StrategyRecommendationMark::MARKS, 0);
        }

        $rows = self::standing($company, $kind);

        return array_map(static fn (string $mark): int => $rows->where('mark', $mark)->count(), array_combine(StrategyRecommendationMark::MARKS, StrategyRecommendationMark::MARKS));
    }

    /** @param  array<string, int>  $counts */
    private static function isOften(array $counts): bool
    {
        $all = array_sum($counts);

        return $all >= self::LEAST_MARKS && array_sum(array_intersect_key($counts, array_flip(self::AGAINST))) * 100 >= self::LEAST_WRONG * $all;
    }

    /** The kind of a forecast or of a model, `forecast:orders`, and not of a recommendation of the board. */
    private static function isOfAFigure(string $kind): bool
    {
        return str_contains($kind, ':');
    }

    public static function called(string $kind): Said
    {
        return self::isOfAFigure($kind) ? app(CountsWhatCame::class)->called($kind) : Said::of('strategy_board.kinds.'.$kind);
    }

    /**
     * More came of a forecast or a model. Whether it missed so often that it is told as less sure is put to a person here,
     * as it is with recommendations.
     *
     * @param  list<string>  $needs  the rights its figure rests on
     */
    public function lookAt(int $company, string $kind, array $needs): void
    {
        DB::transaction(fn () => $this->look($company, $kind, $needs));
    }

    /** @param  list<string>  $needs */
    private function look(int $company, string $kind, array $needs = []): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["strategy-calibration-{$company}-{$kind}"]);
        $counts = self::counts($company, $kind);
        $live = StrategyCalibration::query()->whateverItNeeds()->where('legal_entity_id', $company)->where('kind', $kind)->whereIn('state', [StrategyCalibration::SUGGESTED, StrategyCalibration::IN_FORCE])->first();

        if (! self::isOften($counts)) {
            $live?->forceFill(['state' => StrategyCalibration::ENDED, 'ended_at' => now(), 'counts' => $counts])->save();

            return;
        }

        $ids = self::isOfAFigure($kind) ? array_merge(...array_values(app(CountsWhatCame::class)->of($company, $kind))) : self::standing($company, $kind)->modelKeys();

        if ($live !== null) {
            $live->forceFill(['counts' => $counts, 'mark_ids' => $ids])->save();

            return;
        }

        // Turned down on these marks, it is suggested again only on more of them.
        $turnedDown = StrategyCalibration::query()->whateverItNeeds()->where('legal_entity_id', $company)->where('kind', $kind)->where('state', StrategyCalibration::DISMISSED)->orderByDesc('id')->first();

        if ($turnedDown === null || count(array_diff($ids, $turnedDown->mark_ids)) >= self::LEAST_MARKS) {
            StrategyCalibration::query()->create(['legal_entity_id' => $company, 'kind' => $kind, 'state' => StrategyCalibration::SUGGESTED, 'counts' => $counts, 'mark_ids' => $ids, 'needs' => $needs]);
        }
    }
}
