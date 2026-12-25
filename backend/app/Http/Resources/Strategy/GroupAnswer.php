<?php

declare(strict_types=1);

namespace App\Http\Resources\Strategy;

use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Intelligence\Feasibility\LaidCapital;
use App\Domain\Intelligence\Feasibility\ProjectCase;
use App\Domain\Intelligence\Feasibility\ProjectFigures;
use App\Domain\Strategy\Center\GroupInView;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Group\CapitalScore;
use App\Domain\Strategy\Group\Comparison;
use App\Domain\Strategy\Group\GroupDesk;
use App\Domain\Strategy\Group\OptionDesk;
use App\Domain\Strategy\Group\OptionInFigures;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyCapitalOption;
use App\Models\StrategyCapitalTie;
use App\Models\StrategyGroupView;
use App\Models\StrategyGroupViewVersion;
use App\Models\User;
use Illuminate\Support\Collection;

/** Several companies beside one another, in the shape the web and the phone read. */
final class GroupAnswer
{
    /** Who is in an answer about several, and who of those asked for is not and why. @return array<string, mixed> */
    public static function scope(GroupInView $group): array
    {
        return [
            'companies' => $group->companies->map(self::company(...))->values()->all(),
            'left_out' => array_map(static fn (array $one): array => [...self::company($one['company']), 'why' => $one['why'], 'said' => Said::of('strategy_group.left_out.'.$one['why'], ['company' => ['en' => $one['company']->displayName('en'), 'ar' => $one['company']->displayName('ar')]])], $group->leftOut),
            'said' => [Said::of('strategy_group.nothing_is_added'), Said::of('strategy_group.not_statutory')],
        ];
    }

    /** @return array{id: int, name: string, name_ar: string} */
    public static function company(LegalEntity $one): array
    {
        return ['id' => (int) $one->id, 'name' => $one->displayName('en'), 'name_ar' => $one->displayName('ar')];
    }

    /** @return array<string, mixed> */
    public static function option(StrategyCapitalOption $one, ?OptionInFigures $in = null): array
    {
        $in ??= OptionInFigures::of($one);

        return [
            'id' => (int) $one->id, 'company_id' => (int) $one->legal_entity_id, 'title' => $one->title, 'language' => $one->language, 'act' => $one->act, 'subject' => $one->subject,
            'country' => $one->country, 'activity' => $one->activity, 'activity_named' => self::activity($one->activity), 'state' => $one->state, 'version' => $one->version, 'begins_in' => $in->beginsIn($one),
            'need' => $in->need, 'need_at_worst' => $in->most, 'rests_on' => $in->restsOn($one), 'has_plan' => $one->plan !== null,
            'figures' => $in->figures === null ? null : self::figures($in->figures),
        ];
    }

    /**
     * An activity of the list by its two names, and one somebody wrote as it was written.
     *
     * @return array{name: string, name_ar: ?string}|null
     */
    private static function activity(?string $said): ?array
    {
        $known = $said === null ? null : ActivityRegistry::get($said);

        return $said === null ? null : ['name' => $known->label ?? $said, 'name_ar' => $known?->labelAr];
    }

    /** @return array<string, mixed> */
    public static function wholeOption(StrategyCapitalOption $one, User $reader, EvidenceDesk $evidence): array
    {
        $in = OptionInFigures::of($one);

        return [
            ...self::option($one, $in),
            'because' => $one->because, 'state_because' => $one->state_because, 'plan' => $one->plan, 'worked_out' => $in->figures,
            'stated' => $one->amount === null ? null : [
                'amount' => EvidenceAnswer::written($one->amount, $one->currency), 'low' => EvidenceAnswer::written($one->amount_low, $one->currency), 'high' => EvidenceAnswer::written($one->amount_high, $one->currency), 'currency' => $one->currency, 'basis' => $one->amount_basis, 'source' => $one->amount_source,
            ],
            'written_by' => $one->writer?->name, 'written_at' => $one->created_at->toIso8601String(), 'changed_at' => $one->updated_at->toIso8601String(), 'asked_at' => $one->asked_at?->toIso8601String(),
            'evidence' => EvidenceAnswer::of($evidence->of($one, $reader)), 'next' => OptionDesk::next($one),
            'may_be_written' => in_array($one->state, StrategyCapitalOption::OPEN, true),
        ];
    }

    /** @return array<string, mixed> */
    public static function tie(StrategyCapitalTie $one): array
    {
        return [
            'id' => (int) $one->id, 'option_id' => (int) $one->option_id, 'other_option_id' => (int) $one->other_option_id, 'kind' => $one->kind,
            'said' => Said::of('strategy_group.capital.ties.'.$one->kind), 'because' => $one->because, 'language' => $one->language,
        ];
    }

