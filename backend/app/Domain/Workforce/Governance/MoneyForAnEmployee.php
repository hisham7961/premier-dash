<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\SpendsForAnEmployee;
use App\Domain\Access\WhoPays;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\AiBudget;
use App\Models\WorkforcePolicy;

/** Money is spent for an employee where its office has a budget for it, does not forbid it and has not put it to rest. */
final readonly class MoneyForAnEmployee implements SpendsForAnEmployee
{
    public function __construct(private OfficeContext $offices, private Policies $policies, private HoldsInForce $holds) {}

    public function whyNot(?string $provider): ?string
    {
        $acting = $this->offices->acting();

        if ($acting?->deployment === null) {
            return WhoPays::NO_BUDGET_OF_THE_OFFICE;
        }

        $isPaidFor = AiBudget::query()->where(['scope' => AiBudget::WORKFORCE, 'workforce_office_id' => $acting->office->id, 'is_enabled' => true])->get()
            ->contains(static fn (AiBudget $one): bool => $one->isOfTheWholeOffice() && ($provider === null ? ($one->paid_sources ?? []) !== [] : in_array($provider, $one->paid_sources ?? [], true)));

        return match (true) {
            $this->policies->over($acting->office, $acting->deployment, Acts::SPEND, order: $acting->order)?->rule === WorkforcePolicy::FORBID => WhoPays::FORBIDDEN_BY_THE_OFFICE,
            $this->holds->onTheMoneyOf($acting->office) !== null => WhoPays::MONEY_OF_THE_OFFICE_RESTS,
            ! $isPaidFor => WhoPays::NO_BUDGET_OF_THE_OFFICE,
            default => null,
        };
    }
}
