<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Grounds;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Enterprise\Treasury\CashAhead;
use App\Domain\Enterprise\WhatIf\Asked;
use App\Domain\Enterprise\WhatIf\GroundTold;
use App\Domain\Enterprise\WhatIf\Present;
use App\Domain\Enterprise\WhatIf\TellsAGround;
use App\Domain\Intelligence\WhatIf\Models\TreasuryAhead;
use App\Domain\Intelligence\WhatIf\Models\Unit;
use App\Domain\Legal\EntityBooks;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;

/** The forecast of cash that exists, company by company, laid out as levers. What it holds is not worked out again. */
final readonly class TreasuryGround implements TellsAGround
{
    private const array NEEDS = [P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW, P::FINANCE_VIEW_BANK_BALANCES];

    /** What of the forecast stands behind each lever. */
    private const array PARTS = [
        'receipts' => ['receivables.in_window', 'told_money.in_window', 'planning_assumptions.expected_in'], 'operations' => ['recurring_costs.in_window'],
        'suppliers' => ['payables.in_window', 'commitments.in_window'], 'debt_and_tax' => ['taxes.filed.in_window', 'taxes.worked_out.in_window'], 'other' => ['legal_costs.in_window', 'planning_assumptions.expected_out'],
    ];

    public function __construct(private CashAhead $cash) {}

    public function model(): string
    {
        return TreasuryAhead::KEY;
    }

    public function permissions(): array
    {
        return self::NEEDS;
    }

    public function takesSeveral(): bool
    {
        return true;
    }

    public function tellsWhatCame(): bool
    {
        return false;
    }

    public function of(Asked $ask): GroundTold
    {
        $days = min(366, max(1, $ask->days->days()));

        return new GroundTold(['days' => Present::told((string) $days)], $this->parts($ask, $days), [Said::of('enterprise_whatif.ground.treasury', ['n' => $days])]);
    }

    /** @return array<string, array{name: string, values: array<string, Present>}> by the company, `c5` */
    public function parts(Asked $ask, int $days): array
    {
        $parts = [];

        foreach ($ask->named() as $id => $company) {
            $parts['c'.$id] = ['name' => $company->displayName(app()->getLocale()), 'values' => $this->values($ask, $company, $days)];
        }

        return $parts;
    }

    /** @return array<string, Present> */
    private function values(Asked $ask, LegalEntity $company, int $days): array
    {
        $books = EntityBooks::verifiedCompanies($company);
        $whyNot = $books === [] ? EntityBooks::whyNotOnOdoo($company) : EntityBooks::whyKeptApart($books);

        if ($whyNot !== null) {
            return array_fill_keys(['opening', 'receipts', 'operations', 'suppliers'], self::unknown('no_books'));
        }

        $told = $this->cash->statement($ask->reader, $company, $books, $ask->currency, $days);
        $restricted = $told->inputs['restricted_money']['at_the_banks'] ?? null;
        $values = ['opening' => Present::of($told->opening, Unit::MONEY, null, ...self::NEEDS), 'restricted' => $restricted instanceof Metric ? Present::of($restricted, Unit::MONEY, null, ...self::NEEDS) : self::unknown('restricted_not_told')];

        foreach (self::PARTS as $lever => $of) {
            $these = array_values(array_filter(array_map(static fn (string $at): mixed => data_get($told->inputs, $at), $of), static fn (mixed $one): bool => $one instanceof Metric));
            $these === [] || $values[$lever] = Present::of(Pooled::sum($these), Unit::MONEY, null, ...self::NEEDS);
        }

        return $values;
    }

    private static function unknown(string $why): Present
    {
        return Present::unknown(['en' => (string) __('enterprise_whatif.ground.'.$why, [], 'en'), 'ar' => (string) __('enterprise_whatif.ground.'.$why, [], 'ar')]);
    }
}
