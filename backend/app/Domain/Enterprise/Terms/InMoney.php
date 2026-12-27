<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Contracts\WhatWasPromisedUs;
use App\Domain\Enterprise\Written\Papers;
use App\Domain\Fabric\Contracts\Span;
use App\Models\EnterpriseTerm;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * What the verified terms say in amounts, for the nights that look for missing money. Nobody is there to be asked, so a
 * privileged contract is not told of, and of the others only what follows for sure: a fee by the payment that is one share
 * and one amount, and what was earned on days that are over and told of whole.
 */
final readonly class InMoney implements WhatWasPromisedUs
{
    private const array KINDS = [EnterpriseTerm::FEE, EnterpriseTerm::COMMISSION, EnterpriseTerm::REBATE, EnterpriseTerm::BONUS];

    public function __construct(private Reckoning $reckoning, private EntityClock $clock) {}

    public function isKnown(int $company): bool
    {
        return self::terms($company, self::KINDS) !== [];
    }

    public function commissions(int $company): array
    {
        $told = [];

        foreach (self::terms($company, [EnterpriseTerm::FEE, EnterpriseTerm::COMMISSION]) as $one) {
            $tariff = Body::tariff($one);

            // A least, a most or a price before tax is held against each payment on the page of the terms, and not by the month.
            if ($one->connect_source_id !== null && $one->owes === EnterpriseTerm::WE && ($one->body['per'] ?? 'order') === 'payment' && ($one->body['tax'] ?? 'gross') !== 'net' && $tariff->least === null && $tariff->most === null) {
                $told[] = [
                    'source' => $one->connect_source_id, 'percent' => $tariff->percent ?? '0', 'each' => $tariff->fixed ?? '0', 'currency' => BigDecimal::of($tariff->fixed ?? '0')->isZero() ? null : $tariff->currency,
                    'from' => $one->holds_from->toDateString(), 'until' => Terms::lastDay($one), 'where' => 'term:'.$one->id,
                ];
            }
        }

        // Where two speak for one day of one source, neither alone says what may be taken.
        return array_values(array_filter($told, static fn (array $a): bool => ! array_any($told, static fn (array $b): bool => $b !== $a && $b['source'] === $a['source'] && $b['from'] <= ($a['until'] ?? '9999-12-31') && $a['from'] <= ($b['until'] ?? '9999-12-31'))));
    }

    /** No clause that is kept says how long a bill may stay away. */
    public function graceDays(int $company): array
    {
        return [];
    }

    public function credits(int $company): array
    {
        $told = [];

        foreach (self::terms($company, [EnterpriseTerm::REBATE, EnterpriseTerm::BONUS]) as $one) {
            $today = CarbonImmutable::parse($this->clock->today($one->legalEntity)->toDateString());

            foreach ($one->holds_from->greaterThan($today) ? [] : $this->reckoning->of($one, new Span($one->holds_from, $today), null)->periods() as $its) {
                if ($its->because === [] && $its->earned?->isPositive() === true) {
                    $told[] = [
                        'key' => $one->id.'-'.$its->stretch->from, 'amount' => $its->earned->rounded()->toDecimalString(), 'currency' => $its->earned->currency, 'credited' => $its->credited?->rounded()->toDecimalString() ?? '0',
                        'on_day' => $its->stretch->to, 'due_on' => null, 'where' => 'term:'.$one->id,
                    ];
                }
            }
        }

        return $told;
    }

    public function said(string $where, User $reader): ?string
    {
        $one = str_starts_with($where, 'term:') ? EnterpriseTerm::query()->withoutGlobalScopes()->with('paper')->find((int) substr($where, 5)) : null;

        return $one !== null && Terms::mayRead($one, $reader) ? Agreed::where($one) : null;
    }

    /**
     * @param  list<string>  $kinds
     * @return list<EnterpriseTerm>
     */
    private static function terms(int $company, array $kinds): array
    {
        return array_values(array_filter(Terms::speaking([$company], null, '0001-01-01', '9999-12-31', $kinds), static fn (EnterpriseTerm $one): bool => $one->paper !== null && ! in_array(Permissions::LEGAL_VIEW_PRIVILEGED, Papers::needs($one->paper), true)));
    }
}
