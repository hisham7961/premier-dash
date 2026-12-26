<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Fabric\Datasets\Field;
use LogicException;

/** The kinds of its columns come from the dataset, amounts as decimal strings, and nothing writes it but the intake. */
trait ReadAsItsDatasetSays
{
    public static function bootReadAsItsDatasetSays(): void
    {
        $refuse = static fn (): never => throw new LogicException('A fact is what a source told. It comes in through the intake and is changed at the source.');

        static::saving($refuse);
        static::deleting($refuse);
    }

    /** Without making one: making one asks for its dataset. */
    private static function tableOfIt(): string
    {
        return (string) get_class_vars(static::class)['table'];
    }

    public function initializeReadAsItsDatasetSays(): void
    {
        static $casts = [];
        static $withheld = [];

        $casts[static::class] ??= self::common() + ['legal_entity_id' => 'integer', 'connect_source_id' => 'integer'] + array_filter(array_map(static fn (Field $field): ?string => match ($field->type) {
            'money' => 'decimal:6',
            'rate' => 'decimal:12',
            'quantity' => 'decimal:4',
            'decimal' => 'decimal:8',
            'integer' => 'integer',
            'flag' => 'boolean',
            'moment' => 'immutable_datetime',
            'day' => 'immutable_date',
            'list', 'map' => 'array',
            'private' => 'encrypted',
            default => null,
        }, self::dataset()->fields));
        $withheld[static::class] ??= self::dataset()->withheld();

        $this->timestamps = false;
        $this->mergeCasts($casts[static::class]);
        $this->hidden = [...$this->hidden, ...$withheld[static::class]];
    }
}
