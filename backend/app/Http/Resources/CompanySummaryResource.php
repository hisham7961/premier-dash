<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Company
 */
class CompanySummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            // The owner may rename a company for display without touching Odoo.
            'name' => $this->display_name_override ?: $this->name,
            'odoo_name' => $this->name,
            'currency_code' => $this->currency_code,
            'accent_color' => $this->accent_color,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
