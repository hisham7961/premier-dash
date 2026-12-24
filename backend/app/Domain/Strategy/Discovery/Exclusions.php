<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Access\AuditLogger;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyResearchExclusion;
use App\Models\User;

/**
 * What one company does not want in its research: a site, a party, a word.
 *
 * What the approved profile leaves out counts as well, and is changed there. Nothing here is told to the shared pages:
 * a site one company leaves out is still read for another.
 */
final readonly class Exclusions
{
    public function __construct(private AuditLogger $audit) {}

    /** The same exclusion twice is one row. */
    public function add(Knowledge $who, string $kind, string $name, string $because, User $by): StrategyResearchExclusion
    {
        $kept = StrategyResearchExclusion::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->whereNull('lifted_at')
            ->createOrFirst(['legal_entity_id' => $who->company->id, 'kind' => $kind, 'compared' => self::compared($kind, $name)], [
                'name' => $name, 'because' => $because, 'added_by' => $by->id,
            ]);

        if ($kept->wasRecentlyCreated) {
            $this->audit->log('strategy.exclusion.added', $kept, ['kind' => $kind], actor: $by);
        }

        return $kept;
    }

    public function lift(StrategyResearchExclusion $one, User $by): void
    {
        if ($one->lifted_at === null) {
            $one->forceFill(['lifted_at' => now(), 'lifted_by' => $by->id])->save();
            $this->audit->log('strategy.exclusion.lifted', $one, ['kind' => $one->kind], actor: $by);
        }
    }

    /** Which of them leaves something out, by its address, by the names it goes by or by a word it says, or null for none. */
    public function whyLeftOut(Knowledge $who, ?string $address, string ...$names): ?string
    {
        $place = PublicPlace::of($address);
        $said = array_map(ReadWords::of(...), $names);

        foreach ($this->inForce($who) as [$kind, $compared]) {
            $isIt = match ($kind) {
                StrategyResearchExclusion::DOMAIN => $place !== null && ($place->host === $compared || str_ends_with($place->host, '.'.$compared)),
                StrategyResearchExclusion::PARTY => array_filter($said, static fn (ReadWords $one): bool => $one->text === $compared) !== [],
                default => array_filter($said, static fn (ReadWords $one): bool => $one->holds($compared)) !== [],
            };

            if ($isIt) {
                return 'left_out_'.$kind;
            }
        }

        return null;
    }

    public static function compared(string $kind, string $name): string
    {
        return $kind === StrategyResearchExclusion::DOMAIN ? (string) PublicPlace::of($name)?->host : mb_substr(ReadWords::of($name)->text, 0, 255);
    }

    /** @return list<array{0: string, 1: string}> */
    private function inForce(Knowledge $who): array
    {
        $kept = StrategyResearchExclusion::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->whereNull('lifted_at')->get(['kind', 'compared'])
            ->map(static fn (StrategyResearchExclusion $one): array => [$one->kind, $one->compared])->all();

        foreach ($who->exclusions() as $one) {
            [$kind, $name] = is_array($one->value) ? [$one->value['kind'] ?? null, (string) ($one->value['name'] ?? '')] : [null, ''];

            // An activity is left out by the word for it. A market is no place to look in, which the planner sees to.
            $kind = $kind === 'activity' ? StrategyResearchExclusion::WORD : $kind;

            if (in_array($kind, StrategyResearchExclusion::KINDS, true) && self::compared($kind, $name) !== '') {
                $kept[] = [$kind, self::compared($kind, $name)];
            }
        }

        return $kept;
    }
}
