<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\AccountClass;
use App\Domain\Consolidation\Matching\Documents;
use App\Domain\Consolidation\Matching\KnownPartners;
use App\Domain\Consolidation\Matching\WithEachOther;
use App\Domain\Reporting\Statements\DocumentPostings;
use App\Domain\Reporting\Statements\PartnerBalances;
use App\Models\AccountingEntryLine;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationMatch;
use App\Models\Scopes\ConsolidationScope;

/**
 * The dealings between the companies of one report: which are verified and still hold, how many
 * documents of each company are still in the figures though the other side is in them too, and what
 * their ledgers hold with each other's contacts.
 *
 * A balance is of everything up to the last day, so a document from before the period counts as long as
 * something is still owed on it. A sale to a company that had not joined yet was a sale to somebody
 * else, and only what is still owed on it is inside the group.
 */
final readonly class IntercompanyDealings
{
    public function __construct(
        private Documents $documents,
        private KnownPartners $partners,
        private WithEachOther $between,
        private DocumentPostings $postings,
        private PartnerBalances $balances,
    ) {}

    /** @param  array<int, Taken>  $taken  the companies in the lines of the report */
    public function among(int $groupId, array $taken, string $from, string $to): Dealings
    {
        $companyIds = array_keys($taken);
        $matches = ConsolidationMatch::query()->withoutGlobalScope(ConsolidationScope::class)
            ->where('consolidation_group_id', $groupId)
            ->whereIn('seller_company_id', $companyIds)->whereIn('buyer_company_id', $companyIds)
            ->orderBy('id')->get()->groupBy('state');
        $verified = $matches->get(ConsolidationMatch::VERIFIED, collect());
        $waiting = $matches->get(ConsolidationMatch::CANDIDATE, collect());
        $documents = [];

        foreach ($verified->concat($waiting)->chunk(500) as $some) {
            $documents += $this->documents->byId([...$some->pluck('seller_invoice_id'), ...$some->pluck('buyer_invoice_id')], $companyIds);
        }

        $known = $this->partners->among($groupId, $companyIds);
        $open = $this->partners->open($groupId, $companyIds);
        [$standing, $changed] = Eliminations::standing($verified, $documents);
        [$standing, $withSomebodyElse] = $this->stillWithEachOther($groupId, $standing);
        $changed = [...$changed, ...$withSomebodyElse];
        // Nothing dated after the last day is in the figures, so nothing of it is taken out of them.
        $standing = array_values(array_filter($standing, static fn (array $one): bool => $one['sold']['on'] <= $to || $one['bought']['on'] <= $to));
        [$with, $names] = self::contacts($known, $open, $documents);
        $held = $moves = [];
        $latest = max([$from, ...array_values(array_map(static fn (Taken $one): string => $one->from, $taken))]);

        foreach ($taken as $company => $one) {
            $settled = [];

            foreach ($standing as $pair) {
                foreach (['sold', 'bought'] as $side) {
                    if ($pair[$side]['company'] === $company) {
                        $settled[] = $pair[$side]['move'];
                    }
                }
            }

            array_push($held, ...$this->held($one, $with[$company], $names[$company], $settled, $to));
            $moves[$company] = $this->postings->stillOpen($company, array_keys($with[$company]), $latest, $to);
        }

        $dealings = new Dealings($standing, $held, $with);
        $isIn = self::counts($taken, $dealings, $moves, $from, $to);
        $counts = array_fill_keys($companyIds, ['verified' => 0, 'waiting' => 0, 'changed' => 0, 'left_in' => 0, 'may_be' => 0]);
        $isSettled = $left = [];

        foreach ($standing as $pair) {
            foreach (['sold', 'bought'] as $side) {
                $isSettled[$pair[$side]['id']] = true;
                $counts[$pair[$side]['company']]['verified'] += Documents::isPosted($pair[$side]) && $pair[$side]['on'] >= $from && $pair[$side]['on'] <= $to ? 1 : 0;
            }
        }

        foreach (['waiting' => $waiting, 'changed' => $changed] as $why => $some) {
            foreach ($some as $match) {
                [$sold, $bought] = [$documents[(int) $match->seller_invoice_id] ?? null, $documents[(int) $match->buyer_invoice_id] ?? null];

                foreach (array_filter([$sold, $bought]) as $document) {
                    if (! isset($isSettled[$document['id']]) && $isIn($document, $sold['on'] ?? $document['on'], (int) $match->seller_company_id, (int) $match->buyer_company_id)) {
                        $counts[$document['company']][$why]++;
                        $left[$document['company']][$document['id']] = true;
                    }
                }
            }
        }

        foreach ($this->partners->standFor($groupId, $companyIds) as $company => $contacts) {
            foreach ($this->documents->inside($company, $contacts, [...Documents::SOLD, ...Documents::BOUGHT], $from, $to, $moves[$company]) as $document) {
                if (isset($isSettled[$document['id']]) || isset($left[$company][$document['id']]) || ! $isIn($document, $document['on'], $company, $document['with'] ?? $company)) {
                    continue;
                }

                if ($document['with'] === null) {
                    $counts[$company]['may_be']++;
                } else {
                    $left[$company][$document['id']] = true;
                }
            }

            $counts[$company]['left_in'] = count($left[$company] ?? []);
        }

        return $dealings->counting($counts);
    }

    /**
     * What companies in the lines earned on no invoice from those that are only influenced, since the
     * group had a part in both, and which of those paid something out of their equity to them.
     *
     * @param  array<int, Taken>  $taken  the companies in the lines of the report
     * @param  array<int, Taken>  $influenced  the ones taken in as one line
     * @return array{0: list<Held>, 1: array<string, true>} the second by receiver:payer
     */
    public function fromInfluenced(int $groupId, array $taken, array $influenced, string $to): array
    {
        $known = $influenced === [] ? [] : $this->partners->among($groupId, array_keys($taken + $influenced));
        $held = $paidOut = [];

        foreach ($influenced as $payer => $theirs) {
            foreach ($taken as $company => $one) {
                $since = max($one->from, $theirs->from);
                $with = array_fill_keys(array_keys($known[$company], $payer, true), 'company:'.$payer);
                $invoiced = array_column($this->documents->inside($company, array_fill_keys(array_keys($with), $payer), [...Documents::SOLD, ...Documents::BOUGHT], $since, $to), 'move');

                foreach ($this->held($one, $with, ['company:'.$payer => ['other' => $payer, 'name' => null]], $invoiced, $to) as $some) {
                    $days = array_filter($some->days, static fn (string $day): bool => $day >= $since, ARRAY_FILTER_USE_KEY);

                    if ($days !== [] && AccountClass::of($some->account->type, $some->account->group) === ConsolidationAccount::INCOME) {
                        $held[] = new Held($company, $some->with, $payer, null, $some->account, false, $days);
                    }
                }

                if ($this->balances->tookFromEquity($payer, array_keys($known[$payer], $company, true), $since, $to)) {
                    $paidOut[$company.':'.$payer] = true;
                }
            }
        }

        return [$held, $paidOut];
    }

    /**
     * The contacts of verified pairs asked again. Where one has turned out to be somebody else the pair
     * no longer counts, and where one is not known for certain it says so.
     *
     * @param  list<array{match: ConsolidationMatch, sold: array<string, mixed>, bought: array<string, mixed>}>  $standing
     * @return array{0: list<array{match: ConsolidationMatch, sold: array<string, mixed>, bought: array<string, mixed>, on_a_word: bool}>, 1: list<ConsolidationMatch>}
     */
    private function stillWithEachOther(int $groupId, array $standing): array
    {
        $hold = $not = [];

        foreach ($this->between->of($groupId, $standing) as $position => ['problem' => $problem, 'remark' => $remark]) {
            if ($problem === WithEachOther::SOMEBODY_ELSE) {
                $not[] = $standing[$position]['match'];
            } else {
                $hold[] = $standing[$position] + ['on_a_word' => ($problem ?? $remark) !== null];
            }
        }

        return [$hold, $not];
    }

    /**
     * Whether a document that nobody verified is in the figures of a report together with its other side.
     *
     * @param  array<int, Taken>  $taken
     * @param  array<int, list<int>>  $moves  documents from before the period or before a company joined on which something is still open
     */
    private static function counts(array $taken, Dealings $dealings, array $moves, string $from, string $to): \Closure
    {
        $isOpen = array_map(array_flip(...), $moves);

        return static function (array $document, string $soldOn, int $one, int $other) use ($taken, $dealings, $isOpen, $from, $to): bool {
            if (! Documents::isPosted($document) || $document['on'] > $to) {
                return false;
            }

            if ($document['on'] >= $from && $soldOn >= max($taken[$one]->from, $taken[$other]->from)) {
                return true;
            }

            $type = in_array($document['type'], Documents::SOLD, true) ? AccountingEntryLine::RECEIVABLE_TYPE : AccountingEntryLine::PAYABLE_TYPE;

            // Paid and not matched in Odoo it still reads as open there, and the accounts of the two show nothing any more.
            return isset($isOpen[$document['company']][$document['move']]) && ! $dealings->owed($document['company'], $dealings->with($document), $type)->isZero();
        };
    }

    /**
     * Whom every number of a contact stands for, and by name those of whom nobody knows which company they are.
     *
     * The contact on a document of a pair is among them even where nothing says who it is: how much of
     * the pair is still open is asked of its account too.
     *
     * @param  array<int, array<int, int>>  $known
     * @param  array<int, array<int, array<string, mixed>>>  $open
     * @param  array<int, array<string, mixed>>  $documents
     * @return array{0: array<int, array<int, string>>, 1: array<int, array<string, array{other: int|null, name: string|null}>>}
     */
    private static function contacts(array $known, array $open, array $documents): array
    {
        $with = $names = array_fill_keys(array_keys($known), []);

        foreach ($known as $company => $contacts) {
            foreach ($contacts as $number => $other) {
                $with[$company][$number] = 'company:'.$other;
                $names[$company]['company:'.$other] = ['other' => $other, 'name' => null];
            }

            foreach ($open[$company] as $number => $contact) {
                $with[$company] += array_fill_keys($contact['numbers'], 'contact:'.$number);
                $names[$company]['contact:'.$number] = ['other' => null, 'name' => $contact['name']];
            }
        }

        foreach ($documents as $document) {
            $company = $document['company'];
            $own = $document['business'] ?? $document['contact'];
            $stands = $with[$company][$document['contact'] ?? 0] ?? $with[$company][$document['business'] ?? 0] ?? ($own === null ? null : 'contact:'.$own);

            foreach ($stands === null ? [] : array_filter([$document['contact'], $document['business']]) as $number) {
                $with[$company][$number] ??= $stands;
                $names[$company][$stands] ??= ['other' => null, 'name' => null];
            }
        }

        return [$with, $names];
    }

    /**
     * @param  array<int, string>  $with
     * @param  array<string, array{other: int|null, name: string|null}>  $names
     * @param  list<int>  $settled  the entries of verified documents, of which only what is owed is read
     * @return list<Held>
     */
    private function held(Taken $taken, array $with, array $names, array $settled, string $to): array
    {
        $numbers = array_keys($with);
        $found = $this->balances->of($taken->company, $numbers, $taken->from, $to, $settled);
        $byDay = [];

        foreach ($found as $accounts) {
            foreach ($accounts as $account) {
                if (in_array(AccountClass::of($account->type, $account->group), [ConsolidationAccount::EQUITY, ...ConsolidationAccount::FLOWS], true) && $account->accountOdooId !== null) {
                    $byDay[$account->accountOdooId] = $account->accountOdooId;
                }
            }
        }

        $days = $this->balances->days($taken->company, $numbers, array_values($byDay), $to, $settled);
        $held = [];

        foreach ($found as $number => $accounts) {
            foreach ($accounts as $account) {
                // One that comes to nothing by now is kept: it says that the two dealt with each other there.
                if (AccountClass::isBeside($account->type)) {
                    continue;
                }

                $of = $names[$with[$number]];
                $held[] = new Held(
                    $taken->company, $with[$number], $of['other'], $of['name'], $account,
                    in_array($account->type, PartnerBalances::OWED, true), $days[$number][$account->key()] ?? [],
                );
            }
        }

        return $held;
    }
}
