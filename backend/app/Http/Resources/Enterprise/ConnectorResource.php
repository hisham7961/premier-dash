<?php

declare(strict_types=1);

namespace App\Http\Resources\Enterprise;

use App\Domain\Connect\Life\AccountDesk;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Reads;
use App\Domain\Connect\Registry\Connector;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Connector */
final class ConnectorResource extends JsonResource
{
    private bool $isWhole = false;

    /** With what somebody needs who is about to connect it. */
    public function whole(): self
    {
        $this->isWhole = true;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Connector $one */
        $one = $this->resource;
        $manifest = $one->manifest;

        return [
            'key' => $one->key,
            'name' => $one->names['en'],
            'name_ar' => $one->names['ar'],
            'area' => $one->area,
            'origin' => $one->origin,
            'version' => $manifest?->version,
            'state' => $one->state,
            'state_label' => __("enterprise_wire.connector.state.{$one->state}", [], 'en'),
            'state_label_ar' => __("enterprise_wire.connector.state.{$one->state}", [], 'ar'),
            'evidence' => $one->evidence === [] ? null : $one->evidence,
            'why' => $one->why['en'] ?? null,
            'why_ar' => $one->why['ar'] ?? null,
            'by_file' => $one->byFile,
            'by_file_named' => array_map(self::named(...), $one->byFile),
            'can_be_connected' => $manifest !== null && $manifest->whyRetired() === null,
            'datasets' => $manifest === null ? [] : array_values(array_map(self::dataset(...), $manifest->datasets)),
            'costs' => ($manifest?->costs() ?? []) === [] ? null : $manifest->costs(),
            'signs_in' => $manifest?->auth['kind'] ?? null,
            'has_consent' => isset($manifest?->auth['consent']),
            ...($this->isWhole && $manifest !== null ? ['connect' => self::connect($manifest)] : []),
        ];
    }

    /** @return array<string, mixed> */
    private static function dataset(Reads $reads): array
    {
        return [
            ...self::named($reads->dataset),
            // Only what changed since, every day anew, or everything each time.
            'new_by' => $reads->by['kind'] ?? 'none',
            'days_back' => $reads->daysBack,
            'is_whole' => $reads->isWhole,
            // Fields the platform knows of this and the provider does not tell. They stay unknown and are not nought.
            'untold' => $reads->untold(),
        ];
    }

    /** @return array{key: string, name: string, name_ar: string} */
    private static function named(string $dataset): array
    {
        return ['key' => $dataset, 'name' => (string) __("enterprise_facts.datasets.{$dataset}", [], 'en'), 'name_ar' => (string) __("enterprise_facts.datasets.{$dataset}", [], 'ar')];
    }

    /** @return array<string, mixed> */
    private static function connect(Manifest $manifest): array
    {
        $auth = $manifest->auth;
        $typed = static fn (array $one): array => [
            'key' => $one['key'], 'name' => $one['names']['en'], 'name_ar' => $one['names']['ar'],
            'says' => $one['says']['en'] ?? null, 'says_ar' => $one['says']['ar'] ?? null, 'is_optional' => (bool) ($one['optional'] ?? false),
        ];

        return [
            'settings' => array_values(array_map(static fn (array $one): array => [...$typed($one), 'example' => $one['example'] ?? null, 'one_of' => $one['one_of'] ?? null, 'is' => $one['is'] ?? null], $manifest->settings)),
            'secrets' => array_map($typed, $auth['secrets'] ?? []),
            // To be typed at the provider before its page can lead back here.
            'way_back' => isset($auth['consent']) ? AccountDesk::wayBack() : null,
            'reads' => $auth['reads'],
            'wide' => $auth['wide']['en'] ?? null,
            'wide_ar' => $auth['wide']['ar'] ?? null,
            // Without it nobody can say from here how far a right reaches.
            'reach_can_be_told' => isset($auth['granted']) || isset($auth['gives']['scopes']),
            'how' => $auth['how']['en'] ?? null,
            'how_ar' => $auth['how']['ar'] ?? null,
            'documents' => $manifest->told['api']['documents'] ?? [],
            'read_on' => $manifest->told['api']['read_on'] ?? null,
            'gaps' => $manifest->told['gaps']['en'] ?? [],
            'gaps_ar' => $manifest->told['gaps']['ar'] ?? [],
        ];
    }
}
