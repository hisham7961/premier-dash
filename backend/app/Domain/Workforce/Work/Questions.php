<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Support\Reading\Folded;
use App\Models\WorkforceOrder;
use App\Models\WorkforceOrderNote;
use App\Models\WorkforceRun;

/**
 * What a run asks before it can go on, and how an answer is read. An answer is a value of the field that was asked
 * for; one that is not is asked for again and never bent into something near it.
 */
final class Questions
{
    /** The kind of work itself, where the order does not say it. */
    public const METHOD = 'method';

    /**
     * @param  list<array<string, mixed>>  $fields  as {@see Fields} tells them
     * @return array{fields: list<array<string, mixed>>}
     */
    public static function of(array $fields): array
    {
        return ['fields' => $fields];
    }

    /**
     * @param  list<Method>  $among
     * @return array<string, mixed> the field for the kind of work
     */
    public static function whichWork(array $among): array
    {
        return ['name' => self::METHOD, 'label' => Fields::words('fields.method', 'method'), 'type' => 'choice', 'is_needed' => true,
            'choices' => array_map(static fn (Method $one): array => ['value' => $one->key, 'label' => $one->names], $among)];
    }

    /**
     * The question as a person reads it on a page that shows only words.
     *
     * @param  list<array<string, mixed>>  $fields
     */
    public static function inWords(array $fields): string
    {
        $in = static function (string $locale) use ($fields): string {
            $names = array_map(static fn (array $one): string => $one['label'][$locale].($one['choices'] === null || count($one['choices']) > 12 ? '' : ' ('.implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (array $of): string => $of['label'][$locale], $one['choices'])).')'), $fields);

            return (string) __('workforce_work.asks', ['fields' => implode($locale === 'ar' ? '، ' : ', ', $names)], $locale);
        };

        return $in('ar')."\n".$in('en');
    }

    /**
     * What was answered to the last question of an order, by field: what a form said, or what stands in the words.
     *
     * @return array<string, mixed>
     */
    public static function answered(WorkforceOrder $order, ?WorkforceRun $asked): array
    {
        if ($asked === null || $asked->asks === null || $asked->outcome !== WorkforceRun::NEEDS_ANSWER) {
            return [];
        }

        $words = WorkforceOrderNote::query()->where('order_id', $order->id)->where('kind', WorkforceOrderNote::ANSWER)->where('created_at', '>=', $asked->ended_at)->orderByDesc('id')->value('said');
        $fields = $asked->asks['fields'] ?? [];

        // Several at once in free words would be a guess which is which.
        return $words === null || count($fields) !== 1 ? [] : self::read($fields[0], (string) $words);
    }

    /**
     * What a form sends, held to what was asked.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $given
     * @return array{0: array<string, mixed>, 1: list<string>} what was said, and the names of what does not fit
     */
    public static function form(array $fields, array $given): array
    {
        $said = [];
        $wrong = array_diff(array_keys($given), array_column($fields, 'name'));

        foreach ($fields as $field) {
            $value = $given[$field['name']] ?? null;
            $read = is_array($value) ? ($field['type'] === 'list' && array_is_list($value) && $value !== [] ? [$field['name'] => $value] : []) : ($value === null ? [] : self::read($field, is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value));
            $read === [] ? $wrong[] = $field['name'] : $said += $read;
        }

        return [$said, array_values(array_unique($wrong))];
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    private static function read(array $field, string $words): array
    {
        $words = trim($words);
        $same = static fn (string $one): string => mb_strtolower(Folded::text(trim($one)));
        $value = match ($field['type']) {
            'choice' => array_find($field['choices'] ?? [], static fn (array $one): bool => in_array($same($words), [$same((string) $one['value']), $same($one['label']['en']), $same($one['label']['ar'])], true))['value'] ?? null,
            'day' => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $words, $of) === 1 && checkdate((int) $of[2], (int) $of[3], (int) $of[1]) ? $words : null,
            'number' => preg_match('/^\d{1,12}$/D', $figure = trim(Folded::text($words))) === 1 ? (int) $figure : null,
            'yes_or_no' => ['yes' => true, 'no' => false, 'نعم' => true, 'لا' => false][mb_strtolower($words)] ?? null,
            'list' => array_values(array_filter(array_map(trim(...), preg_split('/[,،\n]+/u', $words) ?: []))) ?: null,
            default => $words === '' ? null : mb_substr($words, 0, 4000),
        };

        return $value === null ? [] : [$field['name'] => $value];
    }
}
