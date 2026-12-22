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
            /*
             * The connected Odoo account this company was mirrored out of — V3 §7's "one Odoo
             * connection".
             *
             * The switcher is a list of companies, and a company determines its account, so
             * no figure depends on this field. What depends on it is the reader: someone who
             * holds companies in two accounts cannot otherwise tell which account a company
             * in the list belongs to, and the screen cannot answer "whose figures am I
             * reading". The clients group the switcher's companies under this name and show
             * it in the scope indicator; they do not send it back, and no endpoint takes it.
             *
             * ## Why naming it here is in scope
             *
             * An Odoo account's name is itself information about the owner's business, and
             * `RecordSourceResource` only names one when the account is inside the reader's
             * grant. The same rule holds here without a check of its own, because this
             * resource is only ever handed a company the reader holds:
             *
             *   - `CompanyController::index` maps `CompanyContext::companies()`, which is the
             *     resolved scope and therefore a subset of the grant;
             *   - `UserResource` maps `ScopeSelection::choicesFor()`, the companies that user may
             *     choose between, and is only ever built for the authenticated user (login and
             *     `/me`);
             *   - `RecordSourceResource::companies()` intersects with `grantedIds()` itself.
             *
             * A reader's granted connections are exactly the connections of their granted
             * companies — that is how `CompanyContext::connectionIds()` and
             * `RecordSourceResource::grantedConnectionIds()` both derive them — so an account
             * named beside a company the reader holds is never an account they hold nothing
             * in. Any new call site must keep that invariant.
             * `tests/Feature/Access/CompanySwitcherConnectionTest` holds it for the two that
             * pass through this resource, `/companies` and `/auth/me`, in its "what is not
             * served" half; `tests/Feature/Navigation/RecordSourceTest` holds the third.
             *
             * `name` is null rather than invented if the connection row cannot be read. A
             * client that is told no name must draw no heading, not a placeholder one.
             */
            'odoo_connection' => [
                'id' => $this->odoo_connection_id === null ? null : (int) $this->odoo_connection_id,
                'name' => $this->connectionName(),
            ],
        ];
    }

    /**
     * The account's name, read without lazy loading.
     *
     * `Model::preventLazyLoading` is on, so `$this->connection` would be a 500 on every path
     * that does not eager-load the relation. The eager-loaded value is therefore preferred,
     * and a caller that did not provide one gets an explicit query rather than a refusal,
     * which is not a lazy-load violation. Two columns, and never `base_url`: a live Odoo
     * address is not something any client needs.
     *
     * Every path that maps a collection through this resource eager-loads `connection`, so the
     * explicit query is the single-company fallback and not the normal case:
     * `CompanyController::index` loads it with the resolved scope, and `LoginController` and
     * `SessionController` load it beside the user's own companies. They did not, which cost one
     * query per company on every login and every `/auth/me` — the N+1 that comes of a resource
     * being able to read a relation nobody told it to fetch.
     */
    private function connectionName(): ?string
    {
        if ($this->odoo_connection_id === null) {
            return null;
        }

        $connection = $this->resource->relationLoaded('connection')
            ? $this->resource->getRelation('connection')
            : $this->resource->connection()->first(['id', 'name']);

        $name = $connection?->name;

        return is_string($name) && $name !== '' ? $name : null;
    }
}
