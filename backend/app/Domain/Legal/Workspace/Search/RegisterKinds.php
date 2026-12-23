<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Search;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Documents\Contracts\ContractStanding;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\LegalContractText;
use App\Models\LegalEntityRegistration;
use App\Models\Product;
use App\Models\ProductAdverseEvent;
use App\Models\ProductComplianceProfile;
use App\Models\ProductRecall;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What stands on the registers of a company: contracts, insurance, marks and the rest of the compliance
 * areas, what these ask for, the contracts it is writing, its numbers with the authorities, and its
 * products and what went wrong with one.
 */
final readonly class RegisterKinds
{
    public function __construct(private PartsInSearch $parts, private LegalEntityContext $entities) {}

    /** @return array<string, array<string, mixed>> */
    public function kinds(User $reader): array
    {
        $parties = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);

        return [
            'legal_register_entry' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/controls',
                'named' => ['label', 'label_ar'],
                'recency' => 'id',
                'order' => 'desc',
                'query' => fn (string $like): ?Builder => $this->onOpenRegisters(ComplianceRecord::query()
                    ->live()
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('label', 'ilike', $like)
                        ->orWhere('label_ar', 'ilike', $like)
                        ->orWhere('reference', 'ilike', $like)), $reader),
                'present' => static function ($rows): array {
                    $whose = SearchHit::whose($rows);

                    return $rows->map(static fn (ComplianceRecord $row): array => SearchHit::of(
                        $row,
                        SearchHit::inLanguage($row->label, $row->label_ar),
                        [self::register($row), $whose[(int) $row->legal_entity_id] ?? null],
                        $row->starts_on?->toDateString(),
                        $row->status,
                        (int) $row->legal_entity_id,
                    ))->all();
                },
            ],
            'legal_requirement' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/controls',
                'named' => ['title', 'title_ar'],
                'recency' => 'due_on',
                'order' => 'asc',
                'query' => fn (string $like): ?Builder => $this->onOpenRegisters(ComplianceRequirement::query()
                    ->current()
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('title', 'ilike', $like)
                        ->orWhere('title_ar', 'ilike', $like)), $reader),
                'present' => static function ($rows): array {
                    $whose = SearchHit::whose($rows);

                    return $rows->map(static fn (ComplianceRequirement $row): array => SearchHit::of(
                        $row,
                        SearchHit::inLanguage($row->title, $row->title_ar),
                        [self::register($row), $whose[(int) $row->legal_entity_id] ?? null],
                        $row->due_on?->toDateString(),
                        $row->status,
                        (int) $row->legal_entity_id,
                    ))->all();
                },
            ],
            // What a draft is called says whom the contract is with. A template is of no one contract.
            'legal_contract_text' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/documents/contracts',
                'named' => ['title', 'title_ar'],
                'recency' => 'id',
                'order' => 'desc',
                'query' => static fn (string $like): Builder => LegalContractText::query()
                    ->with(['legalEntity:id,name,name_ar,short_name', ...ContractStanding::WITH])
                    ->unless($parties, static fn (Builder $q): Builder => $q->templates())
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('title', 'ilike', $like)
                        ->orWhere('title_ar', 'ilike', $like)),
                'present' => static fn ($rows): array => $rows->map(static fn (LegalContractText $row): array => SearchHit::of(
                    $row,
                    SearchHit::inLanguage($row->title, $row->title_ar),
                    [(string) __('legal_contracts.kinds.'.$row->kind), $row->legalEntity?->displayName(app()->getLocale() === 'ar' ? 'ar' : 'en')],
                    $row->created_at?->toDateString(),
                    ContractStanding::of($row),
                    (int) $row->legal_entity_id,
                ))->all(),
            ],
            // By its number. A tax number is found by whoever may read those of that company, and by nobody else.
            'legal_registration' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/entities',
                'named' => ['number'],
                'recency' => 'registered_on',
                'order' => 'desc',
                'query' => fn (string $like): Builder => LegalEntityRegistration::query()
                    ->with(['jurisdiction:id,name,name_ar', 'legalEntity:id,name,name_ar,short_name'])
                    ->where('number', 'ilike', $like)
                    ->where(fn (Builder $q): Builder => $q
                        ->whereNotIn('kind', LegalRegistrationKind::TAXES)
                        ->orWhereIn('legal_entity_id', $this->whereTaxNumbersAreRead($reader))),
                'present' => static fn ($rows): array => $rows->map(static fn (LegalEntityRegistration $row): array => SearchHit::of(
                    $row,
                    $row->number,
                    [
                        self::registeredFor((string) $row->kind),
                        SearchHit::named($row->jurisdiction),
                        $row->legalEntity?->displayName(app()->getLocale() === 'ar' ? 'ar' : 'en'),
                    ],
                    $row->registered_on?->toDateString(),
                    $row->status,
                    (int) $row->legal_entity_id,
                    to: RecordPage::about($row).'/who',
                ))->all(),
            ],
            'legal_product_file' => [
                'part' => CapabilityRegister::PRODUCTS,
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/products/files',
                'named' => ['(select p.name from products p where p.id = product_compliance_profiles.product_id)'],
                'recency' => 'id',
                'order' => 'desc',
                'query' => static fn (string $like): Builder => ProductComplianceProfile::query()
                    ->with(['product:id,name', 'jurisdiction:id,name,name_ar', 'legalEntity:id,name,name_ar,short_name'])
                    ->whereIn('product_id', self::productsCalled($like)),
                'present' => static fn ($rows): array => $rows->map(static fn (ProductComplianceProfile $file): array => SearchHit::of(
                    $file,
                    $file->product?->name,
                    [SearchHit::named($file->jurisdiction), $file->legalEntity?->displayName(app()->getLocale() === 'ar' ? 'ar' : 'en')],
                    null,
                    $file->research_state,
                    (int) $file->legal_entity_id,
                    (int) $file->company_id,
                ))->all(),
            ],
            // What a recall was called can say who was hurt or who sold it on. Its number and its product do not.
            'legal_recall' => [
                'part' => CapabilityRegister::PRODUCTS,
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/products/recalls',
                'named' => $parties ? ['title', 'reference'] : ['reference'],
                'recency' => 'opened_at',
                'order' => 'desc',
                'query' => static fn (string $like): Builder => ProductRecall::query()
                    ->with('product:id,name')
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('reference', 'ilike', $like)
                        ->when($parties, static fn (Builder $q): Builder => $q->orWhere('title', 'ilike', $like))
                        ->orWhereIn('product_id', self::productsCalled($like))),
                'present' => static function ($rows) use ($parties): array {
                    $whose = SearchHit::whose($rows);

                    return $rows->map(static fn (ProductRecall $recall): array => SearchHit::of(
                        $recall,
                        $parties ? $recall->title : $recall->reference,
                        [$recall->product?->name, $whose[(int) $recall->legal_entity_id] ?? null],
                        $recall->opened_at?->toDateString(),
                        $recall->state,
                        (int) $recall->legal_entity_id,
                        (int) $recall->company_id,
                    ))->all();
                },
            ],
            // What somebody wrote about a person is sealed and is never searched.
            'legal_harm_report' => [
                'part' => CapabilityRegister::PRODUCTS,
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/products/reports',
                'named' => ['reference'],
                'recency' => 'reported_on',
                'order' => 'desc',
                'query' => static fn (string $like): Builder => ProductAdverseEvent::query()
                    ->with(['product:id,name', 'jurisdiction:id,name,name_ar'])
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('reference', 'ilike', $like)
                        ->orWhere('batch', 'ilike', $like)
                        ->orWhereIn('product_id', self::productsCalled($like))),
                'present' => static function ($rows): array {
                    $whose = SearchHit::whose($rows);

                    return $rows->map(static fn (ProductAdverseEvent $report): array => SearchHit::of(
                        $report,
                        $report->reference,
                        [$report->product?->name, SearchHit::named($report->jurisdiction), $whose[(int) $report->legal_entity_id] ?? null],
                        $report->reported_on?->toDateString(),
                        $report->state,
                        (int) $report->legal_entity_id,
                        (int) $report->company_id,
                    ))->all();
                },
            ],
        ];
    }

    /** The areas somebody may open, each for the companies its part of the centre is on for. Null where that is none. */
    private function onOpenRegisters(Builder $rows, User $reader): ?Builder
    {
        $open = [];

        foreach (ComplianceModuleRegistry::every() as $key => $module) {
            if ($reader->hasPermission($module->permission)) {
                $open[$module->workspaces[0]][] = $key;
            }
        }

        $open = array_filter($open, fn (string $part): bool => $this->parts->entitiesOf($part) !== [], ARRAY_FILTER_USE_KEY);

        return $open === [] ? null : $rows->where(function (Builder $within) use ($open): void {
            foreach ($open as $part => $areas) {
                $within->orWhere(fn (Builder $one): Builder => $one
                    ->whereIn('module_key', $areas)
                    ->whereIn('legal_entity_id', $this->parts->entitiesOf($part)));
            }
        });
    }

    /** @return list<int> */
    private function whereTaxNumbersAreRead(User $reader): array
    {
        $disclosure = RegistrationDisclosure::visibleTo($reader);

        return array_values(array_filter($this->entities->ids(), $disclosure->opensAt(...)));
    }

    /** @return Builder<Product> the products this could be the name, the code or the barcode of */
    private static function productsCalled(string $like): Builder
    {
        return Product::query()
            ->where(static fn (Builder $q): Builder => $q
                ->where('name', 'ilike', $like)
                ->orWhere('default_code', 'ilike', $like)
                ->orWhere('barcode', 'ilike', $like))
            ->select('id');
    }

    private static function register(Model $row): ?string
    {
        $area = ComplianceModuleRegistry::get((string) $row->getAttribute('module_key'));

        return $area instanceof ComplianceModule ? SearchHit::inLanguage($area->label, $area->labelAr) : null;
    }

    /** What the number is for. An authority may register a company for something nobody here has a word for. */
    private static function registeredFor(string $kind): string
    {
        return LegalRegistrationKind::isKnown($kind) ? (string) __('legal_entities.registration_kinds.'.$kind) : $kind;
    }
}
