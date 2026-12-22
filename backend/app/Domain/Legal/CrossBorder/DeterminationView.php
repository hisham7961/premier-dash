<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Legal\Rules\RecordQuestion;
use App\Domain\Legal\Rules\RuleName;
use App\Models\CrossBorderDetermination;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use Illuminate\Support\Collection;

/**
 * A stored answer as a reader sees it: what it says, why it is not settled, and what it rests on.
 *
 * Names of rules and countries are read when it is shown and the rest comes from the row, so an old
 * answer keeps the versions it was given under and never borrows a newer one's wording.
 */
final class DeterminationView
{
    /**
     * @param  iterable<CrossBorderDetermination>  $rows
     * @return list<array<string, mixed>>
     */
    public static function many(iterable $rows): array
    {
        $rows = collect($rows);
        $rules = LegalRuleVersion::query()->with('rule')
            ->whereKey($rows->pluck('rule_version_ids')->flatten()->unique()->all())->get()->keyBy('id');
        $places = self::places();
        $contested = self::contestedIn($rows);

        return $rows->map(static fn (CrossBorderDetermination $row): array => self::one($row, $rules, $places, $contested))->values()->all();
    }

    /**
     * Only why these answers are not settled, for a page that counts them.
     *
     * @param  Collection<int, CrossBorderDetermination>  $rows
     * @return list<array{key: string, names: list<string>, text: string, text_ar: string}>
     */
    public static function whyNotSettled(Collection $rows): array
    {
        $places = self::places();
        $contested = self::contestedIn($rows);

        return $rows->flatMap(static fn (CrossBorderDetermination $row): array => self::reasons(
            $row->result['reasons'] ?? [], $places, self::named($row->case_put, $contested),
        ))->all();
    }

    /** @return Collection<int, Jurisdiction> */
    private static function places(): Collection
    {
        return Jurisdiction::query()->get(['id', 'code', 'country_code', 'level', 'name', 'name_ar'])->keyBy('id');
    }

    /**
     * The rules two versions of which claimed the day of any of these answers, by the first of the two.
     *
     * @param  Collection<int, CrossBorderDetermination>  $rows
     * @return Collection<int, LegalRuleVersion>
     */
    private static function contestedIn(Collection $rows): Collection
    {
        $ids = $rows->flatMap(static fn (CrossBorderDetermination $row): array => array_column($row->case_put['ambiguous'] ?? [], 'version_ids'))
            ->map(static fn (array $versions): int => (int) $versions[0])->unique();

        return $ids->isEmpty() ? collect() : LegalRuleVersion::query()->with('rule')->whereKey($ids->all())->get()->keyBy('id');
    }

    /**
     * What those of one answer are called, by the key its reasons have them under.
     *
     * @param  array<string, mixed>  $case
     * @param  Collection<int, LegalRuleVersion>  $contested
     * @return array<string, array{0: string, 1: string}>
     */
    private static function named(array $case, Collection $contested): array
    {
        $named = [];

        foreach ($case['ambiguous'] ?? [] as $clash) {
            $rule = $contested->get((int) $clash['version_ids'][0])?->rule;
            $named[$clash['rule_key']] = RuleName::of($rule ?? $clash);
        }

        return $named;
    }

    /**
     * @param  Collection<int, LegalRuleVersion>  $rules
     * @param  Collection<int, Jurisdiction>  $places
     * @param  Collection<int, LegalRuleVersion>  $contested
     * @return array<string, mixed>
     */
    private static function one(CrossBorderDetermination $row, Collection $rules, Collection $places, Collection $contested): array
    {
        $case = $row->case_put;
        $result = $row->result;
        $deciding = $result['rule_version_ids'] ?? array_filter([$result['rule_version_id'] ?? null]);
        $reviewer = $row->reviewer_permission === null ? null : Permissions::catalogue()[$row->reviewer_permission] ?? null;

        return [
            'id' => (int) $row->id,
            'question' => $row->question,
            'about' => ['type' => $row->subject_type, 'id' => (int) $row->subject_id],
            'status' => $row->status,
            'outcome' => $row->outcome,
            'jurisdiction_id' => $row->jurisdiction_id === null ? null : (int) $row->jurisdiction_id,
            'jurisdiction' => self::place($places->get((int) $row->jurisdiction_id)),
            'rule_version_id' => $deciding === [] ? null : (int) array_values($deciding)[0],
            'treaty_version_id' => $row->treaty_version_id === null ? null : (int) $row->treaty_version_id,
            'reasons' => self::reasons($result['reasons'] ?? [], $places, self::named($case, $contested)),
            'reviewer' => $reviewer === null ? null : [
                'permission' => $row->reviewer_permission, 'label' => $reviewer[1], 'label_ar' => $reviewer[2],
            ],
            'rules' => array_map(static fn (array $asked): array => self::rule($asked, $rules, $places), $case['asked']),
            'facts_used' => self::factsUsed($case),
            'as_of' => $row->as_of->toDateString(),
            // The first day a supplier's claim to a treaty's rate is made for.
            'covers_from' => $case['covers_from'] ?? null,
            'determined_at' => $row->determined_at->toIso8601String(),
            'engine_version' => $row->engine_version,
            'is_current' => $row->superseded_by_id === null,
            'conclusion' => $row->conclusion === null ? null : [
                'says' => $row->conclusion, 'why' => $row->conclusion_note, 'on' => $row->concluded_at?->toIso8601String(),
            ],
        ];
    }

