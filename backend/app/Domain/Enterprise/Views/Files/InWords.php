<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Files;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Strategy\Said;
use App\Domain\Support\Figures;
use Carbon\CarbonImmutable;

/** What stands in one cell of a file, in one language: the same figure as on the page, with its currency or unit, and never a nought for what is not known. */
final readonly class InWords
{
    public function __construct(public string $locale) {}

    /** @param  array<string, mixed>  $with */
    public function say(string $what, array $with = []): string
    {
        return Said::of('enterprise_ground.file.'.$what, $with)->in($this->locale);
    }

    /** @param  Said|string|array{en?: string, ar?: string}|null  $words */
    public function words(mixed $words): ?string
    {
        return match (true) {
            $words instanceof Said => $words->in($this->locale),
            is_array($words) => $words[$this->locale] ?? $words['en'] ?? null,
            default => $words === null ? null : (string) $words,
        };
    }

    /** @param  ?string  $said  the currency that stands in the heading of the column already */
    public function figure(?Metric $figure, ?string $said = null): ?string
    {
        if ($figure === null) {
            return null;
        }

        if ($figure->isRange()) {
            return $this->say('between', ['low' => $this->amount((string) $figure->lowDecimal(), $figure, $said), 'high' => $this->amount((string) $figure->highDecimal(), $figure, $said)]);
        }

        if (! $figure->isAvailable()) {
            $why = $figure->explained()[$this->locale] ?? null;

            return $this->say('not_known').($why === null || $why === '' ? '' : ': '.$why);
        }

        $written = $this->amount((string) $figure->decimal(), $figure, $said);

        return $figure->isEstimated() ? $this->say('about', ['value' => $written]) : $written;
    }

    /** The one currency a column of figures is in, so that it stands once in its heading and each cell is a number. */
    public static function currencyOf(?Metric ...$figures): ?string
    {
        $all = array_values(array_unique(array_map(static fn (Metric $one): ?string => self::codeOf($one), array_filter($figures, static fn (?Metric $one): bool => $one !== null && ($one->isAvailable() || $one->isRange())))));

        return count($all) === 1 ? $all[0] : null;
    }

    public function tone(?string $tone): ?string
    {
        return $tone === null ? null : $this->say('tones.'.$tone);
    }

    public function moment(?string $at): ?string
    {
        return $at === null ? null : CarbonImmutable::parse($at)->timezone(BusinessTime::zone())->format('Y-m-d H:i');
    }

    public function cell(Column $column, mixed $cell, ?string $said = null): ?string
    {
        return match (true) {
            $cell === null => null,
            $cell instanceof Metric => $this->figure($cell, $said),
            $column->type === Column::STATE => $this->words($cell['said'] ?? null),
            $column->type === Column::MOMENT => $this->moment((string) $cell),
            default => $this->words($cell),
        };
    }

    public static function headed(string $title, ?string $currency): string
    {
        return $currency === null ? $title : $title.' ('.$currency.')';
    }

    private static function codeOf(Metric $figure): ?string
    {
        return $figure->jsonSerialize()['currency'] ?? null;
    }

    private function amount(string $value, Metric $figure, ?string $said): string
    {
        $told = $figure->jsonSerialize();
        $unit = $told['meta']['unit'] ?? null;
        $currency = $told['currency'] ?? null;

        return match (true) {
            is_string($unit) => Said::of('enterprise_ground.units.'.$unit, ['value' => $value])->in($this->locale),
            $currency !== null && $currency !== $said => (string) Figures::money($value, $currency),
            default => $value,
        };
    }
}
