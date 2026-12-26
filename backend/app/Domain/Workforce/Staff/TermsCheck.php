<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Access\Permissions;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Support\Redactor;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Domain\Workforce\Studio\WordsThatGive;
use App\Models\StrategyBrand;
use App\Models\WorkforceOffice;
use Brick\Math\BigDecimal;

/**
 * The one way terms get into a version: every word known, bounded and in its place, everybody and every brand named
 * in them of this office. Instructions are words for the model beside the rules. They are held to a length, and
 * what looks like a password or a key is refused, there and in every other text, as is what reads like a permission.
 */
final readonly class TermsCheck
{
    public const MOST_INSTRUCTIONS = 4000;

    private const MOST_LINE = 300;

    /** The most of each list. */
    private const MOST = [
        'duties' => 20, 'goals' => 12, 'skills' => 30, 'permissions' => 60, 'sources' => 6, 'may_begin' => 11, 'schedules' => 12, 'triggers' => 20, 'results' => 12, 'activities' => 20, 'brands' => 100,
    ];

    private const KEY = '/^[a-z][a-z0-9_.]{0,79}$/D';

    public function __construct(private SkillCatalogue $skills) {}

    /**
     * Terms over others: what is not named stays as it was.
     *
     * @param  array<string, mixed>  $given
     * @param  array<string, mixed>  $over
     * @return array{0: array<string, mixed>, 1: list<string>} whole terms, and what is wrong in the keys of `workforce_staff.problems`
     */
    public function over(array $given, array $over, WorkforceOffice $office): array
    {
        if (array_diff_key($given, Terms::UNSAID) !== []) {
            return [Terms::whole($over), ['term_not_known']];
        }

        $over = Terms::whole($over);
        $over['skills'] = $this->ofAnOfficeLike($office, $over['skills']);

        foreach (['limits', 'budget', 'model', 'review', 'training'] as $part) {
            if (is_array($given[$part] ?? null)) {
                if (array_diff_key($given[$part], Terms::UNSAID[$part]) !== []) {
                    return [$over, ['term_not_known']];
                }

                $given[$part] += $over[$part];
            }
        }

        $terms = array_replace($over, $given);
        $wrong = [];

        foreach (self::MOST as $list => $most) {
            if (! is_array($terms[$list]) || ! array_is_list($terms[$list]) || count($terms[$list]) > $most) {
                $wrong[] = 'list_too_long';
                $terms[$list] = [];
            }
        }

        foreach (Terms::UNSAID as $key => $unsaid) {
            $terms[$key] = $this->{'its'.str_replace('_', '', ucwords($key, '_'))}($terms[$key], $terms, $office, $wrong);
        }

        return [$terms, array_values(array_unique($wrong))];
    }

    /**
     * The skills of a role that somebody in this office can ever use. One that only a group has would hold an employee
     * of one company back for good: nobody can try it there. Whoever names one by hand is told so.
     *
     * @param  list<array{key: string, version: int|null}>  $skills
     * @return list<array{key: string, version: int|null}>
     */
    private function ofAnOfficeLike(WorkforceOffice $office, array $skills): array
    {
        return $office->isOfAGroup() ? $skills : array_values(array_filter($skills, fn (array $one): bool => $this->skills->get((string) $one['key'])?->definition()->isOnlyForAGroup() !== true));
    }

    /**
     * What a draft still lacks before it is tested, beside what is wrong in it.
     *
     * @param  array<string, mixed>  $terms
     * @return list<string>
     */
    public function lacking(array $terms): array
    {
        return array_keys(array_filter([
            'name_its_duties' => $terms['duties'] === [],
            'name_a_skill' => $terms['skills'] === [],
            'skill_is_not_there' => array_any($terms['skills'], fn (array $one): bool => $this->skills->get($one['key']) === null),
        ]));
    }

    /**
     * The skills with the version of today, which is the one that is tested and approved.
     *
     * @param  array<string, mixed>  $terms
     * @return array<string, mixed>
     */
    public function withVersions(array $terms): array
    {
        return ['skills' => array_map(fn (array $one): array => ['key' => $one['key'], 'version' => $this->skills->get($one['key'])?->definition()->version], $terms['skills'])] + $terms;
    }

    /** @param  list<string>  $wrong */
    private function itsDuties(array $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        return array_map(function (mixed $one) use (&$wrong): array {
            return $this->inWords($one, $wrong);
        }, $given);
    }

    private function itsGoals(array $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        return array_map(function (mixed $one) use (&$wrong): array {
            $measure = $one['measure'] ?? null;
            $target = $one['target'] ?? null;
            $wrong = [...$wrong, ...array_keys(array_filter([
                'measure_not_known' => $measure !== null && (! is_string($measure) || preg_match(self::KEY, $measure) !== 1),
                'target_not_a_number' => $target !== null && self::amount($target) === null,
            ]))];

            return $this->inWords($one, $wrong) + ['measure' => $measure, 'target' => $target === null ? null : self::amount($target)];
        }, $given);
    }

    private function itsInstructions(mixed $given, array $all, WorkforceOffice $office, array &$wrong): ?string
    {
        $said = is_string($given) ? trim($given) : null;

        return match (true) {
            $said === null || $said === '' => null,
            mb_strlen($said) > self::MOST_INSTRUCTIONS => $this->not('instructions_too_long', $wrong),
            self::holdsASecret($said) => $this->not('a_secret_in_the_words', $wrong),
            WordsThatGive::in($said) => $this->not('words_give_no_right', $wrong),
            default => $said,
        };
    }

    private function itsLanguage(mixed $given, array $all, WorkforceOffice $office, array &$wrong): string
    {
        return $this->oneOf($given, Terms::LANGUAGES, 'language_not_known', $wrong);
    }

    private function itsTone(mixed $given, array $all, WorkforceOffice $office, array &$wrong): string
    {
        return $this->oneOf($given, Terms::TONES, 'tone_not_known', $wrong);
    }

    private function itsSkills(array $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        $keys = array_map(static fn (mixed $one): mixed => is_array($one) ? ($one['key'] ?? null) : $one, $given);

        if (array_any($keys, static fn (mixed $key): bool => ! is_string($key) || preg_match(self::KEY, $key) !== 1)) {
            $this->not('skill_not_known', $wrong);

            return [];
        }

        // Whichever version it had, a draft goes by the one of the day it is handed in.
        return array_map(static fn (string $key): array => ['key' => $key, 'version' => null], array_values(array_unique($keys)));
    }

    private function itsPermissions(array $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        $wrong = [...$wrong, ...array_keys(array_filter([
            'permission_not_known' => array_any($given, static fn (mixed $one): bool => ! in_array($one, Permissions::all(), true)),
            'permission_is_for_people_only' => array_any($given, static fn (mixed $one): bool => ! in_array($one, RightsOfEmployees::MAY_HOLD, true)),
        ]))];

        return self::each($given);
    }

    private function itsSources(array $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        return $this->someOf($given, Terms::SOURCES, 'source_not_known', $wrong);
    }

    private function itsLevel(mixed $given, array $all, WorkforceOffice $office, array &$wrong): int
    {
        return $this->oneOf($given, [1, 2, 3, 4], 'level_not_known', $wrong);
    }

    private function itsMayBegin(array $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        if ($given !== [] && $all['level'] < Terms::BEGINS_FROM) {
            $this->not('begins_nothing_at_this_level', $wrong);
        }

        return $this->someOf($given, Terms::MAY_BEGIN, 'act_not_known', $wrong);
    }

    private function itsLimits(mixed $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        $most = Terms::ceilings();
        $given = is_array($given) ? $given : [];

        // Nought is a limit where nothing at all may be handed on, read or spent. Work itself takes one of each.
        if (array_any(Terms::LIMITS, static fn (string $one): bool => ($given[$one] ?? null) !== null
            && (! is_int($given[$one]) || $given[$one] < (in_array($one, ['at_once', 'attempts', 'seconds'], true) ? 1 : 0) || $given[$one] > $most[$one]))) {
            $this->not('limit_out_of_bounds', $wrong);

            return Terms::UNSAID['limits'];
        }

        return ['at_once' => $given['at_once'] ?? 1] + $given;
    }

    private function itsBudget(mixed $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        $given = is_array($given) ? $given : [];
        $amounts = array_map(static fn (string $of): ?string => ($given[$of] ?? null) === null ? null : self::amount($given[$of]), ['run' => 'run', 'day' => 'day', 'month' => 'month']);
        $set = array_values(array_filter($amounts, static fn (?string $one): bool => $one !== null));
        $currency = $given['currency'] ?? null;

        $problems = array_keys(array_filter([
            'budget_not_an_amount' => count($set) !== count(array_filter([$given['run'] ?? null, $given['day'] ?? null, $given['month'] ?? null], static fn (mixed $one): bool => $one !== null)),
            'budget_without_currency' => $set !== [] && (! is_string($currency) || preg_match('/^[A-Z]{3}$/D', $currency) !== 1),
            'budget_out_of_order' => array_any(array_keys(array_slice($set, 1)), static fn (int $at): bool => BigDecimal::of($set[$at])->isGreaterThan($set[$at + 1])),
        ]));
        $wrong = [...$wrong, ...$problems];

        return $problems === [] && $set !== [] ? $amounts + ['currency' => $currency] : Terms::UNSAID['budget'];
    }

    private function itsModel(mixed $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        $allowed = is_array($given['allowed'] ?? null) ? array_values($given['allowed']) : [];

        if (count($allowed) > 20 || array_any($allowed, static fn (mixed $one): bool => ! is_string($one) || preg_match('/^[a-z0-9][\w.:\/-]{0,99}$/iD', $one) !== 1)) {
            $this->not('model_not_known', $wrong);
            $allowed = [];
        }

        return ['policy' => $this->oneOf($given['policy'] ?? null, Terms::MODELS, 'model_not_known', $wrong), 'allowed' => self::each($allowed)];
    }

    private function itsSchedules(array $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        $holds = array_column($all['skills'], 'key');

        foreach ($given as $one) {
            $on = $one['on'] ?? null;
            $understood = is_array($one) && array_diff(array_keys($one), ['key', 'every', 'at', 'on', 'skill']) === []
                && is_string($one['key'] ?? null) && preg_match(self::KEY, $one['key']) === 1
                && in_array($one['every'] ?? null, Terms::RHYTHMS, true)
                && is_string($one['at'] ?? null) && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $one['at']) === 1
                // Every month has a twenty-eighth.
                && match ($one['every']) {
                    'week' => is_int($on) && $on >= 1 && $on <= 7,
                    'month', 'quarter' => is_int($on) && $on >= 1 && $on <= 28,
                    default => $on === null,
                }
            && (($one['skill'] ?? null) === null || in_array($one['skill'], $holds, true));

            if (! $understood) {
                $this->not('schedule_not_understood', $wrong);

                return [];
            }
        }

        if (count(array_unique(array_column($given, 'key'))) !== count($given) || ($given !== [] && $all['level'] < 2)) {
            $this->not($all['level'] < 2 ? 'begins_nothing_at_this_level' : 'schedule_not_understood', $wrong);
        }

        return array_map(static fn (array $one): array => ['key' => $one['key'], 'every' => $one['every'], 'at' => $one['at'], 'on' => $one['on'] ?? null, 'skill' => $one['skill'] ?? null], $given);
    }

    private function itsTriggers(array $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        if (array_any($given, static fn (mixed $one): bool => ! is_string($one) || ! TriggerCatalogue::isKnown($one))) {
            $this->not('trigger_not_understood', $wrong);

            return [];
        }

        if ($given !== [] && $all['level'] < 2) {
            $this->not('begins_nothing_at_this_level', $wrong);
        }

        return self::each($given);
    }

    private function itsResults(array $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        foreach ($given as $one) {
            $to = $one['to'] ?? null;

            if (! is_array($one) || ! in_array($one['kind'] ?? null, Terms::RESULTS, true) || ! (is_int($to) || in_array($to, Terms::RECIPIENTS, true))) {
                $this->not('result_not_understood', $wrong);

                return [];
            }

            if (is_int($to) && OfficesInReach::person($to, (int) $office->id) === null) {
                $this->not('person_is_not_here', $wrong);
            }
        }

        return array_map(static fn (array $one): array => ['kind' => $one['kind'], 'to' => $one['to']], $given);
    }

    private function itsReview(mixed $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        $review = [];

        foreach (array_keys(Terms::UNSAID['review']) as $risk) {
            $review[$risk] = $this->oneOf($given[$risk] ?? null, Terms::REVIEWS, 'review_not_known', $wrong);
        }

        if (! in_array($review['sensitive'], ['person', 'qualified'], true)) {
            $this->not('sensitive_work_is_looked_at_by_a_person', $wrong);
        }

        return $review;
    }

    private function itsEscalateTo(mixed $given, array $all, WorkforceOffice $office, array &$wrong): string|int
    {
        if (is_int($given)) {
            return OfficesInReach::person($given, (int) $office->id) === null ? $this->not('person_is_not_here', $wrong) ?? 'responsible' : $given;
        }

        return $this->oneOf($given, ['manager', 'responsible'], 'person_is_not_here', $wrong);
    }

    private function itsTraining(mixed $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        $required = is_array($given['required'] ?? null) ? array_values($given['required']) : [];

        if (count($required) > 50 || array_any([...$required, ...array_filter([$given['curriculum'] ?? null])], static fn (mixed $one): bool => ! is_string($one) || preg_match(self::KEY, $one) !== 1)) {
            $this->not('training_not_understood', $wrong);

            return Terms::UNSAID['training'];
        }

        return ['curriculum' => $given['curriculum'] ?? null, 'required' => self::each($required)];
    }

    private function itsActivities(array $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        return $this->someOf($given, ActivityRegistry::keys(), 'activity_not_known', $wrong);
    }

    private function itsBrands(array $given, array $all, WorkforceOffice $office, array &$wrong): array
    {
        $given = self::each($given);

        if (array_any($given, static fn (mixed $one): bool => ! is_int($one))
            || ($given !== [] && StrategyBrand::query()->whereIn('legal_entity_id', $office->companyIds())->whereKey($given)->count() !== count($given))) {
            $this->not('brand_is_not_here', $wrong);

            return [];
        }

        return $given;
    }

    /**
     * A line in one language or in both. Where one is missing it stays empty, and the other is shown in its place.
     *
     * @param  list<string>  $wrong
     * @return array{en: string|null, ar: string|null}
     */
    private function inWords(mixed $one, array &$wrong): array
    {
        $said = array_map(static fn (string $language): ?string => is_string($one[$language] ?? null) && trim($one[$language]) !== '' ? trim($one[$language]) : null, ['en' => 'en', 'ar' => 'ar']);
        $text = implode("\n", array_filter($said));

        match (true) {
            $text === '' => $this->not('line_without_words', $wrong),
            max(array_map(mb_strlen(...), array_filter($said))) > self::MOST_LINE => $this->not('line_too_long', $wrong),
            self::holdsASecret($text) => $this->not('a_secret_in_the_words', $wrong),
            WordsThatGive::in($text) => $this->not('words_give_no_right', $wrong),
            default => null,
        };

        return $said;
    }

    public static function holdsASecret(string $text): bool
    {
        return Redactor::string($text) !== $text;
    }

    /** @param  list<string>  $wrong */
    private function not(string $problem, array &$wrong): null
    {
        $wrong[] = $problem;

        return null;
    }

    /** @param  list<string>  $wrong */
    private function oneOf(mixed $given, array $known, string $problem, array &$wrong): string|int
    {
        return in_array($given, $known, true) ? $given : $this->not($problem, $wrong) ?? $known[0];
    }

    /** @param  list<string>  $wrong */
    private function someOf(array $given, array $known, string $problem, array &$wrong): array
    {
        if (array_any($given, static fn (mixed $one): bool => ! in_array($one, $known, true))) {
            $this->not($problem, $wrong);
        }

        return array_values(array_filter(self::each($given), static fn (mixed $one): bool => in_array($one, $known, true)));
    }

    private static function each(array $given): array
    {
        return array_values(array_unique($given, SORT_REGULAR));
    }

    /** An amount or a number in plain digits, below a million million and never negative, or null where it is not one. */
    private static function amount(mixed $given): ?string
    {
        $written = is_int($given) || is_string($given) ? (string) $given : '';

        return preg_match('/^\d{1,12}(?:\.\d{1,6})?$/D', $written) === 1 ? (string) BigDecimal::of($written) : null;
    }
}
