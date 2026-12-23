<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What one figure is called in one version of a taxonomy, and how it is to be written there.
 *
 * With members, it is the name of one part of a breakdown: this concept, for this place or this class.
 *
 * @property list<array{axis_namespace: string, axis_name: string, member_namespace: string, member_name: string, container: string}> $members
 */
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

    /** @var array<string, mixed> */
    protected $attributes = ['members' => '[]'];

    protected function casts(): array
    {
        return ['sign' => 'integer', 'members' => 'array'];
    }

    /**
     * What tells one set of members from another, whatever order they are in. Nothing where there are none.
     *
     * @param  list<array<string, string>>  $members
     */
    public static function digestOf(array $members): string
    {
        $said = array_map(static fn (array $one): string => $one['axis_namespace'].'#'.$one['axis_name'].'='.$one['member_namespace'].'#'.$one['member_name'], $members);
        sort($said);

        return $said === [] ? '' : hash('sha256', implode("\n", $said));
    }

    /** @return array<string, mixed> */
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
            // Said only where there are any, so that what was approved before there could be is still what was approved.
            ...($this->members === [] ? [] : ['members' => $this->members]),
        ];
    }
}
