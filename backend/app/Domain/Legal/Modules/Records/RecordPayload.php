<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

use App\Models\ComplianceRecord;
use App\Models\Jurisdiction;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * What somebody typed into a record, checked against its declaration and sorted into where it goes.
 *
 * Every problem names its field, so a form can put it beside the box it is about:
 * `required:fields.cover_type`, `invalid:fields.insured_sum`, `unknown:fields.colour`.
 */
final class RecordPayload
{
    /** @var array<string, mixed> Fixed columns to write. */
    public array $columns = [];

    /** @var array<string, mixed> The whole of `data` after this change. */
    public array $data = [];

    /** @var array<string, mixed> The whole of `personal_data` after this change. */
    public array $personal = [];

    /** @var array<string, array{amount: string, currency: string}|null> Amounts given, null to clear. */
    public array $amounts = [];

    /** @var array<string, list<int>> Links given, by field. */
    public array $links = [];

    /** @var list<string> */
    public array $problems = [];

    private function __construct(private readonly RecordKind $kind) {}

    /**
     * @param  array<string, mixed>  $fields  Only what is being set. A null clears.
     */
    public static function read(RecordKind $kind, array $fields, int $entityId, ?ComplianceRecord $existing = null): self
    {
        $payload = new self($kind);
        $payload->data = is_array($existing?->data) ? $existing->data : [];
        $payload->personal = is_array($existing?->personal_data) ? $existing->personal_data : [];
        $erased = $existing?->personal_data_erased_at !== null;

        foreach ($fields as $key => $value) {
            $field = $kind->field((string) $key);

            if ($field === null) {
                $payload->problems[] = 'unknown:fields.'.$key;

                continue;
            }

            if ($field->personal && $erased) {
                $payload->problems[] = 'erased:fields.'.$key;

                continue;
            }

            $payload->take($field, $value, $entityId);
        }

        $payload->checkRequired($existing, $erased);
        $payload->checkOrder($existing);
        $payload->problems = array_values(array_unique($payload->problems));

        return $payload;
    }

    private function take(RecordField $field, mixed $raw, int $entityId): void
    {
        if ($raw === null || $raw === '' || $raw === []) {
            $this->place($field, null);

            return;
        }

        $value = match ($field->type) {
            RecordField::TEXT => self::text($raw, 255),
            RecordField::NOTE => self::text($raw, 4000),
            RecordField::NUMBER => self::count($raw),
            RecordField::DATE => self::day($raw),
            RecordField::MOMENT => self::moment($raw),
            RecordField::YES_NO => is_bool($raw) ? $raw : null,
            RecordField::CHOICE => is_string($raw) && isset($field->options[$raw]) ? $raw : null,
            RecordField::CHOICES => self::several($raw, static fn (mixed $v): bool => is_string($v) && isset($field->options[$v]), 40),
            RecordField::WORDS => self::several($raw, static fn (mixed $v): bool => self::text($v, 160) !== null, 60),
            RecordField::AMOUNT => self::amount($raw),
            RecordField::URL => self::url($raw),
            RecordField::PLACE => Places::isKnown($raw) ? $raw : null,
            RecordField::PLACES => self::several($raw, Places::isKnown(...), 40),
            RecordField::RECORDS => self::linked($raw, (string) $field->kind, $entityId),
            RecordField::JURISDICTIONS => self::jurisdictions($raw),
            default => null,
        };

        if ($value === null) {
            $this->problems[] = 'invalid:fields.'.$field->key;

            return;
        }

        $this->place($field, $value);
    }

    private function place(RecordField $field, mixed $value): void
    {
        if ($field->type === RecordField::AMOUNT) {
            $this->amounts[$field->key] = $value;

            return;
        }

        if ($field->type === RecordField::RECORDS) {
            $this->links[$field->key] = $value ?? [];

            return;
        }

        if ($field->column !== null) {
            $this->columns[$field->column] = $value;

            return;
        }

        if ($field->personal) {
            if ($value === null) {
                unset($this->personal[$field->key]);
            } else {
                $this->personal[$field->key] = $value;
            }

            return;
        }

        if ($value === null) {
            unset($this->data[$field->key]);
        } else {
            $this->data[$field->key] = $value;
        }
    }

    private function checkRequired(?ComplianceRecord $existing, bool $erased): void
    {
        foreach ($this->kind->fields as $field) {
            if (! $field->required || ($field->personal && $erased) || in_array('invalid:fields.'.$field->key, $this->problems, true)) {
                continue;
            }

            if ($this->isBlankAfter($field, $existing)) {
                $this->problems[] = 'required:fields.'.$field->key;
            }
        }
    }

    /** Dates that contradict each other, named here so nobody meets the database's refusal instead. */
    private function checkOrder(?ComplianceRecord $existing): void
    {
        foreach ([['starts_on', 'ends_on'], ['occurred_at', 'known_at']] as [$first, $second]) {
            $from = $this->after($first, $existing);
            $to = $this->after($second, $existing);

            if ($from !== null && $to !== null && CarbonImmutable::parse($to)->lessThan(CarbonImmutable::parse($from))) {
                $this->problems[] = 'before_it_starts:fields.'.($this->kind->fieldIn($second)?->key ?? $second);
            }
        }
    }

