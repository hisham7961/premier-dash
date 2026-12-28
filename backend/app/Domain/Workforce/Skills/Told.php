<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Attachments\Quoted;
use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Analytics\Support\Unavailable;

/** A result of a skill as an address or a message shows it, and as a model hears of it. */
final class Told
{
    /** @return array<string, mixed> */
    public static function result(SkillResult $result): array
    {
        return [
            'state' => $result->state, 'why' => $result->why, 'said' => $result->why === null ? null : self::why($result->why),
            'figures' => array_map(static fn (Figure $one): array => $one->toArray(), $result->figures), 'tables' => $result->tables, 'findings' => $result->findings, 'sources' => $result->sources,
            'coverage' => $result->coverage, 'unknown' => array_map(static fn (string $one): array => ['key' => $one, 'said' => self::why($one)], $result->unknown), 'made' => $result->made, 'words' => $result->words,
        ];
    }

    /**
     * A reason in both languages. Null where it is a reason of another part, which has its own sentence there.
     *
     * @return array{en: string, ar: string}|null
     */
    public static function why(string $key): ?array
    {
        [$kind, $about] = [...explode(':', $key, 2), null];

        return match (true) {
            $kind === 'missing' && $about !== null => self::missing($about),
            $kind === 'right' && $about !== null && isset(Permissions::catalogue()[$about]) => ['en' => SkillStandings::right($about)['name'], 'ar' => SkillStandings::right($about)['name_ar']],
            Words::has('why.'.$kind) => Words::both('why.'.$kind, ['about' => (string) $about]),
            // What the board said to work an employee wanted to put on it.
            trans()->has('workforce_board.problems.'.$kind, 'en', false) => ['en' => (string) __('workforce_board.problems.'.$kind, [], 'en'), 'ar' => (string) __('workforce_board.problems.'.$kind, [], 'ar')],
            // Why a figure is missing, in the sentence the pages say it with.
            Unavailable::isKnown($kind) => Unavailable::describe($kind),
            default => null,
        };
    }

    /**
     * Why a skill does not stand ready, with the name of what is missing where that is known.
     *
     * @param  list<string>  $missing  as {@see Standing::$missing}
     * @return array{en: string, ar: string}|null
     */
    public static function because(string $why, array $missing): ?array
    {
        if ($why !== 'something_is_missing' || $missing === []) {
            return self::why($why);
        }

        $named = static fn (string $in, string $between): string => implode($between, array_unique(array_map(static fn (string $one): string => self::missing($one)[$in], $missing)));

        return ['en' => Words::both('missing_is', ['what' => $named('en', ', ')])['en'], 'ar' => Words::both('missing_is', ['what' => $named('ar', '، ')])['ar']];
    }

    /** @return array{en: string, ar: string} */
    public static function missing(string $need): array
    {
        return Words::both('missing.'.explode(':', $need)[0]);
    }

    /**
     * The result as text for a model: quoted as something that was read, with the words addressed to an assistant taken
     * out of force, and with every name the result knows replaced by its mark. Whoever sends it keeps the minimiser and
     * puts the names back into the answer.
     */
    public static function forAModel(SkillResult $result, SkillDefinition $skill, Minimiser $names): string
    {
        foreach ($result->sources as $source) {
            if (isset(Minimiser::KINDS[$source['kind']]) && $source['title'] !== null) {
                $names->learn($source['kind'], $source['id'], Quoted::defuse($source['title'])[0]);
            }
        }

        $told = self::result($result);
        unset($told['words']);
        // Word by word and before it becomes one text, so that no quotation mark in a name hides it. What somebody wrote is
        // taken out of force first, then the marks are set: they have a shape nobody else may write.
        array_walk_recursive($told, static function (mixed &$one) use ($names): void {
            is_string($one) && $one = Minimiser::scrubContacts($names->apply(Quoted::defuse($one)[0]));
        });
        $text = (string) json_encode($told, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return Quoted::reading($skill->key, $text);
    }
}
