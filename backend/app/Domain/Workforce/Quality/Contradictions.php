<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Work\WorkResult;
use App\Models\Scopes\OfficeNeedsScope;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOffice;
use Brick\Math\BigDecimal;

/**
 * Results that count and give the same figure otherwise: the same key, basis, currency and day, asked with the same
 * period, companies and input. Nothing is decided here and no figure is taken for another.
 */
final class Contradictions
{
    /** Older than this nobody rests on it any more. */
    private const DAYS = 60;

    /** @return list<array{deliverable: int, key: string}> the results of this office that say otherwise, each once, with the first figure it is about */
    public static function of(WorkforceDeliverable $made, WorkforceOffice $office): array
    {
        $its = self::figures($made->result());

        if ($its === []) {
            return [];
        }

        $asked = self::question($made->content['asked'] ?? []);
        $found = [];
        // Whatever its reader holds: they are told that there is another, and see it only with its own rights.
        $others = WorkforceDeliverable::query()->whateverItNeeds()->where('office_id', $office->id)->where('state', WorkforceDeliverable::PASSED)->where('order_id', '<>', $made->order_id)->whereHas('order', static fn ($its) => $its->withoutGlobalScope(OfficeNeedsScope::class)->whereNull('private_to'))
            ->where('created_at', '>=', now()->subDays(self::DAYS))
            ->where(static function ($any) use ($its): void {
                foreach (array_unique(array_map(static fn (string $name): string => explode('|', $name)[0], array_keys($its))) as $key) {
                    $any->orWhereRaw("content->'figures' @> ?::jsonb", [json_encode([['key' => $key]], JSON_THROW_ON_ERROR)]);
                }
            })->orderByDesc('id')->limit(50)->get();

        foreach ($others as $other) {
            if (self::question($other->content['asked'] ?? []) !== $asked) {
                continue;
            }

            foreach (self::figures($other->result()) as $name => $value) {
                if (isset($its[$name]) && ! BigDecimal::of($its[$name])->isEqualTo($value)) {
                    $found[] = ['deliverable' => (int) $other->id, 'key' => explode('|', $name)[0]];

                    break;
                }
            }
        }

        return $found;
    }

    /**
     * Where two results give the same figure otherwise, side by side.
     *
     * @return list<array{key: string, label: array{en: string, ar: string}, as_of: string|null, currency: string|null, unit: string|null, this: string, other: string}>
     */
    public static function sideBySide(WorkResult $one, WorkResult $other): array
    {
        $theirs = self::figures($other);
        $out = [];

        foreach ($one->figures as ['figure' => $figure]) {
            $there = $theirs[self::nameOf($figure)] ?? null;

            if ($figure->value !== null && $there !== null && ! BigDecimal::of($figure->value)->isEqualTo($there)) {
                $out[self::nameOf($figure)] = ['key' => $figure->key, 'label' => $figure->label, 'as_of' => $figure->asOf, 'currency' => $figure->currency, 'unit' => $figure->unit, 'this' => $figure->value, 'other' => $there];
            }
        }

        return array_values($out);
    }

    /** @return array<string, string> the amounts by what they are of */
    private static function figures(WorkResult $result): array
    {
        $out = [];

        foreach ($result->figures as ['figure' => $figure]) {
            if ($figure->value !== null && $figure->asOf !== null && ! $figure->estimated) {
                $out[self::nameOf($figure)] = $figure->value;
            }
        }

        return $out;
    }

    private static function nameOf(Figure $one): string
    {
        return implode('|', [$one->key, $one->basis, $one->currency, $one->unit, $one->asOf]);
    }

    /** What was asked, as far as it changes a figure. @return array<string, mixed> */
    private static function question(array $asked): array
    {
        $companies = $asked['companies'] ?? [];
        sort($companies);
        $input = array_intersect_key($asked['input'] ?? [], array_flip(['activity', 'records', 'choices', 'skill']));
        ksort($input);

        return ['period' => $asked['period'] ?? null, 'companies' => $companies, 'input' => $input];
    }
}