    private function after(string $column, ?ComplianceRecord $existing): ?string
    {
        $value = array_key_exists($column, $this->columns) ? $this->columns[$column] : $existing?->getAttribute($column);

        return $value === null ? null : (string) $value;
    }

    private function isBlankAfter(RecordField $field, ?ComplianceRecord $existing): bool
    {
        return match (true) {
            $field->type === RecordField::AMOUNT => array_key_exists($field->key, $this->amounts)
                ? $this->amounts[$field->key] === null
                : ! ($existing?->amounts->contains('field_key', $field->key) ?? false),
            $field->type === RecordField::RECORDS => array_key_exists($field->key, $this->links)
                ? $this->links[$field->key] === []
                : ! ($existing?->links->contains('relation', $field->key) ?? false),
            $field->column !== null => $this->after($field->column, $existing) === null,
            $field->personal => ! array_key_exists($field->key, $this->personal),
            default => ! array_key_exists($field->key, $this->data),
        };
    }

    private static function text(mixed $raw, int $limit): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $text = trim($raw);

        return $text === '' || mb_strlen($text) > $limit ? null : $text;
    }

    /** A count. Never negative, and never a fraction somebody has to guess the unit of. */
    private static function count(mixed $raw): ?int
    {
        if (is_string($raw) && preg_match('/^\d{1,9}$/', $raw) === 1) {
            $raw = (int) $raw;
        }

        return is_int($raw) && $raw >= 0 && $raw <= 999_999_999 ? $raw : null;
    }

    private static function day(mixed $raw): ?string
    {
        if (! is_string($raw) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $part) !== 1) {
            return null;
        }

        return checkdate((int) $part[2], (int) $part[3], (int) $part[1]) ? $raw : null;
    }

    /**
     * An instant, with its offset stated. A statutory clock is counted in days, and which day it
     * was depends on where; a time with no zone would be put on one by guesswork.
     */
    private static function moment(mixed $raw): ?string
    {
        if (! is_string($raw) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})$/', $raw) !== 1) {
            return null;
        }

        try {
            $instant = CarbonImmutable::parse($raw);
        } catch (Throwable) {
            return null;
        }

        return $instant->isFuture() ? null : $instant->utc()->toIso8601String();
    }

    /** @return array{amount: string, currency: string}|null */
    private static function amount(mixed $raw): ?array
    {
        if (! is_array($raw) || ! is_string($raw['currency'] ?? null) || preg_match('/^[A-Z]{3}$/', $raw['currency']) !== 1) {
            return null;
        }

        $written = $raw['amount'] ?? null;

        // A number typed as a JSON float has already lost digits, so only text and whole numbers.
        if (! is_string($written) && ! is_int($written)) {
            return null;
        }

        try {
            $amount = BigDecimal::of($written)->toScale(6, RoundingMode::Unnecessary);
        } catch (MathException) {
            return null;
        }

        return $amount->isNegative() || $amount->isGreaterThan('99999999999999')
            ? null
            : ['amount' => (string) $amount, 'currency' => $raw['currency']];
    }

    private static function url(mixed $raw): ?string
    {
        $url = self::text($raw, 2048);

        return $url !== null && filter_var($url, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', $url) === 1
            ? $url
            : null;
    }

    /**
     * @param  callable(mixed): bool  $accepts
     * @return list<string>|null
     */
    private static function several(mixed $raw, callable $accepts, int $limit): ?array
    {
        if (! is_array($raw) || ! array_is_list($raw) || count($raw) > $limit) {
            return null;
        }

        foreach ($raw as $value) {
            if (! $accepts($value)) {
                return null;
            }
        }

        return array_values(array_unique(array_map(static fn (string $v): string => trim($v), $raw)));
    }

    /** @return list<int>|null Ids of current records of the kind, in the same entity, or null. */
    private static function linked(mixed $raw, string $kind, int $entityId): ?array
    {
        $ids = self::ids($raw);

        if ($ids === null) {
            return null;
        }

        $found = ComplianceRecord::query()
            ->where('legal_entity_id', $entityId)
            ->ofKind($kind)
            ->whereIn('id', $ids)
            ->count();

        return $found === count($ids) ? $ids : null;
    }

    /** @return list<int>|null */
    private static function jurisdictions(mixed $raw): ?array
    {
        $ids = self::ids($raw);

        return $ids !== null && Jurisdiction::query()->whereIn('id', $ids)->count() === count($ids) ? $ids : null;
    }

    /** @return list<int>|null */
    private static function ids(mixed $raw): ?array
    {
        if (! is_array($raw) || ! array_is_list($raw) || count($raw) > 60) {
            return null;
        }

        foreach ($raw as $id) {
            if (! is_int($id) || $id < 1) {
                return null;
            }
        }

        return array_values(array_unique($raw));
    }
}
