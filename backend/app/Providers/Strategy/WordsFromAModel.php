<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Wording\StrategyWriter;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Strategy\Ports\CanBeWorded;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Domain\Strategy\Ports\ToWord;
use App\Domain\Strategy\Ports\Words;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyPlanVersion;
use App\Models\StrategyPresenceAdvice;
use App\Models\User;

/**
 * Finished records put into words by the one assistant. Whoever asks has to be allowed to ask it about that
 * company, and to see the whole record: a text says all of it at once, and cannot leave a part out.
 */
final readonly class WordsFromAModel implements PutsIntoWords
{
    public function __construct(private StrategyWriter $writer, private StrategyGround $ground) {}

    public function about(object $finished, User $reader, string $language): ?Words
    {
        [$asked, $needs] = match (true) {
            $finished instanceof CanBeWorded => [$finished->toWord(), []],
            $finished instanceof StrategyPlanVersion => self::plan($finished),
            $finished instanceof StrategyPresenceAdvice => [self::advice($finished), $finished->needs ?? []],
            default => [null, []],
        };

        if (! $asked instanceof ToWord || $this->ground->whyNot($reader, $asked->companyId) !== null
            || array_filter($needs, static fn (string $one): bool => ! CompanyAuthority::holdsForEntity($reader, $one, $asked->companyId)) !== []) {
            return null;
        }

        $company = LegalEntity::query()->withoutLegalEntityScope()->findOrFail($asked->companyId);
        $names = array_values(array_unique(array_filter([...$asked->names, $company->name, $company->name_ar, $company->short_name])));

        return $this->writer->write(
            new ToWord($asked->companyId, $asked->kind, $asked->sentences, $names, $asked->runKey),
            Errand::for($company, ResearchModule::OFFICER, $asked->runKey, askedBy: $reader, paidBy: $reader), $reader, $language,
        );
    }

    /** @return array{0: ToWord, 1: list<string>} */
    private static function plan(StrategyPlanVersion $version): array
    {
        $whole = static fn (string $of) => $version->{$of}()->whateverItNeeds()->orderBy('position')->get();
        [$objectives, $results, $work] = [$whole('objectives'), $whole('keyResults'), $whole('initiatives')];
        $day = static fn ($on): string => $on?->toDateString() ?? '';
        $said = static fn (string $key, array $with): Said => Said::of('strategy_cso.words.of_a_plan.'.$key, $with);

        return [new ToWord((int) $version->legal_entity_id, 'plan', array_filter([
            $said('plan', ['name' => $version->name, 'from' => $day($version->starts_on), 'to' => $day($version->ends_on)]),
            Said::of('strategy_plans.version_states.'.$version->state),
            $version->summary, $version->because, $version->trade_off,
            ...array_column($version->themes ?? [], 'name'),
            ...$objectives->map(static fn ($one): Said => $said('objective', ['name' => $one->name, 'why' => (string) $one->why, 'due' => $day($one->due_on)]))->all(),
            ...$results->map(static fn ($one): Said => $said('result', ['name' => $one->name, 'target' => trim((string) $one->target.' '.$one->currency), 'on' => $day($one->target_on)]))->all(),
            ...$work->map(static fn ($one): Said => $said('work', ['name' => $one->name, 'from' => $day($one->starts_on), 'to' => $day($one->due_on)]))->all(),
            ...array_column($version->assumptions ?? [], 'text'), ...array_column($version->risks ?? [], 'text'),
        ]), [$version->name, ...$objectives->pluck('name'), ...$results->pluck('name'), ...$work->pluck('name')], 'words:plan:'.$version->id),
            array_values(array_unique(array_merge($version->needs, ...$objectives->pluck('needs'), ...$results->pluck('needs'), ...$work->pluck('needs')))),
        ];
    }

    private static function advice(StrategyPresenceAdvice $one): ToWord
    {
        return new ToWord((int) $one->legal_entity_id, 'advice', array_values(array_filter([$one->said, ...($one->why ?? []), ...($one->steps ?? [])])), [], 'words:advice:'.$one->id);
    }
}
