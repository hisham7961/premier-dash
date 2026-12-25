<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Place;

use App\Domain\Workforce\Skills\Words;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What stands in the books of the invented company, told to whoever sets an exercise: the right answer is worked out from
 * these by hand. It is the same story the place of practice is built from, so the two cannot drift apart.
 */
final readonly class PracticeBooks
{
    /** @return list<array<string, mixed>> the companies an exercise may ask about. The neighbour is no such company. */
    public function told(CarbonImmutable $today, bool $isOfAGroup): array
    {
        $told = (require base_path(PlaceOfPractice::COMPANIES))($today);

        return array_map(self::company(...), array_values(array_intersect_key($told, $isOfAGroup ? ['practice' => 1, 'sister' => 1] : ['practice' => 1])));
    }

    /**
     * What a skill is asked with in an exercise of an office. Two days are asked as a month, because the books move with
     * the calendar; a record of the invented company has no number yet, and so nothing asks for one.
     *
     * @param  array<string, mixed>  $input
     * @return list<array{key: string, name: array{en: string, ar: string}, type: string, needed: bool, options: list<array{value: string, en: string, ar: string}>}>
     */
    public function asks(array $input): array
    {
        $fields = [];
        $needed = (array) ($input['required'] ?? []);

        foreach ((array) ($input['properties'] ?? []) as $key => $one) {
            $type = match (true) {
                $key === 'from' && isset($input['properties']['to']) => 'month',
                in_array($key, ['to', 'company', 'range'], true), preg_match('/(_id|_ids|^work|^study|^recording|^part)$/', (string) $key) === 1 => null,
                isset($one['enum']) => count(self::options($one['enum'])) === count($one['enum']) ? 'choice' : null,
                ($one['type'] ?? null) === 'integer' => 'number',
                ($one['type'] ?? null) === 'string' => ($one['format'] ?? null) === 'date' ? 'date' : 'text',
                default => null,
            };

            $type === null || $fields[] = [
                'key' => (string) $key, 'name' => Words::both('takes.'.($type === 'month' ? 'period' : (Words::has('takes.'.$key) ? $key : 'what'))), 'type' => $type, 'needed' => in_array($key, $needed, true),
                'options' => $type === 'choice' ? self::options($one['enum']) : [],
            ];
        }

        return $fields;
    }

    /**
     * @param  list<mixed>  $these
     * @return list<array{value: string, en: string, ar: string}> those that have a name in both languages
     */
    private static function options(array $these): array
    {
        return array_values(array_map(static fn (string $one): array => ['value' => $one] + Words::called($one), array_filter($these, static fn (mixed $one): bool => is_string($one) && Words::has('called.'.$one))));
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array<string, mixed>
     */
    private static function company(array $one): array
    {
        $rows = [];

        foreach ($one['story'] as $its) {
            $what = array_key_first(array_diff_key($its, ['on' => true]));
            $rows[] = self::row($one, (string) $what, $its[$what], $its['on']);

            foreach ($its[$what]['paid'] ?? [] as $on => $amount) {
                $rows[] = ['on' => $on, 'amount' => $amount, 'what' => self::say('paid', ['who' => $one['partners'][$its[$what]['to']]])];
            }
        }

        usort($rows, static fn (array $a, array $b): int => $a['on'] <=> $b['on']);

        return [
            'name' => ['en' => $one['name'], 'ar' => $one['name_ar']], 'currency' => $one['currency'], 'rows' => $rows,
            'products' => array_values(array_map(static fn (array $its): array => ['name' => $its['name'], 'code' => $its['code'], 'price' => $its['price'], 'cost' => $its['cost']], $one['products'])),
        ];
    }

    /**
     * @param  array<string, mixed>  $of
     * @param  array<string, mixed>  $its
     * @return array{on: string, amount: string|null, what: array{en: string, ar: string}}
     */
    private static function row(array $of, string $what, array $its, string $on): array
    {
        $who = $of['partners'][$its['from'] ?? $its['to'] ?? $its['who'] ?? ''] ?? '';
        $lines = $its['lines'] ?? (isset($its['product']) ? [[$its['product'], '1', $its['month']]] : []);
        $sum = array_reduce($lines, static fn (BigDecimal $so, array $line): BigDecimal => $so->plus(BigDecimal::of($line[1])->multipliedBy($line[2])), BigDecimal::zero())->toScale(3, RoundingMode::Unnecessary);
        $said = static fn (string $in): string => implode($in === 'ar' ? '، ' : ', ', array_map(static fn (array $line): string => self::say('line', ['count' => $line[1], 'product' => $of['products'][$line[0]]['name'], 'price' => $line[2]])[$in], $lines));

        return ['on' => $on, 'amount' => $its['amount'] ?? (string) $sum, 'what' => self::say($what, [
            'who' => $who, 'lines' => ['en' => $said('en'), 'ar' => $said('ar')], 'due' => (string) ($its['due'] ?? ''), 'planned' => $its['planned'] ?? '', 'received' => $its['received'] ?? '',
        ])];
    }

    /**
     * @param  array<string, string|array{en: string, ar: string}>  $with
     * @return array{en: string, ar: string}
     */
    private static function say(string $what, array $with): array
    {
        $in = static fn (string $language): string => (string) __('workforce_academy.words.practice.'.$what, array_map(static fn (string|array $one): string => is_array($one) ? $one[$language] : $one, $with), $language);

        return ['en' => $in('en'), 'ar' => $in('ar')];
    }
}