    /** @param  array<string, mixed>  $worked  of {@see Comparison::worked()} @return array<string, mixed> */
    public static function worked(array $worked, string $currency, ?string $available): array
    {
        $there = array_column(array_filter($worked['outside'], static fn (array $one): bool => $one['state'] === StrategyCapitalOption::WENT_AHEAD), 'id');

        return [
            'currency' => $currency, 'available' => $available, 'rates_on' => $worked['rates_on'], 'is_cut' => $worked['is_cut'],
            'criteria' => array_map(static fn (string $key): array => ['key' => $key, 'said' => Said::of('strategy_group.capital.score.parts.'.$key), 'how' => Said::of('strategy_group.capital.score.how.'.$key)], array_keys(CapitalScore::WEIGHTS)),
            'rows' => array_map(static fn (array $row): array => [
                'option' => self::option($row['option'], $row['in']), 'place' => $row['laid']->place, 'state' => $row['laid']->state, 'said' => self::whyItStands($row['laid'], $available !== null, $there),
                'because' => $row['laid']->because, 'need' => $row['laid']->need, 'left' => $row['laid']->left, 'left_at_worst' => $row['laid']->leftAtWorst,
                'score' => $row['score'], 'law' => $row['law'] instanceof Said ? ['state' => 'did_not_answer', 'said' => $row['law']] : $row['law'],
            ], $worked['rows']),
            'taken' => $worked['taken'], 'spread' => $worked['spread'], 'ties' => $worked['ties']->map(self::tie(...))->values()->all(),
            'outside' => array_values($worked['outside']), 'may_be' => $worked['may_be'],
            'over' => $worked['over']->map(static fn (StrategyCapitalOption $one): array => ['id' => (int) $one->id, 'company_id' => (int) $one->legal_entity_id, 'title' => $one->title, 'state' => $one->state])->all(),
            'said' => [Said::of('strategy_group.capital.moves_nothing'), Said::of('strategy_group.capital.not_from_books')],
        ];
    }

    /** @param  list<int>  $there  what went ahead already */
    private static function whyItStands(LaidCapital $laid, bool $hasSum, array $there): Said
    {
        return Said::of('strategy_group.capital.'.match (true) {
            // Without a sum there is nothing it could fit into.
            $laid->state === LaidCapital::FITS && ! $hasSum => 'nothing_in_its_way',
            array_intersect($laid->because, $there) !== [] => 'beside_what_went_ahead.'.$laid->state,
            default => 'states.'.$laid->state,
        });
    }

    /** @param  Collection<int, LegalEntity>|null  $companies @return array<string, mixed> */
    public static function record(StrategyGroupView $one, ?Collection $companies = null): array
    {
        return [
            'id' => (int) $one->id, 'kind' => $one->kind, 'name' => $one->name, 'language' => $one->language, 'state' => $one->state, 'state_said' => Said::of('strategy_group.records.states.'.$one->state), 'version' => $one->version,
            'companies' => ($companies ?? GroupDesk::companiesOf($one))->map(self::company(...))->values()->all(),
            'written_by' => $one->writer?->name, 'written_at' => $one->created_at->toIso8601String(), 'changed_at' => $one->updated_at->toIso8601String(),
            'next' => GroupDesk::next($one), 'may_be_written' => GroupDesk::mayBeWritten($one),
        ];
    }

    /** @return array<string, mixed> */
    public static function version(StrategyGroupViewVersion $one): array
    {
        return [
            'version' => $one->version, 'name' => $one->name, 'state' => $one->state, 'state_said' => Said::of('strategy_group.records.states.'.$one->state), 'content' => $one->content,
            'because' => $one->because, 'by' => $one->maker?->name, 'at' => $one->made_at->toIso8601String(),
        ];
    }

    /** @param  array<string, mixed>  $row  of a scenario @return array<string, mixed> */
    public static function choice(array $row): array
    {
        /** @var ProjectCase|null $case */
        $case = $row['case'];
        $one = $row['option'];

        return [
            'option' => ['id' => (int) $one->id, 'title' => $one->title, 'act' => $one->act, 'state' => $one->state], 'chosen' => $row['chosen'], 'later_months' => $row['later_months'],
            'need' => $row['need'], 'why_none' => $row['why_none'], 'figures' => $case === null ? null : self::ofCase($case),
        ];
    }

    /** @return array<string, mixed> */
    private static function figures(ProjectFigures $figures): array
    {
        return array_map(static fn (?ProjectCase $case): ?array => $case === null ? null : self::ofCase($case), ['best' => $figures->best(), 'base' => $figures->base(), 'worst' => $figures->worst()]);
    }

    /** @return array<string, mixed> */
    private static function ofCase(ProjectCase $case): array
    {
        return ['outlay' => $case->outlay, 'net_cash' => $case->netCash, 'profit' => $case->profit, 'payback' => $case->payback, 'return_on_investment' => $case->returnOnInvestment, 'npv' => $case->npv, 'irr' => $case->irr];
    }
}
