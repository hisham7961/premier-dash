<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use App\Domain\Access\EntityClock;
use App\Domain\Fabric\Contracts\SaysSinceWhenItIsRead;
use App\Models\FabricCase;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use stdClass;

/**
 * Makes events of the cases somebody should look at, in the transaction that writes them down: that one is there, and
 * where it is money that did not come or came with less, that as well. Looked at again without anything new, it is the
 * event that is there already.
 */
final readonly class FromCases
{
    private const AT_ONCE = 1000;

    /** What a case is about, as it is called where it is read. */
    private const DATASETS = ['order' => 'orders', 'invoice' => 'invoices', 'charge' => 'charges', 'payout' => 'payouts', 'movement' => 'movements', 'parcel' => 'parcels', 'supply' => 'supplies'];

    public function __construct(private Hub $hub, private SaysSinceWhenItIsRead $since, private EntityClock $clock) {}

    /**
     * Inside the company.
     *
     * @param  list<array<string, mixed>>  $steps  as they are written: the case, what became of it and where it stands
     */
    public function tell(int $company, array $steps): void
    {
        $whats = array_column(array_filter($steps, static fn (array $one): bool => in_array($one['what'], ['opened', 'reopened', 'moved'], true) && in_array($one['state'], [FabricCase::OPEN, FabricCase::REOPENED], true)), 'what', 'fabric_case_id');

        if ($whats === []) {
            return;
        }

        $now = CarbonImmutable::now();
        $today = $this->clock->today(LegalEntity::query()->findOrFail($company));
        $since = $drafts = [];

        foreach (array_chunk(array_keys($whats), self::AT_ONCE) as $some) {
            foreach (FabricCase::query()->whereKey($some)->toBase()->get(['id', 'kind', 'about_kind', 'about_key', 'connect_source_id', 'currency', 'expected', 'observed', 'difference', 'reason', 'on_day', 'due_on', 'lock_version']) as $case) {
                $what = $whats[$case->id];
                $source = $case->connect_source_id === null ? null : (int) $case->connect_source_id;
                $of = self::DATASETS[$case->about_kind] ?? null;
                $day = CarbonImmutable::parse($case->due_on ?? $case->on_day, 'UTC');
                $from = $source === null || $of === null ? null : $since["{$source}:{$of}"] ??= $this->since->since($source, $of);

                foreach ($this->of($case, $what, $today) as [$type, $key, $facts, $about, $aboutKey]) {
                    // Of a source that was only connected today, a payout of last year is no news.
                    if ($day->greaterThanOrEqualTo($now->subDays(EventType::of($type)->days + 1)) || ($from !== null && $day->greaterThanOrEqualTo($from))) {
                        $drafts[] = new EventDraft($company, $type, $key, $now, $facts, $source, $about, $aboutKey);
                    }
                }
            }
        }

        $drafts === [] || $this->hub->tellAll($drafts);
    }

    /** @return list<array{0: string, 1: string, 2: array<string, mixed>, 3: string, 4: string}> type, key, facts, what it is about and by which number */
    private function of(stdClass $case, string $what, CarbonImmutable $today): array
    {
        $isMoney = trim((string) $case->currency) !== 'pcs';
        $money = static fn (string $amount): array => $isMoney ? ['amount' => self::amount($amount), 'currency' => trim((string) $case->currency)] : [];
        $told = $what === 'moved' ? [] : [[EventType::CASE_OPENED, "{$case->id}:{$case->lock_version}", $money((string) $case->difference) + ['kind' => $case->kind, 'reason' => $case->reason], 'case', (string) $case->id]];

        // One side says too little: nobody knows that anything is missing.
        if ($case->expected === null || bccomp((string) $case->expected, '0', 6) <= 0) {
            return $told;
        }

        // What came back is told again. A case that only moved tells of what it did not say before.
        $key = $case->id.($what === 'reopened' ? ":{$case->lock_version}" : '').':'.self::amount((string) $case->expected);
        // Less came as soon as the bank shows less. Late is only what was looked for as far as it should have come.
        $late = $case->reason !== 'discrepancy' || $case->due_on === null ? 0 : (int) CarbonImmutable::parse($case->due_on)->diffInDays(CarbonImmutable::parse($today->toDateString()));
        $its = match (true) {
            $case->kind === FabricCase::PAYOUT_BANK && $case->about_kind === 'payout' && $case->observed !== null => bccomp((string) $case->difference, '0', 6) > 0
                ? [EventType::PAYOUT_SHORT, "{$key}:".self::amount((string) $case->observed), $money((string) $case->observed) + ['expected' => self::amount((string) $case->expected), 'difference' => self::amount((string) $case->difference)], 'payouts'] : null,
            $case->kind === FabricCase::PAYOUT_BANK && $case->about_kind === 'payout' && $late > 0 => [EventType::PAYOUT_LATE, "{$key}:{$case->due_on}", $money((string) $case->expected) + ['expected_on' => $case->due_on, 'days' => $late], 'payouts'],
            $case->kind === FabricCase::COD && $case->observed === null && $late > 0 => [EventType::COD_LATE, "{$key}:{$case->due_on}", $money((string) $case->expected) + ['days' => $late], 'parcels'],
            default => null,
        };

        if ($its === null) {
            return $told;
        }

        // All of a day that wait for the same are no one fact, so the case is what it is about.
        return [...$told, str_starts_with((string) $case->about_key, FabricCase::OF_A_DAY) ? [...array_slice($its, 0, 3), 'case', (string) $case->id] : [...$its, (string) $case->about_key]];
    }

    /** Without the noughts behind it, as the facts are told. */
    private static function amount(string $given): string
    {
        return str_contains($given, '.') ? rtrim(rtrim($given, '0'), '.') : $given;
    }
}
