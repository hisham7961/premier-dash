<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Support\Reading\Folded;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Models\WorkforceOrder;

/**
 * Every kind of work an employee does by itself, out of `resources/workforce/methods.php`:
 * `name, for, form, steps [[skill, with?, may_be_missing?, advises?, key?]], roles, words, offers?, version?, risk?, decides?`.
 *
 * Which one an order means is said by the order, or found by its words where they fit one kind and no other.
 * Otherwise it is asked. Nothing is done because it was the nearest thing at hand.
 */
final class Methods
{
    /** A single skill is a kind of work of its own under this name. */
    public const ONE_SKILL = 'skill:';

    public const JOIN = 'join_results';

    /** @var array<string, Method>|null */
    private static ?array $all = null;

    public function __construct(private readonly SkillCatalogue $skills) {}

    /** @return array<string, Method> by key */
    public static function all(): array
    {
        if (self::$all === null) {
            self::$all = [];

            foreach (require resource_path('workforce/methods.php') as $key => $one) {
                self::$all[$key] = new Method(
                    $key, $one['version'] ?? 1, self::both($one['name']), self::both($one['for']),
                    array_map(static fn (array $step): MethodStep => new MethodStep($step['key'] ?? $step[0], $step[0], $step['with'] ?? [], $step['may_be_missing'] ?? false, isset($step['advises']) ? self::both($step['advises']) : null), $one['steps']),
                    $one['form'], $one['roles'], $one['offers'] ?? [], $one['words'], $one['risk'] ?? 'routine', $one['decides'] ?? 'none',
                );
            }
        }

        return self::$all;
    }

    public function get(string $key): ?Method
    {
        if (! str_starts_with($key, self::ONE_SKILL)) {
            return self::all()[$key] ?? null;
        }

        $skill = $this->skills->get(substr($key, strlen(self::ONE_SKILL)))?->definition();

        return $skill === null ? null : new Method($key, $skill->version, $skill->names, $skill->purpose, [new MethodStep($skill->key, $skill->key)], $skill->effect === 'draft' ? 'draft' : 'answer');
    }

    /**
     * What an employee can do with the skills its terms name, its usual work first.
     *
     * @param  list<string>  $skills
     * @return list<Method>
     */
    public static function doneWith(array $skills, ?string $role = null): array
    {
        $can = array_values(array_filter(self::all(), static fn (Method $one): bool => $one->isFor($skills) && ($one->steps !== [] || in_array($role, $one->roles, true))));
        usort($can, static fn (Method $one, Method $other): int => in_array($role, $other->roles, true) <=> in_array($role, $one->roles, true));

        return $can;
    }

    /**
     * The kind of work an order means, or null where it does not say.
     *
     * @param  list<string>  $skills  of whoever has it
     * @param  string|null  $said  what was answered when it was asked
     */
    public function meant(WorkforceOrder $order, array $skills, ?string $role, string $title, ?string $said = null): ?Method
    {
        $named = $said ?? $order->input['method'] ?? ($order->skill_key === null ? null : self::ONE_SKILL.$order->skill_key);

        return $named !== null ? $this->get((string) $named) : self::byItsWords($title.' '.$order->purpose.' '.($order->input['question'] ?? ''), self::doneWith($skills, $role));
    }

    /** @param  list<Method>  $among */
    private static function byItsWords(string $text, array $among): ?Method
    {
        $text = ' '.preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(Folded::text($text))).' ';
        $found = [];

        foreach ($among as $one) {
            // A word may stand behind the article or a preposition that Arabic writes in front of it.
            $hits = array_filter($one->words, static fn (string $word): bool => preg_match('/ (?:[وف]?(?:[بك]?ال|لل|[بلك])?)'.preg_quote(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(Folded::text($word))), '/').'/u', $text) === 1);
            $hits === [] || $found[$one->key] = array_sum(array_map(mb_strlen(...), $hits));
        }

        arsort($found);
        $best = array_slice($found, 0, 2, true);

        // Two that fit as well as each other are a question and no choice of ours.
        return $best === [] || (count($best) === 2 && count(array_unique($best)) === 1) ? null : self::all()[array_key_first($best)];
    }

    /** @return array{en: string, ar: string} */
    private static function both(array $words): array
    {
        return ['en' => $words[0], 'ar' => $words[1]];
    }
}
