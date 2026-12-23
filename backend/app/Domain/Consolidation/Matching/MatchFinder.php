<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Matching;

use App\Domain\Access\AuditLogger;
use App\Domain\Consolidation\Holding;
use App\Domain\Consolidation\Papers\StructurePaper;
use App\Domain\Consolidation\Ports\PairsDocuments;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationMatch;
use App\Models\ConsolidationStructure;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Proposes which documents of two companies are one dealing, for a person to verify.
 *
 * It looks at what each company holds with a partner that is another company of the group. What it
 * proposes carries why it was proposed, and changes no figure. A pair somebody refused is not proposed
 * again.
 */
final readonly class MatchFinder
{
    /** A year and a few days: more documents than that are found a year at a time. */
    public const LONGEST_DAYS = 370;

    /** How far outside the period the other side is looked for: a bill is often entered a month late. */
    private const DAYS_AROUND = 45;

    public function __construct(
        private Holding $holding,
        private KnownPartners $partners,
        private Documents $documents,
        private PairsDocuments $pairing,
        private AuditLogger $audit,
    ) {}

    /** @return array{proposed: int, known: int, alone: int} proposed now, there already, and documents with nothing on the other side */
    public function find(ConsolidationGroup $group, string $from, string $to, User $by): array
    {
        $companies = self::counted($group, $this->holding->of($group));
        $known = $this->partners->among($companies);
        [$first, $last] = [
            CarbonImmutable::parse($from)->subDays(self::DAYS_AROUND)->toDateString(),
            CarbonImmutable::parse($to)->addDays(self::DAYS_AROUND)->toDateString(),
        ];
        $sold = $bought = [];

        foreach ($companies as $company) {
            $sold[$company] = $this->documents->inside($company, $known[$company], Documents::SOLD, $first, $last);
            $bought[$company] = $this->documents->inside($company, $known[$company], Documents::BOUGHT, $first, $last);
        }

        [$pairs, $alone] = $this->paired($companies, $sold, $bought, $from, $to);

        return DB::transaction(function () use ($group, $pairs, $alone, $by): array {
            ConsolidationGroup::query()->whereKey($group->id)->lockForUpdate()->first();
            $new = $this->unknown($group, $pairs);

            foreach ($new as $pair) {
                ConsolidationMatch::query()->create([
                    'consolidation_group_id' => $group->id, ...$pair, 'state' => ConsolidationMatch::CANDIDATE, 'proposed_by' => $by->id,
                ]);
            }

            if ($new !== []) {
                $this->audit->log('finance.consolidation.matches_proposed', $group, [], ['proposed' => count($new)], $by, (int) $group->company_id);
            }

            return ['proposed' => count($new), 'known' => count($pairs) - count($new), 'alone' => $alone];
        });
    }

    /**
     * Without the copy of a company that is kept twice, once somebody said which of the two counts.
     *
     * @param  list<int>  $companies
     * @return list<int>
     */
    public static function counted(ConsolidationGroup $group, array $companies): array
    {
        $approved = ConsolidationStructure::query()->where('consolidation_group_id', $group->id)
            ->where('status', ConsolidationStructure::APPROVED)
            ->orderByDesc('effective_from')->orderByDesc('version')->with('rulings')->first();
        $copies = $approved === null ? [] : $approved->rulings->map(StructurePaper::copy(...))->filter()->all();

        return array_values(array_diff($companies, $copies));
    }

    /**
     * @param  list<int>  $companies
     * @param  array<int, list<array<string, mixed>>>  $sold
     * @param  array<int, list<array<string, mixed>>>  $bought
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    private function paired(array $companies, array $sold, array $bought, string $from, string $to): array
    {
        $pairs = [];
        $within = static fn (array $one): bool => Documents::isPosted($one) && $one['on'] >= $from && $one['on'] <= $to;
        $documents = $found = [];

        foreach ($companies as $seller) {
            foreach ($companies as $buyer) {
                $ours = array_values(array_filter($sold[$seller], static fn (array $one): bool => $one['with'] === $buyer));
                $theirs = array_values(array_filter($bought[$buyer], static fn (array $one): bool => $one['with'] === $seller));
                $documents = [...$documents, ...array_column(array_filter([...$ours, ...$theirs], $within), 'id')];

                foreach ($ours === [] || $theirs === [] ? [] : $this->pairing->pairs($ours, $theirs, $from, $to) as $pair) {
                    array_push($found, $pair['sold'], $pair['bought']);
                    $pairs[] = [
                        'seller_company_id' => $seller, 'buyer_company_id' => $buyer,
                        'seller_invoice_id' => $pair['sold'], 'buyer_invoice_id' => $pair['bought'],
                        'basis' => $pair['basis'], 'remarks' => $pair['remarks'],
                    ];
                }
            }
        }

        return [$pairs, count(array_diff(array_unique($documents), $found))];
    }

    /**
     * @param  list<array<string, mixed>>  $pairs
     * @return list<array<string, mixed>>
     */
    private function unknown(ConsolidationGroup $group, array $pairs): array
    {
        $there = $verified = [];

        foreach (ConsolidationMatch::query()->where('consolidation_group_id', $group->id)->toBase()->get(['seller_invoice_id', 'buyer_invoice_id', 'state']) as $one) {
            $there[$one->seller_invoice_id.':'.$one->buyer_invoice_id] = true;

            if ($one->state === ConsolidationMatch::VERIFIED) {
                $verified[(int) $one->seller_invoice_id] = $verified[(int) $one->buyer_invoice_id] = true;
            }
        }

        return array_values(array_filter($pairs, static fn (array $pair): bool => ! isset($there[$pair['seller_invoice_id'].':'.$pair['buyer_invoice_id']])
            && ! isset($verified[$pair['seller_invoice_id']]) && ! isset($verified[$pair['buyer_invoice_id']])));
    }
}
