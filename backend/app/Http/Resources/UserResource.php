<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_owner' => (bool) $this->is_owner,
            'role' => $this->whenLoaded('role', fn () => [
                'key' => $this->role?->key,
                'name' => $this->role?->name,
                'name_ar' => $this->role?->name_ar,
            ]),
            'permissions' => $this->permissionKeys(),
            'preferences' => [
                'locale' => $this->locale,
                'timezone' => $this->effectiveTimezone(),
                'theme' => $this->theme,
                'reporting_currency' => $this->effectiveReportingCurrency(),
            ],
            'security' => [
                'two_factor_enabled' => $this->hasTwoFactorEnabled(),
                'must_change_password' => (bool) $this->must_change_password,
                'last_login_at' => $this->last_login_at?->toIso8601String(),
            ],
            'companies' => CompanySummaryResource::collection($this->whenLoaded('companies')),
        ];
    }
}
