<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Models\ConnectSource;
use App\Models\FabricCase;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * What two sides next to each other mean: they agree; what is known accounts for what is missing; it is late but not
 * later than this one usually is; it is wrong; or nobody can tell, because the other side was not read that far or says
 * too little. Only the days this payer needed before make "late", and only what was read whole makes "wrong".
 */
final class Judgement
{
    /** @var array<string, list<Covered>> */
    private array $read = [];

    /** @var ?list<int> */
    private ?array $banks = null;

    public function __construct(private readonly TellsHowFarASourceGoes $runs, private readonly Tolerances $tolerances, private readonly int $company, private readonly CarbonImmutable $today, private readonly string $zone) {}

    /**
     * @param  object{kind: string, currency: string, expected: ?string, observed: ?string, parts: string, hint: string, waits_for: ?string, due_on: ?string, on_day: string, source_id: ?int}  $one
     * @return array{state: ?string, reason: string, difference: string, tolerance: string, rule: ?int, limits: list<string>} a state of null is that both sides agree
     */
    public function of(object $one): array
    {
        $expected = BigDecimal::of($one->expected ?? '0');
        $difference = $expected->minus($one->observed ?? '0');
        [$tolerance, $rule] = $this->tolerances->of($one->kind, trim($one->currency), $expected);
        $parts = json_decode($one->parts, true, 8, JSON_THROW_ON_ERROR);
        $known = array_reduce($parts, static fn (BigDecimal $sum, array $part): BigDecimal => $sum->plus((string) $part['amount']), BigDecimal::zero());
        [$state, $reason, $limits] = $this->said($one, $difference->minus($known)->abs()->isLessThanOrEqualTo($tolerance), $difference->abs()->isLessThanOrEqualTo($tolerance), $parts);

        return ['state' => $state, 'reason' => $reason, 'difference' => (string) $difference->toScale(6), 'tolerance' => (string) $tolerance->toScale(6), 'rule' => $rule, 'limits' => $limits];
    }

    /**
     * @param  list<array{code: string, amount: mixed}>  $parts
     * @return array{0: ?string, 1: string, 2: list<string>}
     */
    private function said(object $one, bool $isAccountedFor, bool $isEven, array $parts): array
    {
        if ($one->hint === WhatDiffers::BLIND) {
            return [FabricCase::OPEN, 'not_enough_evidence', ['one_side_says_too_little']];
        }

        if ($isEven) {
            return [null, 'agreed', []];
        }

        if ($isAccountedFor) {
            usort($parts, static fn (array $a, array $b): int => BigDecimal::of((string) $b['amount'])->abs()->compareTo(BigDecimal::of((string) $a['amount'])->abs()));

            return [FabricCase::EXPLAINED, $parts[0]['code'], []];
        }

        if ($one->hint !== WhatDiffers::WAITING) {
            return [FabricCase::OPEN, 'discrepancy', []];
        }

        if ($one->due_on === null) {
            return [FabricCase::OPEN, 'not_enough_evidence', ['usual_days_unknown']];
        }

        if ($this->today->toDateString() <= $one->due_on) {
            return [FabricCase::EXPLAINED, $one->observed === null ? 'timing' : 'split', []];
        }

        $limit = $this->notReadThrough($one);

        return $limit === null ? [FabricCase::OPEN, 'discrepancy', []] : [FabricCase::OPEN, 'not_enough_evidence', [$limit]];
    }

    /** Whether the side that is waited for was read whole over the days it should have come in. */
    private function notReadThrough(object $one): ?string
    {
        if ($one->waits_for === null) {
            return null;
        }

        $covers = $this->read[$one->waits_for] ??= $this->runs->among([$this->company], $one->waits_for);
        $these = match ($one->waits_for) {
            'movements' => array_filter($covers, fn (Covered $cover): bool => in_array($cover->source, $this->banks(), true)),
            'charges' => array_filter($covers, static fn (Covered $cover): bool => $cover->state !== Covered::NOT_READ),
            default => array_filter($covers, static fn (Covered $cover): bool => $cover->source === $one->source_id),
        };

        if ($one->waits_for === 'movements' && $this->banks() === []) {
            return 'no_bank_is_connected';
        }

        [$from, $to] = [CarbonImmutable::parse($one->on_day, $this->zone)->startOfDay(), CarbonImmutable::parse($one->due_on, $this->zone)->endOfDay()];

        return $these !== [] && array_all($these, static fn (Covered $cover): bool => $cover->has($from, $to)) ? null : 'not_read_that_far';
    }

    /** @return list<int> */
    private function banks(): array
    {
        return $this->banks ??= ConnectSource::query()->where('legal_entity_id', $this->company)->where('kind', 'bank_account')->where('state', ConnectSource::GIVEN)->pluck('id')->map(intval(...))->all();
    }
}
