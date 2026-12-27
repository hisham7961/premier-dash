<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Domain\Fabric\Trust\Conflicts;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Models\FabricDrift;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Looks at what the sources of one company told last: whether any of it contradicts, changed its shape or is far from usual. */
final readonly class LooksAround
{
    public function __construct(private Conflicts $conflicts, private ShapeOfReadings $shape, private UnusualDays $unusual, private NotificationDispatcher $dispatcher) {}

    public function in(int $company): void
    {
        $this->conflicts->look($company);
        $changed = $this->shape->look($company);
        $this->unusual->look($company);

        // One notice for a source, however many of its fields went at once.
        foreach (collect($changed)->groupBy('connect_source_id') as $source => $its) {
            rescue(fn () => $this->tell($company, (int) $source, $its->sortBy(static fn (FabricDrift $one): int => $one->kind === FabricDrift::FIELD ? 0 : 1)->first()));
        }
    }

    private function tell(int $company, int $source, FabricDrift $first): void
    {
        $name = (string) DB::table('connect_sources')->where('legal_entity_id', $company)->where('id', $source)->value('name');
        $said = static fn (string $key, string $language): string => (string) __('enterprise_trust.notice.'.$key, ['source' => $name, 'field' => FieldNames::of($first->field, $language)], $language);
        $body = $first->kind === FabricDrift::FIELD ? 'shape_field' : 'shape_word';
        $people = User::query()->where('is_active', true)->with(['role.permissions', 'permissionOverrides', 'companyAccess'])->orderBy('id')->get()
            ->filter(static fn (User $one): bool => OpenCompanies::whyNot($one, $company, Permissions::ENTERPRISE_VIEW_TRUST) === null && OpenCompanies::whyNot($one, $company, Permissions::ENTERPRISE_CONNECT) === null);

        foreach ($people as $person) {
            $this->dispatcher->dispatch(new Candidate(
                type: NotificationTypes::ENTERPRISE_SOURCE, companyId: null, dedupeKey: "enterprise_source:shape:{$source}:{$first->id}", severity: 'warning',
                title: $said('shape_title', 'en'), titleAr: $said('shape_title', 'ar'), body: $said($body, 'en'), bodyAr: $said($body, 'ar'),
                data: ['source_id' => $source], deepLink: '/enterprise/questions?entity='.$company,
                onlyForUserId: (int) $person->id, ageExempt: true, announceOnFirstRun: true, legalEntityId: $company, needsCompanies: CompanyAuthority::companiesBehind($company),
            ), new DetectionWindow(null, now()->toImmutable()));
        }
    }
}
