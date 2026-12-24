<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Search;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Worded;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\LegalRule;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalTaxonomy;
use App\Models\TaxTreaty;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the law is, as this platform holds it: the files of the countries, their rules, the texts these
 * were read from, treaties, forms, and the policies written on top of them.
 *
 * Nearly all of it belongs to nobody, so it says nothing of who is subject to it. A policy written for
 * one company is found by those who have that company in view: its model carries the rule.
 */
final class LawKinds
{
    /** @return array<string, array<string, mixed>> */
    public function kinds(): array
    {
        return [
            'legal_rule' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/rules/packs',
                'named' => ['title', 'title_ar'],
                'recency' => 'title',
                'order' => 'asc',
                // A rule invented for practice stands in no list of the law.
                'query' => static fn (string $like): Builder => LegalRule::query()
                    ->with('pack.jurisdiction:id,name,name_ar')
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('title', 'ilike', $like)
                        ->orWhere('title_ar', 'ilike', $like))
                    ->whereIn('country_pack_id', CountryPack::query()->real()->select('id')),
                'present' => static fn ($rows): array => $rows->map(static fn (LegalRule $rule): array => SearchHit::of(
                    $rule,
                    SearchHit::inLanguage($rule->title, $rule->title_ar),
                    [SearchHit::named($rule->pack?->jurisdiction)],
                    status: $rule->kind,
                ))->all(),
            ],
            'legal_pack' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/rules/packs',
                'named' => ['title', 'title_ar'],
                'recency' => 'title',
                'order' => 'asc',
                'query' => static fn (string $like): Builder => CountryPack::query()
                    ->real()
                    ->with('jurisdiction:id,name,name_ar')
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('title', 'ilike', $like)
                        ->orWhere('title_ar', 'ilike', $like)
                        ->orWhere('code', 'ilike', $like)),
                'present' => static fn ($rows): array => $rows->map(static fn (CountryPack $pack): array => SearchHit::of(
                    $pack,
                    SearchHit::inLanguage($pack->title, $pack->title_ar),
                    [SearchHit::named($pack->jurisdiction)],
                    status: $pack->topic,
                ))->all(),
            ],
            'legal_source' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/sources',
                'named' => ['name', 'name_ar'],
                'recency' => 'name',
                'order' => 'asc',
                'query' => static fn (string $like): Builder => LegalSource::query()
                    ->with(['jurisdiction:id,name,name_ar', 'authority:id,name,name_ar'])
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('name', 'ilike', $like)
                        ->orWhere('name_ar', 'ilike', $like)
                        ->orWhere('document_identifier', 'ilike', $like)),
                'present' => static fn ($rows): array => $rows->map(static fn (LegalSource $source): array => SearchHit::of(
                    $source,
                    SearchHit::inLanguage($source->name, $source->name_ar),
                    [SearchHit::named($source->authority), SearchHit::named($source->jurisdiction)],
                    status: $source->review_state,
                ))->all(),
            ],
            // A change has no name of its own. It is a change of the text it was seen in.
            'legal_source_change' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/sources/changes',
                'named' => [
                    '(select s.name from legal_sources s where s.id = legal_source_changes.legal_source_id)',
                    '(select s.name_ar from legal_sources s where s.id = legal_source_changes.legal_source_id)',
                ],
                'recency' => 'detected_at',
                'order' => 'desc',
                'query' => static fn (string $like): Builder => LegalSourceChange::query()
                    ->with('source:id,name,name_ar,review_state')
                    ->whereIn('legal_source_id', LegalSource::query()
                        ->where('name', 'ilike', $like)
                        ->orWhere('name_ar', 'ilike', $like)
                        ->select('id')),
                'present' => static fn ($rows): array => $rows->map(static fn (LegalSourceChange $change): array => SearchHit::of(
                    $change,
                    SearchHit::named($change->source),
                    [
                        Worded::of('change_kind', (string) $change->change_kind)[app()->getLocale() === 'ar' ? 'ar' : 'en'],
                        ...($change->source?->isObserved() === true ? [Worded::of('review_state', LegalSource::OBSERVED)[app()->getLocale() === 'ar' ? 'ar' : 'en']] : []),
                    ],
                    $change->detected_at?->toDateString(),
                    $change->state,
                ))->all(),
            ],
            'legal_treaty' => [
                'part' => 'crossBorder',
                'of' => PartsInSearch::NOBODY,
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/cross-border/treaties',
                'named' => ['title', 'title_ar'],
                'recency' => 'title',
                'order' => 'asc',
                'query' => static fn (string $like): Builder => TaxTreaty::query()
                    ->with('countries')
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('title', 'ilike', $like)
                        ->orWhere('title_ar', 'ilike', $like)
                        ->orWhere('code', 'ilike', $like)),
                'present' => static fn ($rows): array => $rows->map(static fn (TaxTreaty $treaty): array => SearchHit::of(
                    $treaty,
                    SearchHit::inLanguage($treaty->title, $treaty->title_ar),
                    $treaty->countries->map(static fn (Jurisdiction $country): ?string => SearchHit::named($country))->all(),
                ))->all(),
            ],
            'legal_form' => [
                'part' => CapabilityRegister::FILINGS,
                'of' => PartsInSearch::NOBODY,
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/filings/forms',
                'named' => ['title', 'title_ar'],
                'recency' => 'title',
                'order' => 'asc',
                'query' => static fn (string $like): Builder => LegalFormDefinition::query()
                    ->with('authority')
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('title', 'ilike', $like)
                        ->orWhere('title_ar', 'ilike', $like)
                        ->orWhere('code', 'ilike', $like))
                    ->where('test_only', false),
                'present' => static fn ($rows): array => $rows->map(static fn (LegalFormDefinition $form): array => SearchHit::of(
                    $form,
                    SearchHit::inLanguage($form->title, $form->title_ar),
                    [$form->code, SearchHit::named($form->authority)],
                    $form->effective_from?->toDateString(),
                    $form->status,
                ))->all(),
            ],
            'legal_layout' => [
                'part' => CapabilityRegister::FILINGS,
                'of' => PartsInSearch::NOBODY,
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/filings/layouts',
                'named' => ['title', 'title_ar'],
                'recency' => 'title',
                'order' => 'asc',
                'query' => static fn (string $like): Builder => LegalFormLayout::query()
                    ->with('authority')
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('title', 'ilike', $like)
                        ->orWhere('title_ar', 'ilike', $like)
                        ->orWhere('code', 'ilike', $like))
                    ->where('test_only', false),
                'present' => static fn ($rows): array => $rows->map(static fn (LegalFormLayout $layout): array => SearchHit::of(
                    $layout,
                    SearchHit::inLanguage($layout->title, $layout->title_ar),
                    [$layout->code, SearchHit::named($layout->authority)],
                    $layout->effective_from?->toDateString(),
                    $layout->status,
                ))->all(),
            ],
            'legal_taxonomy' => [
                'part' => CapabilityRegister::FILINGS,
                'of' => PartsInSearch::NOBODY,
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/filings/taxonomies',
                'named' => ['title', 'title_ar'],
                'recency' => 'title',
                'order' => 'asc',
                'query' => static fn (string $like): Builder => LegalTaxonomy::query()
                    ->with('authority')
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('title', 'ilike', $like)
                        ->orWhere('title_ar', 'ilike', $like)
                        ->orWhere('code', 'ilike', $like))
                    ->where('test_only', false),
                'present' => static fn ($rows): array => $rows->map(static fn (LegalTaxonomy $one): array => SearchHit::of(
                    $one,
                    SearchHit::inLanguage($one->title, $one->title_ar),
                    [$one->code, SearchHit::named($one->authority)],
                    $one->effective_from?->toDateString(),
                    $one->status,
                ))->all(),
            ],
            // Its name stands on its versions, and it is known by the one in force or the one last written.
            'legal_guardrail_policy' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/guardrails/policies',
                'named' => array_map(
                    static fn (string $title): string => "(select v.{$title} from legal_guardrail_policy_versions v where v.legal_guardrail_policy_id = legal_guardrail_policies.id order by v.version_number desc limit 1)",
                    ['title', 'title_ar'],
                ),
                'recency' => 'id',
                'order' => 'desc',
                'query' => static fn (string $like): Builder => LegalGuardrailPolicy::query()
                    ->with(['live', 'versions', 'legalEntity:id,name,name_ar,short_name', 'company:id,name'])
                    ->whereIn('id', LegalGuardrailPolicyVersion::query()
                        ->where(static fn (Builder $q): Builder => $q
                            ->where('title', 'ilike', $like)
                            ->orWhere('title_ar', 'ilike', $like))
                        ->select('legal_guardrail_policy_id')),
                'present' => static fn ($rows): array => $rows->map(static function (LegalGuardrailPolicy $policy): array {
                    $says = $policy->live ?? $policy->versions->first();

                    return SearchHit::of(
                        $policy,
                        SearchHit::inLanguage($says?->title, $says?->title_ar),
                        [$policy->legalEntity?->displayName(app()->getLocale() === 'ar' ? 'ar' : 'en'), $policy->company?->name],
                        $says?->in_force_from?->toDateString(),
                        $says?->state,
                        $policy->legal_entity_id,
                        $policy->company_id,
                    );
                })->all(),
            ],
        ];
    }
}
