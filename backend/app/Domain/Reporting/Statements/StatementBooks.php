<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Support\PeriodName;
use App\Models\Company;

/**
 * Whether one company's books can carry a statement for a span, and in which currency.
 *
 * Asked before any figure is read. A balance is everything that came before it, so books imported
 * back to a date can say what happened after that date and nothing about what was there on it.
 */
final readonly class StatementBooks
{
    /** @param  array{reason: string, en: string, ar: string}|null  $problem  `reason` is one of `Unavailable` */
    private function __construct(
        public Company $company,
        public ?string $currency,
        public ?array $problem,
    ) {}

    /** @param  bool  $balances  whether the statement states balances, or only what happened in the span */
    public static function of(Company $company, string $from, string $to, bool $balances): self
    {
        $id = (int) $company->id;
        $coverage = LedgerCoverage::of($id);
        $heldFrom = $coverage->heldFrom?->toDateString();

        if (! $coverage->everRead) {
            return new self($company, null, [
                'reason' => Unavailable::NEVER_SYNCED,
                'en' => 'This company\'s ledger has never been read from Odoo.',
                'ar' => 'لم يُقرأ دفتر الأستاذ لهذه الشركة من أودو قط.',
            ]);
        }

        if ($heldFrom !== null && ($balances || ! $coverage->reachesBackTo($from))) {
            return new self($company, null, ['reason' => Unavailable::BEFORE_COVERAGE] + ($balances ? [
                'en' => 'The ledger has only been read back to '.PeriodName::day($heldFrom, 'en').', so what each account carried in from before that day is not known.',
                'ar' => 'لم يُقرأ دفتر الأستاذ إلا رجوعاً إلى '.PeriodName::day($heldFrom, 'ar').'، فلا يُعرف ما كان مرحَّلاً في كل حساب قبل ذلك اليوم.',
            ] : [
                'en' => 'The ledger has only been read back to '.PeriodName::day($heldFrom, 'en').', so part of this period is missing from it.',
                'ar' => 'لم يُقرأ دفتر الأستاذ إلا رجوعاً إلى '.PeriodName::day($heldFrom, 'ar').'، فجزء من هذه الفترة ناقص منه.',
            ]));
        }

        $currencies = (new LedgerBalances)->currencies($id, $to);

        if (count($currencies) > 1) {
            return new self($company, null, [
                'reason' => Unavailable::MISSING_EXCHANGE_RATE,
                'en' => 'These books are kept in more than one currency ('.implode(', ', $currencies).'), and one column cannot hold both.',
                'ar' => 'دفاتر هذه الشركة ممسوكة بأكثر من عملة ('.implode('، ', $currencies).')، ولا يجتمعان في عمود واحد.',
            ]);
        }

        return new self($company, $currencies[0] ?? strtoupper((string) $company->currency_code), null);
    }

    /** The same problem as the answer to one figure. Only where there is one. */
    public function unavailable(): Metric
    {
        return Metric::unavailable($this->problem['reason'] ?? Unavailable::DATA_NOT_AVAILABLE, $this->problem['en'] ?? null, [], $this->problem['ar'] ?? null);
    }

    /** @param  list<string>  $columns */
    public function withheld(string $kind, string $from, string $to, array $columns): Statement
    {
        return new Statement(
            $kind, (int) $this->company->id, $this->company->displayName(), $this->currency,
            $from, $to, $columns, [], $this->problem,
        );
    }

    /**
     * @param  list<string>  $columns
     * @param  list<StatementLine>  $lines
     */
    public function drawn(string $kind, string $from, string $to, array $columns, array $lines): Statement
    {
        return new Statement(
            $kind, (int) $this->company->id, $this->company->displayName(), $this->currency,
            $from, $to, $columns, $lines,
        );
    }
}
