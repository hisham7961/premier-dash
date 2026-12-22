<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one figure is called in one version of a taxonomy, and how it is to be written there. */
class LegalTaxonomyMapping extends Model
{
    public const INSTANT = 'instant';

    public const DURATION = 'duration';

    public const CURRENCY = 'currency';

    public const PURE = 'pure';

    /** Text, which has no unit. */
    public const NONE = 'none';

    public const UNITS = [self::CURRENCY, self::PURE, self::NONE];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sign' => 'integer'];
    }

    /** @return array<string, string|int|null> */
    public function meaning(): array
    {
        return [
            'figure' => (string) $this->figure,
            'concept_namespace' => (string) $this->concept_namespace,
            'concept_name' => (string) $this->concept_name,
            'period_type' => (string) $this->period_type,
            'unit' => (string) $this->unit,
            'decimals' => $this->decimals,
            'sign' => (int) $this->sign,
            'entity_scheme' => (string) $this->entity_scheme,
            'entity_identifier' => (string) $this->entity_identifier,
        ];
    }
}
