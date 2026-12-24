<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Wording\StrategyWriter;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Strategy\Board\BoardPaper;
use App\Domain\Strategy\Office\BriefRead;
use App\Domain\Strategy\Office\OfficeTold;
use App\Domain\Strategy\Ports\CanBeWorded;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Domain\Strategy\Ports\ToWord;
use App\Domain\Strategy\Ports\Words;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyPlanVersion;
use App\Models\StrategyPresenceAdvice;
use App\Models\User;
use JsonSerializable;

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
            $finished instanceof BoardPaper => [self::meeting($finished), []],
            // It comes as this reader may read it, so nothing in it is more than they may see.
            $finished instanceof BriefRead => [self::brief($finished), []],
            $finished instanceof JsonSerializable => [self::record($finished), []],
            default => [null, []],
        };

        if (! $asked instanceof ToWord || $this->ground->whyNot($reader, $asked->companyId) !== null
            || array_filter($needs, static fn (string $one): bool => ! CompanyAuthority::holdsForEntity($reader, $one, $asked->companyId)) !== []) {
            return null;
        }

        $company = app(LegalEntityContext::class)->runOnly($asked->companyId, static fn (): LegalEntity => LegalEntity::query()->findOrFail($asked->companyId));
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

    /** A meeting as its reader may hear it: the question, what lay before it, and each voice with the option it stands by. */
    private static function meeting(BoardPaper $paper): ToWord
    {
        $options = array_column($paper->result->matrix ?? [], 'name', 'key');
        $of = static fn (string $key, array $with): Said => Said::of('strategy_cso.words.of_a_meeting.'.$key, $with);
        $told = [$paper->question, ...self::sentences($paper->packet->facts)];

        foreach ($paper->voices as $one) {
            $name = Said::of('strategy_board.voices.'.$one->voice.'.name');
            $told = [...$told, ...match (true) {
                $one->option_key !== null && isset($options[$one->option_key]) => [$of('for', ['voice' => $name, 'option' => $options[$one->option_key]])],
                $one->option_key === null => [$of('no_side', ['voice' => $name])],
                default => [],
            }];

            foreach (array_intersect_key($options, array_flip($one->against)) as $option) {
                $told[] = $of('against', ['voice' => $name, 'option' => $option]);
            }

            $told = [...$told, ...array_map(static fn (Said $why): Said => $of('says', ['voice' => $name, 'text' => $why]), Said::allFromKept([...($one->reasons ?? []), ...($one->challenges ?? [])]))];
        }

        if ($paper->result !== null) {
            $first = $options[$paper->result->recommended ?? ''] ?? null;
            $told = [...$told, $first === null ? $of('no_first', []) : $of('first', ['option' => $first]), ...Said::allFromKept($paper->result->why)];
        }

        return new ToWord($paper->companyId, 'record', $told, array_values($options), 'words:meeting:'.$paper->sessionId);
    }

    /** A brief, the gravest first, and what it could not know as a sentence of its own. */
    private static function brief(BriefRead $read): ToWord
    {
        $told = [OfficeTold::titleOf($read->brief), $read->inOneSentence(), ...array_column($read->facts(), 'said'), ...$read->gaps()];

        return new ToWord((int) $read->brief->legal_entity_id, 'record', $told, self::namesIn($told), 'words:brief:'.$read->brief->id);
    }

    private static function record(JsonSerializable $finished): ?ToWord
    {
        $its = get_object_vars($finished);
        $company = $its['companyId'] ?? null;
        $sentences = self::sentences($finished);

        return $company === null || $sentences === [] ? null
            : new ToWord((int) $company, 'record', $sentences, self::namesIn($sentences), 'words:record:'.substr(hash('sha256', (string) json_encode($finished)), 0, 24));
    }

    /**
     * Every sentence in it, in the order it stands there. Keys, codes and bare numbers are none.
     *
     * @return list<Said|array<string, mixed>|string>
     */
    private static function sentences(mixed $in): array
    {
        return match (true) {
            $in instanceof Said => [$in],
            $in instanceof JsonSerializable => self::sentences($in->jsonSerialize()),
            is_array($in) && is_string($in['key'] ?? null) && isset($in['text'], $in['text_ar']) => [['en' => $in['text'], 'ar' => $in['text_ar']]],
            is_array($in) && is_string($in['key'] ?? null) && is_array($in['with'] ?? null) => [Said::fromKept($in)],
            is_array($in) => array_merge(...array_map(self::sentences(...), array_values($in)) ?: [[]]),
            is_string($in) && str_contains(trim($in), ' ') => [$in],
            default => [],
        };
    }

    /**
     * Whatever was put into a sentence by name, and is no figure and no day.
     *
     * @param  list<Said|array<string, mixed>|string>  $sentences
     * @return list<string>
     */
    private static function namesIn(array $sentences): array
    {
        $with = array_merge(...array_map(static fn (mixed $one): array => $one instanceof Said ? array_values(array_diff_key($one->with, StrategyLines::WHOLE_SENTENCES)) : [], $sentences) ?: [[]]);

        return array_values(array_unique(array_filter($with, static fn (mixed $one): bool => is_string($one) && preg_match('/\p{L}{2}/u', $one) === 1 && mb_strlen($one) <= 120)));
    }
}
