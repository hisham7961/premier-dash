<?php

declare(strict_types=1);

namespace App\Http\Resources\Enterprise;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Life\NotSo;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Manifests;
use App\Models\ConnectAccount;
use App\Models\ConnectChange;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An account at a provider. Of a secret it says that there is one, who gave it, since when and until when.
 *
 * @mixin ConnectAccount
 */
final class ConnectAccountResource extends JsonResource
{
    public const WITH = ['sources.legalEntity', 'secrets.giver', 'changes.actor'];

    private bool $isWhole = false;

    public function whole(): self
    {
        $this->isWhole = true;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $manifest = $this->manifest();
        $ails = $this->ails();
        $why = $this->state_why === null || $this->state_why === 'taken_back' ? $this->state_why : NotSo::word($this->state_why);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'provider' => ['key' => $this->provider, 'name' => $manifest?->names['en'] ?? $this->provider, 'name_ar' => $manifest?->names['ar'] ?? $this->provider, 'version' => $this->manifest_version],
            'origin' => $this->origin,
            'state' => $this->state,
            'state_label' => __("enterprise_connect.account.state.{$this->state}", [], 'en'),
            'state_label_ar' => __("enterprise_connect.account.state.{$this->state}", [], 'ar'),
            'state_why' => $why === null ? null : __("enterprise_wire.problems.{$why}", [], 'en'),
            'state_why_ar' => $why === null ? null : __("enterprise_wire.problems.{$why}", [], 'ar'),
            'state_at' => $this->state_at,
            // That it was described or given a right is not that it works: only an answer that was judged is.
            'health' => [
                'answered_at' => $this->answered_at,
                'failing_since' => $this->failing_since,
                'why' => $ails === null ? null : __('enterprise_wire.problems.'.NotSo::word($ails), [], 'en'),
                'why_ar' => $ails === null ? null : __('enterprise_wire.problems.'.NotSo::word($ails), [], 'ar'),
            ],
            // In a list: how it does, judged by the same evidence as on its own page. Being on is not doing well.
            'stands' => $this->whenLoaded('stands'),
            'sources' => ConnectSourceResource::collection($this->sources->where('state', '<>', ConnectSource::ENDED)->each(fn (ConnectSource $one) => $one->setRelation('account', $this->resource))->values()),
            'lock_version' => $this->lock_version,
            'may' => $this->may($request, $manifest),
            ...($this->isWhole ? ['settings' => (object) $this->settings, 'secrets' => $this->toldSecrets($manifest), 'changes' => $this->toldChanges()] : []),
        ];
    }

    private function manifest(): ?Manifest
    {
        try {
            return app(Manifests::class)->of($this->resource);
        } catch (Refused) {
            return null;
        }
    }

    /** @return list<string> */
    private function may(Request $request, ?Manifest $manifest): array
    {
        if ($manifest === null || $this->resource->isOver() || ! CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_CONNECT, (int) $this->legal_entity_id)) {
            return [];
        }

        $isTyped = $this->state !== ConnectAccount::DRAFT;

        return array_keys(array_filter([
            'change' => true,
            'give_secret' => $isTyped && $manifest->secrets() !== [],
            'consent' => $isTyped && isset($manifest->auth['consent']),
            'take_back_secret' => $this->secrets->whereNull('ended_at')->isNotEmpty(),
            'find_sources' => in_array($this->state, [ConnectAccount::AUTHORISED, ConnectAccount::TESTED, ConnectAccount::ACTIVE], true),
            ...array_fill_keys(LifeOfAnAccount::movesOf($this->resource, $manifest), true),
        ]));
    }

    /** @return list<array<string, mixed>> */
    private function toldSecrets(?Manifest $manifest): array
    {
        $held = $this->secrets->whereNull('ended_at')->keyBy('key');

        return array_map(static function (array $asked) use ($held): array {
            /** @var ConnectSecret|null $one */
            $one = $held->get($asked['key']);

            return [
                'key' => $asked['key'], 'name' => $asked['names']['en'], 'name_ar' => $asked['names']['ar'], 'is_optional' => (bool) ($asked['optional'] ?? false),
                'is_there' => $one !== null, 'since' => $one?->given_at, 'until' => $one?->ends_at, 'is_over' => $one?->isOver(),
                // Within a week it is said, while renewing it costs no missing day.
                'ends_soon' => $one?->ends_at !== null && ! $one->isOver() && $one->ends_at->lessThan(now()->addDays(7)), 'by' => $one?->giver?->name,
                // Empty is not told by the provider, which is not nothing.
                'scopes' => $one?->scopes,
            ];
        }, $manifest?->auth['secrets'] ?? []);
    }

    /** @return list<array<string, mixed>> the last of them, the newest first */
    private function toldChanges(): array
    {
        return $this->changes->sortByDesc('id')->take(20)->map(static fn (ConnectChange $one): array => [
            'what' => $one->what,
            'label' => __("enterprise_wire.change.what.{$one->what}", [], 'en'),
            'label_ar' => __("enterprise_wire.change.what.{$one->what}", [], 'ar'),
            'by' => $one->actor?->name,
            'at' => $one->at,
        ])->values()->all();
    }
}
