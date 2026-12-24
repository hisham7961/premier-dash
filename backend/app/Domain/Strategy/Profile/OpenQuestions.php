<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Strategy\Profile\Facts\FactShape;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyOffer;
use App\Models\StrategyProfileFact;
use App\Models\User;

/**
 * What is still to be said about a company, in the order that matters for what it is wanted for.
 *
 * Nothing is remembered of a visit: what was answered is a fact, so whoever comes back goes on where they
 * stopped. What the books propose is asked as "is it so?", and only what nobody proposes is asked at all.
 */
final readonly class OpenQuestions
{
    /** Something waits that answers it. */
    public const TO_CONFIRM = 'to_confirm';

    /** Nobody knows it here, so a person is asked. */
    public const TO_ANSWER = 'to_answer';

    /** Somebody said that nobody knows. */
    public const NOT_KNOWN = 'not_known';

    public const DONE = 'done';

    /** What is asked, section by section, and by which key where a section asks for more than one thing. */
    private const QUESTIONS = [
        Section::IDENTITY => ['legal_name', 'country', 'currency', 'model'], Section::ACTIVITIES => [null], Section::BRANDS => [null], Section::OFFERS => [null],
        Section::MARKETS => [null], Section::SEGMENTS => [null], Section::CHANNELS => [null], Section::ASSETS => [null],
        Section::POSITIONING => ['position:value_proposition', 'position:price_level', 'position:peers', 'position:reach'],
        Section::GOALS => [null], Section::LIMITS => ['limit:budget', 'limit:working_capital', 'limit:capacity', 'limit:risk'],
        Section::EXCLUSIONS => [null], Section::ALIASES => [null], Section::OPERATIONS => ['operation:suppliers', 'operation:logistics', 'operation:marketing', 'operation:manufacturing'],
    ];

    /** @return array{questions: list<array<string, mixed>>, done: int, of: int} */
    public function of(LegalEntity $company, User $reader, string $purpose): array
    {
        $first = [...Purpose::cannotDoWithout($purpose), ...Purpose::isBroadWithout($purpose)];
        $said = $this->said($company);
        $questions = [];

        foreach ([...$first, ...array_values(array_diff(array_keys(self::QUESTIONS), $first))] as $section) {
            foreach (self::QUESTIONS[$section] ?? [] as $key) {
                $questions[] = [
                    'section' => $section, 'key' => $key, 'ask' => Said::of('strategy_know.ask.'.$section.($key === null ? '' : '_'.str_replace(['position:', 'limit:', 'operation:'], '', $key))),
                    'why' => Said::of('strategy_know.ask_because.'.$section),
                    'needed' => match (true) {
                        in_array($section, Purpose::cannotDoWithout($purpose), true) => 'first',
                        in_array($section, $first, true) => 'then',
                        default => 'later',
                    },
                    // The place to say "nobody knows" at. A register has none: nothing entered is nothing known.
                    'unknown_key' => in_array($section, FactShape::SECTIONS, true) ? $key ?? FactShape::notKnown($section) : null,
                    ...$this->state($said[$section] ?? [], $key), 'choices' => self::choices($section, $key),
                ];
            }
        }

        $done = count(array_filter($questions, static fn (array $one): bool => $one['state'] === self::DONE));

        // What is wanted first stays first, and inside that what a person can settle with one press.
        usort($questions, static fn (array $one, array $other): int => [$one['state'] === self::DONE, self::rank($one['needed'])] <=> [$other['state'] === self::DONE, self::rank($other['needed'])]);

        return ['questions' => $questions, 'done' => $done, 'of' => count($questions)];
    }

    /**
     * @param  list<array{key: string, state: string, is_unknown: bool}>  $said
     * @return array{state: string, waiting: int}
     */
    private function state(array $said, ?string $key): array
    {
        // `operation:suppliers-12` is what one of two accounts says of its suppliers.
        $about = array_filter($said, static fn (array $one): bool => $key === null || $one['key'] === $key || str_starts_with($one['key'], $key.'-'));
        $holds = array_filter($about, static fn (array $one): bool => $one['state'] === StrategyBrand::CONFIRMED);
        $waits = count(array_filter($about, static fn (array $one): bool => $one['state'] === StrategyBrand::PROPOSED));

        return ['waiting' => $waits, 'state' => match (true) {
            array_filter($holds, static fn (array $one): bool => ! $one['is_unknown']) !== [] => self::DONE,
            $waits > 0 => self::TO_CONFIRM,
            $holds !== [] => self::NOT_KNOWN,
            default => self::TO_ANSWER,
        }];
    }

    /** @return array<string, list<array{key: string, state: string, is_unknown: bool}>> only what the reader may see */
    private function said(LegalEntity $company): array
    {
        $said = [];

        foreach (StrategyProfileFact::query()->where('legal_entity_id', $company->id)->whereIn('state', [StrategyProfileFact::CONFIRMED, StrategyProfileFact::PROPOSED])->toBase()->get(['section', 'key', 'state', 'standing']) as $one) {
            $said[$one->section][] = ['key' => (string) $one->key, 'state' => (string) $one->state, 'is_unknown' => $one->standing === 'unknown'];
        }

        foreach ([Section::BRANDS => StrategyBrand::query(), Section::OFFERS => StrategyOffer::query(), Section::ASSETS => StrategyAsset::query()->whereNotIn('kind', StrategyAsset::WORDS), Section::ALIASES => StrategyAsset::query()->whereIn('kind', StrategyAsset::WORDS)] as $section => $rows) {
            foreach ($rows->where('legal_entity_id', $company->id)->whereIn('state', [StrategyBrand::CONFIRMED, StrategyBrand::PROPOSED])->toBase()->get(['id', 'state']) as $one) {
                $said[$section][] = ['key' => $section.':'.$one->id, 'state' => (string) $one->state, 'is_unknown' => false];
            }
        }

        return $said;
    }

    /** @return list<array{value: string, name: string, name_ar: string}> */
    private static function choices(string $section, ?string $key): array
    {
        if ($section === Section::ACTIVITIES) {
            return array_values(array_map(static fn (string $code): array => ['value' => $code, 'name' => ActivityRegistry::get($code)->label, 'name_ar' => ActivityRegistry::get($code)->labelAr], ActivityRegistry::keys()));
        }

        [$list, $codes] = match (true) {
            $key === 'model' => ['models', FactShape::MODELS],
            $section === Section::SEGMENTS => ['segments', FactShape::SEGMENTS],
            $section === Section::CHANNELS => ['channels', FactShape::CHANNELS],
            $key === 'position:price_level' => ['price_levels', FactShape::PRICE_LEVELS],
            $key === 'limit:risk' => ['risk_levels', ['low', 'medium', 'high']],
            $section === Section::EXCLUSIONS => ['exclusions', FactShape::EXCLUSIONS],
            $section === Section::MARKETS => ['market_states', ['present', 'planned']],
            default => ['', []],
        };

        return array_map(static fn (string $code): array => ['value' => $code, 'name' => (string) __("strategy_know.{$list}.{$code}", [], 'en'), 'name_ar' => (string) __("strategy_know.{$list}.{$code}", [], 'ar')], $codes);
    }

    private static function rank(string $needed): int
    {
        return (int) array_search($needed, ['first', 'then', 'later'], true);
    }
}
