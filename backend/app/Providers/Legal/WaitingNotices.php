<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Calendar\Dates\ApprovalDates;
use App\Domain\Legal\Monitoring\SourceHealth;
use App\Domain\Legal\Products\ProductRequests;
use App\Domain\Legal\RecordPage;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Support\PeriodName;
use App\Models\Approval;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalSource;
use Illuminate\Database\Eloquent\Builder;

/**
 * What waits for a person and has no day of its own: a decision somebody asked for, and an official
 * source that nobody is reading.
 */
final class WaitingNotices
{
    use BidiText;

    public function __construct(private readonly ProductRequests $products) {}

    /** @return list<Candidate> the requests about this entity, or about none and no company either */
    public function decisions(?LegalEntity $entity): array
    {
        $requests = self::pending()
            ->when(
                $entity === null,
                static fn ($q) => $q->where('scope_kind', Approval::SCOPE_GLOBAL),
                static fn ($q) => $q->where('scope_kind', Approval::SCOPE_LEGAL_ENTITY)->where('legal_entity_id', $entity?->id),
            )
            ->orderBy('id')->get();
        // One about a product is for whoever reaches the company that keeps it, and not for the whole entity.
        $companies = $this->products->companiesOf($requests);

        return $requests
            ->map(fn (Approval $request): Candidate => $this->decision(
                $request, $entity?->displayName('en'), $entity?->displayName('ar'), $companies[(int) $request->id] ?? null,
            ))
            ->all();
    }

    /**
     * @param  list<int>  $companyIds
     * @return list<Candidate> the requests about a company and no legal entity
     */
    public function decisionsOf(array $companyIds): array
    {
        $names = Company::query()->whereKey($companyIds)->get()->keyBy('id');

        return self::pending()
            ->where('scope_kind', Approval::SCOPE_COMPANY)->whereIn('company_id', $companyIds)
            ->orderBy('id')->get()
            ->map(fn (Approval $request): Candidate => $this->decision(
                $request, $names->get($request->company_id)?->displayName(), $names->get($request->company_id)?->displayName(),
            ))
            ->all();
    }

    /**
     * Not the ones for an operation a guardrail holds: the guardrail says that itself, and says it
     * again when nobody has answered.
     *
     * @return Builder<Approval>
     */
    private static function pending(): Builder
    {
        return Approval::query()->pending()->where('operation', '!=', ApprovalOperation::GUARDRAIL_RELEASE);
    }

    /** @return list<Candidate> */
    public function sources(): array
    {
        return LegalSource::query()->where('review_state', LegalSource::ACCEPTED)->orderBy('id')->get()
            ->filter(static fn (LegalSource $source): bool => SourceHealth::isStale($source))
            ->map(static function (LegalSource $source): Candidate {
                $health = SourceHealth::of($source);
                $last = $source->last_succeeded_at?->toDateString();
                $body = static fn (string $locale): string => (string) __(
                    'monitoring.notice_source.'.($last === null ? 'never' : 'since'),
                    ['source' => self::isolated($locale === 'ar' ? ($source->name_ar ?? $source->name) : $source->name), 'on' => $last === null ? '' : PeriodName::day($last, $locale)],
                    $locale,
                );

                return new Candidate(
                    type: NotificationTypes::LEGAL_SOURCE_UNREACHABLE,
                    companyId: null,
                    // Read again and lost again is a second event. Unread for a month is still one.
                    dedupeKey: 'legal_source:'.$source->id.':'.$health.':'.($last ?? 'never'),
                    severity: 'warning',
                    title: (string) __('monitoring.notice_source.'.$health, [], 'en'),
                    titleAr: (string) __('monitoring.notice_source.'.$health, [], 'ar'),
                    body: $body('en'),
                    bodyAr: $body('ar'),
                    data: ['legal_source_id' => (int) $source->id, 'health' => $health, 'last_read_on' => $last],
                    deepLink: RecordPage::about($source),
                    ageExempt: true,
                    announceOnFirstRun: true,
                );
            })
            ->values()->all();
    }

    /** @param  int|null  $company  the company that keeps what it is about, where the request itself names only the entity */
    private function decision(Approval $request, ?string $whose, ?string $whoseAr, ?int $company = null): Candidate
    {
        $operation = (string) $request->operation;
        $company ??= $request->company_id === null ? null : (int) $request->company_id;
        $called = ApprovalDates::called($operation);
        $said = static fn (string $what, ?string $name, string $locale): string => (string) __(
            'monitoring.notice_decision.'.($name === null ? 'law' : 'whose'),
            ['what' => $what, 'whose' => self::isolated($name), 'on' => PeriodName::day((string) $request->requested_at?->toDateString(), $locale)],
            $locale,
        );

        return new Candidate(
            type: NotificationTypes::LEGAL_APPROVAL_PENDING,
            companyId: $company,
            dedupeKey: 'legal_approval:'.$request->id,
            severity: 'info',
            title: (string) __('monitoring.notice_decision.title', [], 'en'),
            titleAr: (string) __('monitoring.notice_decision.title', [], 'ar'),
            body: $said($called['en'], $whose, 'en'),
            bodyAr: $said($called['ar'], $whoseAr, 'ar'),
            data: ['approval_id' => (int) $request->id, 'operation' => $operation],
            deepLink: '/legal/approvals?request='.$request->id,
            ageExempt: true,
            announceOnFirstRun: true,
            legalEntityId: $request->legal_entity_id === null ? null : (int) $request->legal_entity_id,
            alsoRequires: array_values(array_filter([ApprovalOperation::permissionFor($operation)])),
            companyDecides: $company !== null,
            // Whoever asked cannot be the second person, and it is not waiting for them.
            notForUserId: ApprovalOperation::needsASecondPerson($operation) && $request->requested_by !== null
                ? (int) $request->requested_by
                : null,
        );
    }
}