    /**
     * Each reason as a sentence, with the fields, the countries and the rules it names put into words.
     *
     * @param  list<array{key: string, names?: list<string>}>  $reasons
     * @param  Collection<int, Jurisdiction>  $places
     * @param  array<string, array{0: string, 1: string}>  $rules  what each rule is called, by its key
     * @return list<array{key: string, names: list<string>, text: string, text_ar: string}>
     */
    public static function reasons(array $reasons, Collection $places, array $rules = []): array
    {
        return array_map(static function (array $reason) use ($places, $rules): array {
            $names = array_values($reason['names'] ?? []);
            $say = static fn (string $locale): string => (string) __('legal_cross_border.reasons.'.$reason['key'], [
                'names' => implode($locale === 'ar' ? '، ' : ', ', array_map(
                    static fn (string $name): string => $rules[$name][$locale === 'ar' ? 1 : 0] ?? self::inWords($name, $places, $locale), $names,
                )),
            ], $locale);

            return ['key' => $reason['key'], 'names' => $names, 'text' => $say('en'), 'text_ar' => $say('ar')];
        }, $reasons);
    }

    /** @return array{id: int, code: string, name: string, name_ar: string|null}|null */
    public static function place(?Jurisdiction $jurisdiction): ?array
    {
        return $jurisdiction === null ? null : [
            'id' => (int) $jurisdiction->id, 'code' => $jurisdiction->code,
            'name' => $jurisdiction->name, 'name_ar' => $jurisdiction->name_ar,
        ];
    }

    /**
     * What was read, field by field, and the row it came from.
     *
     * A value that is masked everywhere else is named here by its row and says that it is masked.
     *
     * @param  array<string, mixed>  $case
     * @return list<array{field: string, value: mixed, masked: bool, table: string|null, id: int|null}>
     */
    private static function factsUsed(array $case): array
    {
        $sources = $case['sources'] ?? [];
        $used = [];

        foreach ($case['recorded'] ?? [['values' => $case['values'] ?? [], 'table' => null, 'id' => null]] as $record) {
            foreach ($record['values'] as $field => $value) {
                if ($value !== null) {
                    $used[] = [
                        'field' => $field, 'value' => $value, 'masked' => false,
                        'table' => $sources[$field]['table'] ?? $record['table'],
                        'id' => $sources[$field]['id'] ?? $record['id'],
                    ];
                }
            }
        }

        foreach ($sources as $field => $source) {
            if (RecordAttribute::isProtected($field)) {
                $used[] = ['field' => $field, 'value' => null, 'masked' => true, 'table' => $source['table'], 'id' => $source['id']];
            }
        }

        return $used;
    }

    /**
     * @param  array<string, mixed>  $asked
     * @param  Collection<int, LegalRuleVersion>  $rules
     * @param  Collection<int, Jurisdiction>  $places
     * @return array<string, mixed>
     */
    private static function rule(array $asked, Collection $rules, Collection $places): array
    {
        $version = $rules->get($asked['rule_version_id']);

        return [
            'rule_version_id' => $asked['rule_version_id'],
            'title' => $version?->rule?->title,
            'title_ar' => $version?->rule?->title_ar,
            'version_label' => $version?->version_label,
            'jurisdiction' => self::place($places->get($asked['jurisdiction_id'])),
            'answer' => $asked['answer'],
            'says' => $version?->outcome['answer'] ?? $version?->outcome['rate'] ?? null,
            'names' => $version?->outcome['names'] ?? null,
            'about' => $asked['about'] ?? null,
            'gaps' => RecordQuestion::explain($asked['gaps']),
        ];
    }

    /** @param  Collection<int, Jurisdiction>  $places */
    private static function inWords(string $name, Collection $places, string $locale): string
    {
        $key = 'legal_cross_border.fields.'.$name;
        $words = __($key, [], $locale);

        if (is_string($words) && $words !== $key) {
            return $words;
        }

        $place = $places->first(static fn (Jurisdiction $one): bool => $one->level === 'country' && $one->country_code === $name);

        return $place?->displayName($locale) ?? $name;
    }
}
