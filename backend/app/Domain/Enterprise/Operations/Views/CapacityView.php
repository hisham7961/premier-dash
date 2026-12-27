<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Operations\LookedAt;
use App\Domain\Enterprise\Operations\Rented;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Process\Capacity;
use App\Domain\Intelligence\Process\Template;
use Illuminate\Support\Facades\DB;

/** What there is against what is used: seats, limits of plans, and the steps of teams. Nothing here is about one person. */
final class CapacityView implements View
{
    use OfWork;

    public const KEY = 'excellence.capacity';

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('capacity.title'), self::say('capacity.about'), [P::ENTERPRISE_VIEW_OPERATIONS], ['D08.13'], [...self::RESTS, 'resources', 'usage_days']);
    }

    public function answer(Ask $ask): Answer
    {
        $looks = self::looks($ask);
        $rented = $ask->has(P::ENTERPRISE_VIEW_TECHNOLOGY) ? Rented::of($ask->companies) : [];

        return Building::for($ask)
            ->block('could_be_moved', self::say('blocks.could_be_moved'), static fn (): Block => self::couldBeMoved($ask, $rented) ?? self::nothing('could_be_moved'), P::ENTERPRISE_VIEW_TECHNOLOGY)
            ->block('seats', self::say('blocks.seats'), static fn (): Block => self::seats($ask, $rented) ?? self::nothing('seats'), P::ENTERPRISE_VIEW_TECHNOLOGY)
            ->block('limits', self::say('blocks.limits'), static fn (): Block => self::limits($ask) ?? self::nothing('limits'), P::ENTERPRISE_VIEW_TECHNOLOGY)
            ->block('teams_load', self::say('blocks.teams_load'), static fn (): ?Table => self::teams($ask, $looks))
            ->answer(self::coverage($ask, [...self::RESTS, 'resources', 'usage_days']), [...self::gaps($ask, $looks), ...self::toolsUntold($ask), self::say('gaps.teams', ['n' => Template::LEAST_PEOPLE])], self::say('capacity.method'));
    }

    private static function couldBeMoved(Ask $ask, array $rented): ?Sentences
    {
        $companies = self::companies($ask);
        $said = array_map(static fn (array $one): array => ['said' => self::say('capacity.could_move', [
            'what' => $one['full']['name'], 'from' => self::whose($companies[$one['free']['company']]), 'to' => self::whose($companies[$one['full']['company']]), 'at' => $one['free']['from'], 'there' => $one['full']['from'], 'n' => max(0, $one['free']['seats'] - $one['free']['used']),
        ]), 'tone' => Block::WATCH, 'link' => null], Rented::couldBeMoved($rented));

        return $said === [] ? null : new Sentences('could_be_moved', self::say('blocks.could_be_moved'), $said, self::say('capacity.move_says'));
    }

    private static function seats(Ask $ask, array $rented): ?Table
    {
        $companies = self::companies($ask);
        $with = array_values(array_filter($rented, static fn (array $one): bool => $one['seats'] !== null));
        usort($with, static fn (array $one, array $other): int => bccomp((string) ($one['capacity']->share->decimal() ?? '999'), (string) ($other['capacity']->share->decimal() ?? '999'), 1));

        return $with === [] ? null : self::table($ask, 'seats', [self::column('what', isMain: true), self::ofWhom($ask), self::figures('seats'), self::figures('seats_used'), self::figures('used', true), self::figures('unused', true), self::column('told_by')], array_map(static fn (array $one): array => self::row('seats-'.$one['id'], [
            'what' => self::plain($one['name']), 'company' => self::whose($companies[$one['company']]), 'seats' => self::count($one['seats']), 'seats_used' => $one['used'] === null ? null : self::count($one['used']), 'used' => $one['capacity']->share, 'unused' => $one['capacity']->unusedCost, 'told_by' => self::plain($one['from']),
        ]), $with), self::say('capacity.seats_says'));
    }

    /** The last day of the span each measure with a limit was told, by what it is of. */
    private static function limits(Ask $ask): ?Table
    {
        $companies = self::companies($ask);
        $found = DB::select('select distinct on (u.legal_entity_id, u.connect_source_id, u.measure, u.resource_key, u.project_key, u.plan_key, u.model) u.id, u.legal_entity_id, u.measure, u.value, u."limit" as most, u.unit, coalesce(r.name, u.resource_key, u.project_key, u.plan_key, u.model) as of_what, u.on_day::text, s.name as source
            from fabric_usage_days u join connect_sources s on s.legal_entity_id = u.legal_entity_id and s.id = u.connect_source_id left join fabric_resources r on r.legal_entity_id = u.legal_entity_id and r.connect_source_id = u.connect_source_id and r.key = u.resource_key and r.gone_at is null
            where u.legal_entity_id = any(?::bigint[]) and u.gone_at is null and u."limit" > 0 and u.on_day between ? and ?
            order by u.legal_entity_id, u.connect_source_id, u.measure, u.resource_key, u.project_key, u.plan_key, u.model, u.on_day desc limit 500', ['{'.implode(',', $ask->companies).'}', $ask->days->startDate(), $ask->days->endDate()]);
        $rows = array_map(static function (object $one) use ($companies): array {
            $share = Capacity::of($one->most, $one->value)->share;

            return self::row('limit-'.$one->id, [
                'what' => self::plain(trim(str_replace('_', ' ', $one->measure).($one->of_what === null ? '' : ' · '.$one->of_what))), 'company' => self::whose($companies[(int) $one->legal_entity_id]), 'used' => $share, 'told_by' => self::plain($one->source), 'on' => $one->on_day,
            ], tone: bccomp((string) $share->decimal(), '90', 1) >= 0 ? Block::WATCH : null);
        }, $found);
        usort($rows, static fn (array $one, array $other): int => bccomp((string) $other['cells']['used']->decimal(), (string) $one['cells']['used']->decimal(), 1));

        return self::whole('limits', [self::column('what', isMain: true), self::ofWhom($ask), self::figures('used', true), self::column('on', 'day'), self::column('told_by')], array_slice($rows, 0, 50), self::say('capacity.limits_says'));
    }

    /** @param  array<int, array<string, LookedAt>>  $looks */
    private static function teams(Ask $ask, array $looks): ?Table
    {
        [$rows, $companies] = [[], self::companies($ask)];

        foreach ($looks as $id => $some) {
            foreach ($some as $process => $look) {
                foreach ($look->mined?->told['teams'] ?? [] as $one) {
                    $rows[] = self::row("team-{$id}-{$process}-{$one['key']}", ['team' => self::plain(str_replace(['_', '-'], ' ', $one['key'])), 'process' => self::name($look), 'company' => self::whose($companies[$id]), 'steps' => self::count($one['number']), 'usual' => $one['median'] === null ? null : $look->mined->hours($one['median'], $one['number'])], self::view('process', $id, ['process' => $process]));
                }
            }
        }

        // By name and never by speed: teams do different things, and a list by speed would rank them.
        usort($rows, static fn (array $one, array $other): int => $one['key'] <=> $other['key']);

        return self::whole('teams_load', [self::column('team', isMain: true), self::column('process', isMain: true), self::ofWhom($ask), self::figures('steps', true), self::figures('usual')], $rows, self::say('capacity.teams_says', ['n' => Template::LEAST_PEOPLE]));
    }
}
