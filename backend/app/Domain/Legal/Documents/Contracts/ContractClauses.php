<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Contracts;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Documents\Contracts\ContractVocabulary as Words;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The clauses of a contract as they are kept: numbered by a key of their own, in the languages of the
 * contract, each saying whose words it is in and the rule it rests on where it rests on one.
 *
 * What is said here about a clause is worked out from what was there before and never taken from a
 * client: nobody can send the words of a model as their own by leaving a mark out, nor by taking them
 * out and putting them in again.
 */
final readonly class ContractClauses
{
    /** What a person may change of a clause. */
    private const WORDS = ['heading', 'heading_ar', 'text', 'text_ar'];

    public function __construct(
        private RulesInForce $rules = new RulesInForce,
        private EntityClock $clock = new EntityClock,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $given  in the order they are to stand
     * @param  list<array<string, mixed>>  $before  the version this is a change of
     * @param  list<array<string, mixed>>  $ever  the clauses of every version there was, the newest first
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    public function shaped(LegalEntity $entity, array $given, array $before, User $by, array $ever = []): array
    {
        $claimed = array_column($given, 'key', 'key');
        $known = array_column($before, null, 'key');
        $next = 1 + max([0, ...array_map(static fn (string $key): int => (int) substr($key, 1), array_keys($known))]);
        $problems = $given === [] ? ['no_clause'] : (count($given) > Words::MOST_CLAUSES ? ['too_many_clauses'] : []);
        $rules = null;
        $clauses = [];

        foreach ($problems === [] ? array_values($given) : [] as $clause) {
            $was = $known[$clause['key'] ?? ''] ?? null;
            unset($known[$clause['key'] ?? '']);
            $words = [];

            foreach (self::WORDS as $field) {
                $words[$field] = self::tidy($clause[$field] ?? null);
            }

            if ($words['text'] === null && $words['text_ar'] === null && $words['heading'] === null && $words['heading_ar'] === null) {
                $problems[] = 'empty_clause';
            }

            if (max(mb_strlen((string) $words['text']), mb_strlen((string) $words['text_ar'])) > Words::LONGEST_CLAUSE
                || max(mb_strlen((string) $words['heading']), mb_strlen((string) $words['heading_ar'])) > Words::LONGEST_HEADING) {
                $problems[] = 'clause_too_long';
            }

            // The same words under no key are still in the words of whoever wrote them.
            $from = $was ?? self::wordedByAModel($words, [...array_values($known), ...$before, ...$ever]);

            if ($was === null && $from !== null && isset($known[$from['key']]) && ! isset($claimed[$from['key']])) {
                $was = $from;
                unset($known[$from['key']]);
            }

            $rule = $was['rests_on'] ?? null;
            $asked = $clause['rule_version_id'] ?? null;

            if ($asked === null) {
                $rule = null;
            } elseif ((int) $asked !== (int) ($rule['rule_version_id'] ?? 0)) {
                $rules ??= $this->rulesOf($entity);
                $rule = $rules[(int) $asked] ?? null;
                $problems = $rule === null ? [...$problems, 'unknown_rule'] : $problems;
            }

            $changed = $from === null || array_filter(self::WORDS, static fn (string $field): bool => ($from[$field] ?? null) !== $words[$field]) !== [];

            $clauses[] = [
                'key' => $was === null ? 'c'.$next++ : (string) $was['key'],
                ...$words,
                'rests_on' => $rule,
                'by' => $changed ? Words::BY_PERSON : (string) $from['by'],
                'model' => $from['model'] ?? null,
                // Whoever changes the words of a model has read them, and they are that person's now.
                'taken_over' => $changed && ($from['by'] ?? null) === Words::BY_MODEL ? self::takenOverBy($by) : $from['taken_over'] ?? null,
            ];
        }

        return $problems === [] ? [$clauses, []] : [[], array_values(array_unique($problems))];
    }

    /**
     * A clause a model worded that says exactly this, if there was one. Its heading is not its words.
     *
     * @param  array<string, string|null>  $words
     * @param  list<array<string, mixed>>  $clauses
     * @return array<string, mixed>|null
     */
    private static function wordedByAModel(array $words, array $clauses): ?array
    {
        return $words['text'] === null && $words['text_ar'] === null ? null : array_find(
            $clauses,
            static fn (array $one): bool => ($one['model'] ?? null) !== null
                && ($one['text'] ?? null) === $words['text'] && ($one['text_ar'] ?? null) === $words['text_ar'],
        );
    }

    /**
     * What is still open, by name: places nobody filled, and a language a clause is not written in yet.
     *
     * @param  list<array<string, mixed>>  $clauses
     * @return array{places: list<array<string, mixed>>, unwritten: list<array{clause: string, language: string}>}
     */
    public static function open(array $clauses, string $language): array
    {
        $places = [];
        $unwritten = [];

        foreach ($clauses as $clause) {
            foreach (Words::writtenIn($language) as $in) {
                [$heading, $text] = $in === Words::ARABIC ? [$clause['heading_ar'], $clause['text_ar']] : [$clause['heading'], $clause['text']];

                if ($text === null) {
                    $unwritten[] = ['clause' => (string) $clause['key'], 'language' => $in];
                }

                foreach (ContractPlaces::in($heading."\n".$text) as $name) {
                    $key = ContractPlaces::keyOf($name);
                    // One place under its two names where both are known, and one name each where they are not.
                    $at = $key ?? ContractPlaces::plain($name);
                    $places[$at] ??= ['name' => $name, 'key' => $key, 'called' => $key === null ? ['en' => $name, 'ar' => $name] : ContractPlaces::called($key), 'languages' => [], 'clauses' => []];
                    $places[$at]['languages'] = array_values(array_unique([...$places[$at]['languages'], $in]));
                    $places[$at]['clauses'] = array_values(array_unique([...$places[$at]['clauses'], (string) $clause['key']]));
                }
            }
        }

        return ['places' => array_values($places), 'unwritten' => $unwritten];
    }

    /**
     * Clauses in the words of a model that nobody has made the business's own.
     *
     * @param  list<array<string, mixed>>  $clauses
     * @return list<string>
     */
    public static function byModel(array $clauses): array
    {
        return array_values(array_map(
            static fn (array $clause): string => (string) $clause['key'],
            array_filter($clauses, static fn (array $clause): bool => $clause['by'] === Words::BY_MODEL),
        ));
    }

    /**
     * Clauses that rest on a rule which does not govern today.
     *
     * @param  list<array<string, mixed>>  $clauses
     * @return list<string>
     */
    public function onRulesNoLongerInForce(LegalEntity $entity, array $clauses): array
    {
        $resting = array_filter($clauses, static fn (array $clause): bool => ($clause['rests_on'] ?? null) !== null);
        $rules = $resting === [] ? [] : $this->rulesOf($entity);

        return array_values(array_map(
            static fn (array $clause): string => (string) $clause['key'],
            array_filter($resting, static fn (array $clause): bool => ! isset($rules[(int) $clause['rests_on']['rule_version_id']])),
        ));
    }

    /**
     * The rules in force where this company is registered, which are the ones a clause can rest on.
     *
     * None where its place is not on record: which law applies is not something to assume.
     *
     * @return array<int, array{rule_version_id: int, rule_key: string, title: string, title_ar: string, version: string}>
     */
    public function rulesOf(LegalEntity $entity): array
    {
        if ($entity->jurisdiction_id === null) {
            return [];
        }

        $rules = [];
        $reaching = LawOfAPlace::reaching((int) $entity->jurisdiction_id);

        foreach ($this->rules->governingOn($reaching, $this->clock->today($entity)->toDateString(), RuleOutcome::KINDS)['governing'] as [$rule, $version]) {
            $rules[(int) $version->id] = [
                'rule_version_id' => (int) $version->id,
                'rule_key' => (string) $rule->key,
                'title' => (string) $rule->title,
                'title_ar' => (string) $rule->titleIn('ar'),
                'version' => (string) $version->version_label,
            ];
        }

        uasort($rules, static fn (array $a, array $b): int => $a['rule_key'] <=> $b['rule_key']);

        return $rules;
    }

    /** @return array{by: int, name: string, at: string} */
    public static function takenOverBy(User $by): array
    {
        return ['by' => (int) $by->id, 'name' => (string) $by->name, 'at' => CarbonImmutable::now()->toIso8601String()];
    }

    /** @param  list<array<string, mixed>>  $clauses */
    public static function hashOf(array $clauses): string
    {
        return hash('sha256', json_encode(array_map(static fn (array $clause): array => [
            $clause['heading'], $clause['heading_ar'], $clause['text'], $clause['text_ar'], $clause['rests_on']['rule_version_id'] ?? null,
        ], $clauses), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** Lines are kept, because a list in a clause is written in them. */
    private static function tidy(mixed $text): ?string
    {
        $text = is_string($text) ? trim((string) preg_replace(['/\r\n?/u', '/[ \t]+$/mu', '/\n{3,}/u'], ["\n", '', "\n\n"], $text)) : '';

        return $text === '' ? null : $text;
    }
}
