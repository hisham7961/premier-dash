<?php

declare(strict_types=1);

namespace App\Http\Resources\Strategy;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Evidence\EvidenceRead;
use App\Domain\Strategy\Said;
use App\Models\StrategyEvidence;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * What a record rests on as both clients draw it: `EvidenceList` on the web and on the phone.
 *
 * Every piece answers with this and with nothing of its own, so that one kind of evidence reads the
 * same wherever it stands. Of the kept source only what a person can read goes out: no numbers of
 * companies, no method by its internal name, no version of an engine.
 */
final class EvidenceAnswer
{
    /**
     * @param  array<int, string>  $addresses  the public address of a page by the number of its version, where the piece knows it
     * @return array{rows: list<array<string, mixed>>, withheld: bool}
     */
    public static function of(EvidenceRead $read, array $addresses = []): array
    {
        $names = User::query()->withTrashed()->whereKey(
            $read->rows->where('kind', EvidenceKind::STATEMENT)->map(static fn (StrategyEvidence $one): mixed => $one->source['by'] ?? null)->filter(static fn (mixed $by): bool => is_int($by))->unique()->all(),
        )->pluck('name', 'id')->all();

        return [
            'rows' => $read->rows->map(static fn (StrategyEvidence $one): array => self::row($one, $names, $addresses))->values()->all(),
            'withheld' => $read->withheld,
        ];
    }

    /**
     * Whether what a page gave is a mark for machines, `in_stock`, and no words of it. The sentence beside it says it.
     *
     * @param  array<string, mixed>  $source
     */
    private static function isAMark(array $source): bool
    {
        return ($source['text'] ?? null) === ($source['read_as'] ?? null) && preg_match('/^[a-z]+(_[a-z]+)+$/', (string) ($source['text'] ?? '')) === 1;
    }

    /**
     * @param  array<int, string>  $names
     * @param  array<int, string>  $addresses
     * @return array<string, mixed>
     */
    private static function row(StrategyEvidence $one, array $names, array $addresses): array
    {
        $source = $one->source;

        return [
            'id' => $one->id,
            'kind' => $one->kind,
            // Both belong to the link. Evidence that is only chosen from is linked to nothing yet.
            'role' => $one->getAttributes()['role'] ?? null,
            'said' => $one->said === null ? null : Said::fromKept($one->said),
            'source' => self::source($one->kind, $source, $names),
            // Copied from a page or typed by a person, and always shown as a quotation.
            'quote' => in_array($one->kind, [EvidenceKind::PUBLIC_OBSERVATION, EvidenceKind::STATEMENT], true) && is_string($source['text'] ?? null) && ! self::isAMark($source) ? $source['text'] : null,
            'page' => $one->kind === EvidenceKind::DOCUMENT ? $source['page'] ?? null : null,
            'address' => $one->kind === EvidenceKind::PUBLIC_OBSERVATION ? $addresses[$source['version_id'] ?? 0] ?? null : null,
            'standing' => $one->standing,
            'confidence' => $one->confidence === null ? null : Confidence::fromKept($one->confidence),
            'value' => self::written($one->value, $one->currency),
            'unit' => $one->unit,
            'currency' => $one->currency,
            // Where the books of the company are several, what each of them says by itself.
            'parts' => array_map(static fn (array $part): array => self::part((string) ($part['name'] ?? ''), Metric::fromKept($part['metric'])), $one->kind === EvidenceKind::INTERNAL_FIGURE ? $source['parts'] ?? [] : []),
            'place' => $one->place,
            'happened_from' => $one->happened_from?->toDateString(),
            'happened_to' => $one->happened_to?->toDateString(),
            'published_on' => $one->published_on?->toDateString(),
            'observed_at' => $one->observed_at?->toIso8601String(),
            'fresh_until' => $one->fresh_until?->toDateString(),
            'limitations' => Said::allFromKept($one->limitations),
            'stale' => $one->getAttributes()['stale'] ?? null,
        ];
    }

    /** @return array{name: string, value: string|null, currency: string|null, why: Said|null} */
    private static function part(string $name, Metric $metric): array
    {
        return ['name' => $name, 'value' => self::written($metric->decimal(), $metric->money()?->currency), 'currency' => $metric->money()?->currency, 'why' => EvidenceDraft::doubt($metric)];
    }

    /** The digits that were read, and not the noughts the column fills up with. An amount keeps the places of its currency. */
    private static function written(?string $value, ?string $currency): ?string
    {
        if ($value === null) {
            return null;
        }

        $read = BigDecimal::of($value)->strippedOfTrailingZeros();

        return (string) $read->toScale(max(0, $read->getScale(), $currency === null ? 0 : CurrencyPrecision::for($currency)));
    }

    /**
     * @param  array<string, mixed>  $source
     * @param  array<int, string>  $names
     * @return array{text: string, text_ar: string}|null
     */
    private static function source(string $kind, array $source, array $names): ?array
    {
        $by = $source['by'] ?? null;
        $metric = $source['metric'] ?? null;

        return match (true) {
            $kind === EvidenceKind::INTERNAL_FIGURE && is_string($metric) && MetricRegistry::has($metric) => ['text' => MetricRegistry::get($metric)->label, 'text_ar' => MetricRegistry::get($metric)->labelAr],
            $kind === EvidenceKind::STATEMENT && isset($names[$by]) => ['text' => $names[$by], 'text_ar' => $names[$by]],
            $kind === EvidenceKind::STATEMENT && is_string($by) => ['text' => $by, 'text_ar' => $by],
            default => null,
        };
    }
}
