<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\RelatedDealings;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\Money;
use App\Domain\Reporting\Definition\LegalReports;
use App\Domain\Reporting\Statements\StatementLine;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\RelatedParty;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What was done with related parties, party by party: a row to a document or a payment, and what each
 * kind of them came to.
 *
 * Only a party that somebody had declared by the day of the dealing is here. What the register
 * cannot answer for is said among the rows, so that a short list is not read as a whole one.
 */
final readonly class RelatedDealingsRows implements LegalReports
{
    public function __construct(private CompanyContext $companies, private DeclaredParties $parties) {}

    public function answers(string $report): bool
    {
        return $report === self::RELATED_PARTY;
    }

    public function unmet(string $report, string $from, string $to): ?array
    {
        return $this->parties->unmet($from, $to, inTheBooks: true);
    }

    public function about(string $report, string $from, string $to, bool $arabic): array
    {
        return $this->parties->about($this->parties->entities($from, $to), $arabic);
    }

    public function rows(string $report, string $from, string $to): array
    {
        return array_merge(...array_map(function (Company $company) use ($from, $to): array {
            $entity = $this->parties->whose($company, $from, $to, inTheBooks: true);

            return $entity instanceof LegalEntity
                ? $this->ofCompany($company, $entity, $from, $to)
                : [self::remark($company, $entity)];
        }, array_values($this->companies->companies()->all())));
    }

    /** @return list<array<string, mixed>> */
    private function ofCompany(Company $company, LegalEntity $entity, string $from, string $to): array
    {
        $declared = $this->parties->of($entity, $from, $to);
        $done = $this->done($company, $entity, $declared, $from, $to);
        $isHere = static fn (RelatedParty $party): bool => (int) $party->partner?->odoo_connection_id === (int) $company->odoo_connection_id;
        // Somebody with a contact in two accounts is on the register once for each.
        $found = $declared->filter($isHere)->map(static fn (RelatedParty $party): string => mb_strtolower((string) $party->name))->all();
        $rows = [];
        $idle = 0;

        foreach ($declared as $id => $party) {
            if (isset($done[$id])) {
                $rows = [...$rows, ...$done[$id]];
            } elseif ($isHere($party)) {
                $idle++;
            } elseif (! in_array(mb_strtolower((string) $party->name), $found, true)) {
                // What was done with them may be in these books, and nothing in them can say so.
                $rows[] = self::remark($company, DeclaredParties::say('no_contact_chosen'), $this->with($company, $party));
            }
        }

        $unread = EntityBooks::whyNotReadBackTo([(int) $company->id], $from);

        return [...$rows, ...match (true) {
            $unread !== null => [self::remark($company, Unavailable::because($unread))],
            $idle > 0 => [self::remark($company, DeclaredParties::count('nothing_posted', $idle))],
            default => [],
        }];
    }

    /**
     * The dealings with each party, kind by kind and currency by currency, each closed by what it
     * came to. A credit note takes away from what was invoiced.
     *
     * @param  Collection<int, RelatedParty>  $declared
     * @return array<int, list<array<string, mixed>>> by the party's entry on the register
     */
    private function done(Company $company, LegalEntity $entity, Collection $declared, string $from, string $to): array
    {
        $kinds = [];

        $dealings = RelatedDealings::rows((int) $entity->id, [(int) $company->id], CarbonImmutable::parse($from), CarbonImmutable::parse($to))
            ->where('state', RelatedDealings::POSTED)
            ->orderBy('currency_code')->orderBy('on_day')->orderBy('id');

        foreach ($dealings->cursor() as $one) {
            $party = $declared[(int) $one->party_id];
            $amount = RelatedDealings::amountOf($one);
            $amount = $one->reverses ? $amount->negated() : $amount;
            $sum = $kinds[(int) $one->party_id][$one->flow][$amount->currency]['sum'] ?? Money::zero($amount->currency);

            $kinds[(int) $one->party_id][$one->flow][$amount->currency]['sum'] = $sum->plus($amount);
            $kinds[(int) $one->party_id][$one->flow][$amount->currency]['rows'][] = [
                ...$this->with($company, $party),
                ...self::both('kind', DeclaredParties::say('kinds.'.($one->reverses ? 'credit_' : '').$one->flow)),
                'date' => substr((string) $one->on_day, 0, 10),
                'document' => $one->name,
                'document_ar' => $one->name,
                'amount' => $amount->toDecimalString(),
                'currency' => $amount->currency,
                ...($one->reverses ? self::both('note', DeclaredParties::say('kinds.credit_'.$one->flow)) : []),
                // The document names the party, so it is opened only by somebody who may know the name.
                'source' => $one->what === 'document' && $this->parties->mayName($party) ? ['type' => 'invoice', 'id' => (int) $one->id] : null,
                'level' => StatementLine::ACCOUNT,
            ];
        }

        $done = [];

        foreach ($kinds as $id => $byKind) {
            foreach (RelatedDealings::FLOWS as $flow) {
                foreach ($byKind[$flow] ?? [] as $currency => ['sum' => $sum, 'rows' => $rows]) {
                    $done[$id] = [...$done[$id] ?? [], ...$rows, [
                        ...$this->with($company, $declared[$id]),
                        ...self::both('kind', DeclaredParties::say('kinds.'.$flow)),
                        ...self::both('document', DeclaredParties::say('totals.'.$flow)),
                        'amount' => $sum->toDecimalString(),
                        'currency' => $currency,
                        'level' => StatementLine::TOTAL,
                    ]];
                }
            }
        }

        return $done;
    }

    /** @return array<string, mixed> */
    private function with(Company $company, RelatedParty $party): array
    {
        return [
            'company' => $company->displayName(),
            ...self::both('party', $this->parties->name($party)),
            ...self::both('basis', DeclaredParties::say('bases.'.$party->basis)),
        ];
    }

    /**
     * @param  array{en: string, ar: string}  $said
     * @return array<string, string>
     */
    private static function both(string $column, array $said): array
    {
        return [$column => $said['en'], $column.'_ar' => $said['ar']];
    }

    /**
     * Something the list does not cover.
     *
     * @param  array{en: string, ar: string}  $because
     * @param  array<string, mixed>  $about
     * @return array<string, mixed>
     */
    private static function remark(Company $company, array $because, array $about = []): array
    {
        return ['company' => $company->displayName(), ...$about, ...self::both('note', $because), 'level' => StatementLine::MEMO];
    }
}
