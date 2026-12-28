<?php

declare(strict_types=1);

namespace App\Http\Resources\Enterprise;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Models\ConnectSource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ConnectSource */
final class ConnectSourceResource extends JsonResource
{
    /** The account is told only where the company that holds it is in sight. */
    public const WITH = ['account', 'legalEntity'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $isGiven = $this->state === ConnectSource::GIVEN;
        $may = CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_ASSIGN_SOURCES, (int) $this->legal_entity_id);

        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'kind_label' => __("enterprise_connect.source.kind.{$this->kind}", [], 'en'),
            'kind_label_ar' => __("enterprise_connect.source.kind.{$this->kind}", [], 'ar'),
            'key' => $this->key,
            'name' => $this->name,
            'currency' => $this->currency,
            'zone' => $this->zone,
            'is_tax_inside' => $this->is_tax_inside,
            'brand_id' => $this->strategy_brand_id,
            'state' => $this->state,
            'state_label' => __("enterprise_connect.source.state.{$this->state}", [], 'en'),
            'state_label_ar' => __("enterprise_connect.source.state.{$this->state}", [], 'ar'),
            // Found in an account of this company is not yet this company's.
            'company' => $isGiven && $this->legalEntity !== null ? ['id' => $this->legalEntity->id, 'name' => $this->legalEntity->displayName('en'), 'name_ar' => $this->legalEntity->displayName('ar')] : null,
            'account' => $this->account === null ? null : ['id' => $this->account->id, 'name' => $this->account->name, 'provider' => $this->account->provider],
            'seen_at' => $this->seen_at,
            // Nothing is read from it for now, and what a person can do about it.
            'held_back_at' => $this->held_back_at,
            'held_back_why' => $this->held_back_why === null ? null : __("enterprise_wire.held_back.{$this->held_back_why}", [], 'en'),
            'held_back_why_ar' => $this->held_back_why === null ? null : __("enterprise_wire.held_back.{$this->held_back_why}", [], 'ar'),
            'given_at' => $this->given_at,
            'may' => $may && $this->state !== ConnectSource::ENDED ? ($isGiven ? ['give', 'take_back'] : ['give']) : [],
        ];
    }
}
