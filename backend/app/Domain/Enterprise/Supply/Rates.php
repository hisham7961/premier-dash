<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Treasury\InOneCurrency;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;

/** Bills, prices and values in one currency, by the rates of the company, each asked for once in an answer. */
final class Rates
{
    /** @var array<int, LegalEntity> */
    private array $companies = [];

    /** @var array<string, ?Money> */
    private array $known = [];

    public function __construct(private readonly InOneCurrency $in) {}

    public function ownOf(int $company): string
    {
        return $this->in->ofTheCompany($this->company($company));
    }

    /** @return ?Money null where the amount, its currency or a rate of its day is not known */
    public function turned(int $company, ?string $amount, ?string $from, string $to, string $day): ?Money
    {
        $from = $from === null ? '' : trim($from);

        if ($amount === null || $from === '') {
            return null;
        }

        if ($from === $to) {
            return Money::of($amount, $to);
        }

        $key = implode('|', [$company, $amount, $from, $to, $day]);

        return array_key_exists($key, $this->known) ? $this->known[$key] : $this->known[$key] = $this->in->of($this->company($company), Metric::ok(Money::of($amount, $from)), $to, $day)['amount']->money();
    }

    /** What one of a currency is in another on a day. Null where there is no rate. */
    public function between(int $company, string $from, string $to, string $day): ?BigDecimal
    {
        return $this->in->rate($this->company($company), trim($from), $to, $day);
    }

    private function company(int $id): LegalEntity
    {
        return $this->companies[$id] ??= LegalEntity::query()->findOrFail($id);
    }
}
