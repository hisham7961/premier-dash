<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Analytics\UnknownExpenses;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Quality\Finding;
use App\Domain\Quality\KeptForItsAccount;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use App\Domain\Support\Figures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Expenses whose kind neither Odoo nor anybody here has said, company by company.
 *
 * Their amount is in the net profit and in no figure of a known kind, so every such figure is an
 * estimate for as long as one stands in its period. This says how much that is, of how much, and where a
 * kind can be proposed.
 */
final class ExpensesOfUnknownKind extends MirrorCheck implements KeptForItsAccount
{
    /** Of all expenses, the share from which a figure of a known kind is no longer much to go by. */
    private const MUCH = '10';

    public function key(): string
    {
        return 'expenses_of_unknown_kind';
    }

    public function dataset(): string
    {
        return 'accounting entries';
    }

    public function permission(): string
    {
        return UnknownExpenses::PERMISSION;
    }

    public function affectedMetrics(): array
    {
        return ['operating_expenses', 'operating_profit', 'gross_profit', 'cost_of_sales', 'depreciation_expense', 'cash_operating_expenses'];
    }

    protected function label(): string
    {
        return 'Expenses of a kind not known';
    }

    protected function labelAr(): string
    {
        return 'مصروفات غير معروفة الصنف';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Give the account a type in Odoo and synchronise again: what Odoo says always counts. Where that cannot be done, propose a kind for the account on the page of expense accounts without a kind. It counts once somebody else has approved it.',
            'ar' => 'حدِّد نوع الحساب في أودو ثم زامِن من جديد، فما يقوله أودو هو المعتمد دائماً. وإن تعذّر ذلك فاقترح صنفاً للحساب في صفحة حسابات المصروفات التي لا صنف لها، ويُحتسب بعد أن يعتمده شخص آخر.',
        ];
    }

    public function run(QualityScope $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $verifiedAt = $this->mirrorWrittenAt($scope->connectionIds());
        $found = [];
        $said = 0;

        foreach ((new UnknownExpenses)->coverage($scope->companyIds) as $companyId => $currencies) {
            foreach ($currencies as $one) {
                $said++;

                if ($one['postings'] > 0) {
                    $found[] = $this->ofOneCompany($companyId, $one, $scope, $verifiedAt);
                }
            }
        }

        return $found !== [] ? $found : [$this->clean(
            $said === 0 ? [
                'en' => 'No expense is posted in these companies, so none is without a kind.',
                'ar' => 'لا مصروفات مُرحَّلة في هذه الشركات، فلا مصروف بلا صنف.',
            ] : [
                'en' => 'The kind of every posted expense is known.',
                'ar' => 'صنف كل مصروف مُرحَّل معروف.',
            ],
            [], $verifiedAt,
        )];
    }

    /** @param  array{currency: string, postings: int, accounts: int, without_an_account: int, amount: string, all: string, classified: string}  $one */
    private function ofOneCompany(int $companyId, array $one, QualityScope $scope, ?string $verifiedAt): Finding
    {
        $all = BigDecimal::of($one['all']);
        $share = $all->isPositive() ? BigDecimal::of($one['amount'])->multipliedBy(100)->dividedBy($all, 1, RoundingMode::HalfUp) : null;
        $decimals = CurrencyPrecision::for($one['currency']);
        $amount = Figures::group((string) BigDecimal::of($one['amount'])->toScale($decimals, RoundingMode::HalfUp)).' '.$one['currency'];
        $total = Figures::group((string) $all->toScale($decimals, RoundingMode::HalfUp)).' '.$one['currency'];
        $connectionId = $scope->connectionOf($companyId);

        return $this->confirmed(
            $share === null || $share->abs()->isGreaterThanOrEqualTo(self::MUCH) ? Finding::HIGH : Finding::MEDIUM,
            [
                'en' => 'The kind of some expenses is not known: '.$amount,
                'ar' => 'صنف بعض المصروفات غير معروف: '.$amount,
            ],
            [
                'en' => 'All expenses of this company come to '.$total.($share === null ? '.' : ', and '.$share.'% of that is of a kind nobody has said.')
                    .' The amount is taken off the net profit. It stands beside the operating expenses, the gross profit and the operating profit and is in none of them.',
                'ar' => 'مجموع مصروفات هذه الشركة '.$total.($share === null ? '.' : '، ومنها '.$share.'% لم يذكر أحد صنفها.')
                    .' والمبلغ مطروح من صافي الربح، ويُذكر إلى جانب المصروفات التشغيلية وإجمالي الربح والربح التشغيلي وليس في أي منها.',
            ],
            [
                'accounts' => $one['accounts'],
                'postings' => $one['postings'],
                'postings_whose_account_is_not_here' => $one['without_an_account'],
                'amount' => (string) BigDecimal::of($one['amount'])->toScale($decimals, RoundingMode::HalfUp),
                'all_expenses' => (string) $all->toScale($decimals, RoundingMode::HalfUp),
                'currency' => $one['currency'],
                'share_percent' => $share === null ? null : (string) $share,
            ],
            $connectionId, $connectionId === null ? null : $scope->connectionName($connectionId),
            $companyId, $scope->companyName($companyId), $verifiedAt,
        )->opens('/finance/account-kinds');
    }
}
