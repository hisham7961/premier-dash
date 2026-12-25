<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Strategy\Officer\Mandates;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\LegalOfficerMandate;
use App\Models\StrategyCompany;
use App\Models\StrategyOfficerRun;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;

/**
 * The officers of law and strategy as employees of an office. Each has one record, one mandate and one history, which
 * stay in its own center: here is only its place among the others. An officer that works for the company of an office
 * by a mandate gets that place, as a draft, when the office opens.
 */
final readonly class Officers
{
    public const LEGAL = 'legal';

    public const STRATEGY = 'strategy';

    public function __construct(private StaffDesk $desk, private Mandates $mandates, private OfficeContext $offices) {}

    /**
     * Officers that work for a company of this office and have no place in it.
     *
     * @return list<string>
     */
    public function withoutAPlace(WorkforceOffice $office): array
    {
        $here = WorkforceDeployment::query()->where('office_id', $office->id)->where('state', '<>', WorkforceDeployment::RETIRED)
            ->whereHas('employee', static fn ($one) => $one->whereNotNull('officer'))->with('employee:id,officer')->get()->pluck('employee.officer')->all();

        return array_values(array_filter([self::LEGAL, self::STRATEGY], fn (string $one): bool => ! in_array($one, $here, true) && $this->worksFor($one, $office)));
    }

    /** Whether a mandate stands for a company of the office. */
    private function worksFor(string $officer, WorkforceOffice $office): bool
    {
        $companies = $office->companyIds();

        return $officer === self::LEGAL
            ? LegalOfficerMandate::query()->whereIn('legal_entity_id', $companies)->where('enabled', true)->exists()
            : array_any($companies, fn (int $one): bool => ! StrategyCompany::query()->where('legal_entity_id', $one)->where('is_stopped', true)->exists()
                && ($this->mandates->of($one)->approved !== null || StrategyOfficerRun::query()->where('legal_entity_id', $one)->exists()));
    }

    /**
     * A place for each of them, where whoever opens the office may give one. Where not, the office says that it is
     * missing, and whoever may draft employees gives it.
     *
     * @return list<string> the officers that have one now
     */
    public function takeTheirPlace(WorkforceOffice $office, User $by): array
    {
        return $this->offices->within($office->refresh(), $by, function (WorkforceOffice $office) use ($by): array {
            $placed = [];

            foreach ($this->withoutAPlace($office) as $officer) {
                // One that was retired here was retired by somebody, and stays so.
                if (WorkforceDeployment::query()->where('office_id', $office->id)->whereHas('employee', static fn ($one) => $one->where('officer', $officer))->exists()) {
                    continue;
                }

                [$made] = $this->desk->draft($office, new EmployeeDraft(template: self::roleOf($officer), kind: $office->isOfAGroup() ? 'group' : 'dedicated'), $by);
                $made !== null && $placed[] = $officer;
            }

            return $placed;
        }, evenWhileOff: true);
    }

    /** The role of the catalogue an officer is employed by. */
    public static function roleOf(string $officer): ?string
    {
        return array_find(TemplateCatalogue::all(), static fn (Template $one): bool => $one->officer === $officer)?->key;
    }
}
