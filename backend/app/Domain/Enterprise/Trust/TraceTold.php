<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Fabric\Lineage\Trace;
use App\Domain\Strategy\Said;
use Carbon\CarbonImmutable;

/** Where a figure comes from, in words for a client. */
final class TraceTold
{
    /** @return array<string, mixed> */
    public static function of(Trace $its): array
    {
        $moment = static fn (?CarbonImmutable $at): ?string => $at?->toIso8601String();

        return [
            'figure' => $its->figure->id, 'name' => $its->figure->name, 'rule' => $its->figure->formula, 'version' => $its->figure->version, 'result' => $its->figure->result, 'from' => $its->of->from, 'to' => $its->of->to,
            'parts' => $its->figure->parts,
            'sources' => array_map(static fn (array $one): array => [
                'source' => $one['source'], 'company' => $one['company'], 'name' => $one['name'], 'dataset' => $one['dataset'], 'dataset_title' => Said::of('enterprise_facts.datasets.'.$one['dataset']), 'fact_title' => Said::of('enterprise_trust.facts.'.$one['fact']),
                'counts' => $one['counts'], 'standing' => Said::of($one['counts'] ? ($one['version'] === null ? 'enterprise_trust.usual' : 'enterprise_trust.approved') : 'enterprise_trust.origin.beside'), 'version' => $one['version'],
                'from' => $one['from'], 'to' => $one['to'], 'facts' => $one['facts'], 'state' => $one['state'], 'read_from' => $moment($one['read_from']), 'read_to' => $moment($one['read_to']),
                'holes' => array_map(static fn (array $hole): array => ['from' => $moment($hole['from']), 'to' => $moment($hole['to'])], $one['holes']), 'kept_aside' => $one['kept_aside'],
            ], $its->sources),
            'records' => array_map(static fn (array $one): array => [
                ...$one, 'dataset_title' => Said::of('enterprise_facts.datasets.'.$one['dataset']), 'seen_at' => $moment($one['seen_at']), 'taken_at' => $moment($one['taken_at']), 'mode_title' => $one['mode'] === null ? null : Said::of('enterprise_trust.origin.modes.'.$one['mode']),
            ], $its->records),
        ];
    }
}
