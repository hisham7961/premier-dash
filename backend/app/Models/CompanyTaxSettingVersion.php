<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the owner had said about a company's tax before they said something else.
 *
 * The database writes the row when {@see CompanyTaxSetting} is changed, and nothing changes it. It
 * decides nothing: it is here so that a registration that ended, and the number it had, can be read.
 */
class CompanyTaxSettingVersion extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'registered_from' => 'immutable_date',
            'registered_until' => 'immutable_date',
            'enabled_categories' => 'array',
            'reports_visible' => 'boolean',
            'stated_at' => 'immutable_datetime',
            'replaced_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function stater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stated_by')->withTrashed();
    }

    /**
     * The registrations a company had and has no more, the latest first: one line for each number and
     * day it began, whatever else in the settings was changed in between.
     *
     * @return list<array{from: ?string, until: ?string, number: ?string, stated_by: ?string, stated_at: ?string, replaced_at: string}>
     */
    public static function registrationsBefore(int $companyId, CompanyTaxSetting $now): array
    {
        $said = static fn (self|CompanyTaxSetting $one): string => json_encode([$one->registered_from?->toDateString(), $one->registration_number]);
        $holds = $now->registration_state === CompanyTaxSetting::REGISTERED ? $said($now) : null;

        return self::query()
            ->with('stater')
            ->where('company_id', $companyId)
            ->where('registration_state', CompanyTaxSetting::REGISTERED)
            ->orderByDesc('id')
            ->get()
            ->unique($said)
            ->reject(static fn (self $one): bool => $said($one) === $holds)
            ->map(static fn (self $one): array => [
                'from' => $one->registered_from?->toDateString(),
                'until' => $one->registered_until?->toDateString(),
                'number' => $one->registration_number,
                'stated_by' => $one->stater?->name,
                'stated_at' => $one->stated_at?->toIso8601String(),
                'replaced_at' => $one->replaced_at->toIso8601String(),
            ])
            ->values()
            ->all();
    }
}
