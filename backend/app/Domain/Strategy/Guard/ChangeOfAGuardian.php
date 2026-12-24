<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Approval\ApprovedRecord;
use App\Domain\Strategy\Approval\HearsItIsNotAskedAnyMore;
use App\Domain\Strategy\Approval\WhatIsApproved;
use App\Models\Approval;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardianProposal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * What a guardian finds is changed by a request and its approval, and by nothing else.
 *
 * A limit that is raised quietly is an alarm that is turned off quietly. The same holds for what the center
 * learned: it may suggest another limit, and that waits until a person asks for it and it is approved.
 */
final readonly class ChangeOfAGuardian implements ApprovedRecord, HearsItIsNotAskedAnyMore
{
    public const TABLE = 'strategy_guardian_proposals';

    public function __construct(private Questions $questions, private ApprovalGate $gate) {}

    /**
     * @param  array<string, mixed>  $settings  of `Watching::SET_BY_TWO`, those that are to change
     * @param  StrategyGuardianProposal|null  $suggested  what the center suggested, where that is what is asked for
     * @return array{0: StrategyGuardianProposal|null, 1: list<string>}
     */
    public function propose(StrategyGuardian $guardian, array $settings, string $because, User $by, ?StrategyGuardianProposal $suggested = null): array
    {
        $now = Watching::settings($guardian);

        if ($suggested !== null) {
            if ($suggested->state !== StrategyGuardianProposal::SUGGESTED || $suggested->instead_of !== $guardian->version) {
                return [null, ['suggestion_is_gone']];
            }

            $settings = $suggested->settings;
        }

        $problems = $this->whyNot($guardian, $settings, $by);
        $changes = $problems === [] ? self::whatChanges($now, $settings) : [];

        if ($problems === [] && $changes === []) {
            $problems = ['nothing_changes'];
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        DB::beginTransaction();

        try {
            StrategyGuardian::query()->whereKey($guardian->id)->lockForUpdate()->firstOrFail();
            $this->letGoOfWhatWaits($guardian, $by, $suggested);
            $proposal = $suggested ?? new StrategyGuardianProposal(['legal_entity_id' => $guardian->legal_entity_id, 'guardian_id' => $guardian->id]);
            $proposal->forceFill([
                'instead_of' => $guardian->version, 'settings' => $settings, 'changes' => $changes, 'because' => $because,
                'title' => (string) __('strategy_guard.guardians.'.$guardian->guardian.'.name'),
                'state' => StrategyGuardianProposal::PROPOSED, 'proposed_by' => $by->id,
            ])->save();
            $proposal->refresh();
            [$request, $problems] = $this->gate->request(
                ApprovalOperation::STRATEGY_GUARDIAN_CHANGE, $by, $this->whatIsApproved($proposal)->payload(),
                legalEntityId: (int) $guardian->legal_entity_id, subjectType: self::TABLE, subjectId: (int) $proposal->id,
                subjectVersion: (string) ($guardian->version + 1), note: $because,
            );

            if ($request === null) {
                DB::rollBack();

                return [null, $problems];
            }

            $proposal->forceFill(['approval_id' => $request->id])->save();
            DB::commit();

            return [$proposal, []];
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }
    }

    public function find(Approval $request, bool $lock = false): ?Model
    {
        return StrategyGuardianProposal::query()->when($lock, static fn ($proposals) => $proposals->lockForUpdate())->find($request->subject_id);
    }

    public function whatIsApproved(Model $record): WhatIsApproved
    {
        return new WhatIsApproved(
            title: $record->title,
            version: $record->instead_of + 1,
            contentDigest: hash('sha256', json_encode([$record->guardian_id, $record->instead_of, $record->settings, $record->because, $record->state], JSON_THROW_ON_ERROR)),
            assumptions: array_map(self::inWords(...), $record->changes),
        );
    }

    public function preparers(Model $record): array
    {
        return [(int) $record->proposed_by];
    }

    public function objections(Model $record, User $by): array
    {
        return (int) StrategyGuardian::query()->whereKey($record->guardian_id)->value('version') === $record->instead_of ? [] : ['guardian_was_changed_since'];
    }

    public function decided(Model $record, Approval $decided, User $by): void
    {
        if ($decided->status !== Approval::APPROVED) {
            $record->forceFill(['state' => StrategyGuardianProposal::REFUSED])->save();

            return;
        }

        $guardian = StrategyGuardian::query()->lockForUpdate()->findOrFail($record->guardian_id);
        $guardian->forceFill([...$record->settings, 'version' => $guardian->version + 1, 'struggles' => []])->save();
        GuardianDesk::keepVersion($guardian, $record->changes, (string) $record->because, (int) $record->proposed_by, (int) $decided->id);
        $record->forceFill(['state' => StrategyGuardianProposal::ADOPTED])->save();
    }

    public function notAskedAnyMore(Model $record, Approval $request, ?User $by): void
    {
        $record->forceFill(['state' => StrategyGuardianProposal::WITHDRAWN])->save();
    }

    private function letGoOfWhatWaits(StrategyGuardian $guardian, User $by, ?StrategyGuardianProposal $but): void
    {
        $waits = StrategyGuardianProposal::query()->where('guardian_id', $guardian->id)->whereIn('state', [StrategyGuardianProposal::SUGGESTED, StrategyGuardianProposal::PROPOSED])
            ->when($but !== null, static fn ($all) => $all->whereKeyNot($but->id))->lockForUpdate()->get();

        foreach ($waits as $one) {
            if ($one->approval_id !== null) {
                $this->gate->supersede((int) $one->approval_id, $by);
            }

            $one->refresh()->forceFill(['state' => StrategyGuardianProposal::WITHDRAWN])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return list<string>
     */
    private function whyNot(StrategyGuardian $guardian, array $settings, User $by): array
    {
        $its = $this->questions->of($guardian->guardian);
        $limits = $settings['limits'] ?? [];
        $strange = array_diff_key($limits, $its) !== [];

        foreach ($strange ? [] : $limits as $question => $of) {
            $usual = $this->questions->usual($question);
            $strange = $strange || array_diff_key($of, $usual) !== [];

            foreach ($strange ? [] : $of as $name => $limit) {
                // From a tenth of what is usual to ten times that: beyond it a question never speaks, or always.
                if (bccomp($limit, bcdiv($usual[$name], '10', 4), 4) < 0 || bccomp($limit, bcmul($usual[$name], '10', 4), 4) > 0) {
                    return ['limit_out_of_range'];
                }
            }
        }

        return array_values(array_filter([
            CompanyAuthority::holdsForEntity($by, Permissions::STRATEGY_ADMINISTER, (int) $guardian->legal_entity_id) ? null : 'not_permitted',
            array_diff_key($settings, array_flip(Watching::SET_BY_TWO)) === [] ? null : 'set_without_an_approval',
            $strange ? 'no_such_limit' : null,
            array_diff($settings['left_out'] ?? [], array_keys($its)) === [] ? null : 'no_such_question',
            array_diff(array_keys($its), $settings['left_out'] ?? []) === [] ? 'nothing_is_asked_then' : null,
        ]));
    }

    /**
     * @param  array<string, mixed>  $now
     * @param  array<string, mixed>  $settings
     * @return list<array{setting: string, was: mixed, now: mixed}>
     */
    public static function whatChanges(array $now, array $settings): array
    {
        $changes = [];

        foreach ($settings as $name => $value) {
            if ($value !== $now[$name] && ! ($value === [] && $now[$name] === [])) {
                $changes[] = ['setting' => $name, 'was' => $now[$name], 'now' => $value];
            }
        }

        return $changes;
    }

    /** @param  array{setting: string, was: mixed, now: mixed}  $change */
    public static function inWords(array $change, ?string $locale = null): string
    {
        $say = static function (mixed $value) use ($change, $locale): string {
            if (! is_array($value)) {
                return match ($change['setting']) {
                    'sensitivity', 'cadence' => (string) __('strategy_guard.'.$change['setting'].'.'.$value, [], $locale),
                    'tells_from' => (string) __('strategy_guard.severity.'.$value, [], $locale),
                    'weekday' => CarbonImmutable::parse('2026-07-05')->addDays((int) $value)->locale($locale ?? app()->getLocale())->dayName,
                    default => is_bool($value) ? (string) __('strategy_guard.settings.'.($value ? 'yes' : 'no'), [], $locale) : (string) $value,
                };
            }

            if ($change['setting'] === 'told_to') {
                return $value === [] ? (string) __('strategy_guard.settings.as_usual', [], $locale)
                    : User::query()->withTrashed()->whereKey($value)->orderBy('name')->pluck('name')->implode($locale === 'ar' ? '، ' : ', ');
            }

            $lines = [];

            foreach ($value as $question => $of) {
                $lines[] = is_array($of)
                    ? __('strategy_guard.questions.'.$question.'.name', [], $locale).': '.implode(', ', array_map(static fn (string $name, string $limit): string => __('strategy_guard.limits.'.$name, [], $locale).' '.$limit, array_keys($of), $of))
                    : (string) __('strategy_guard.questions.'.$of.'.name', [], $locale);
            }

            return $lines === [] ? (string) __('strategy_guard.settings.as_usual', [], $locale) : implode('; ', $lines);
        };

        return (string) __('strategy_guard.settings.changed', ['setting' => __('strategy_guard.settings.'.$change['setting'], [], $locale), 'was' => $say($change['was']), 'now' => $say($change['now'])], $locale);
    }
}
