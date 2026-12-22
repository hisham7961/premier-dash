<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\RegistrationNumbers;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What one company billed another that belongs to the same owner, and whether the other booked it.
 *
 * Two companies of one Odoo account keep two sets of books and nothing makes them agree. The check
 * reads both, so what it finds is a fact about both: it says which other company it involves, and
 * nobody who may not open that one is shown it.
 */
final class IntercompanyMirrors extends CompanyCheck
{
    /** The other side is often booked on another day, and at the turn of a month in another month. */
    private const WINDOW_DAYS = 31;

    /** What was sent last week may simply not have been entered yet. */
    private const GRACE_DAYS = 7;

    private const OTHER_SIDE = [
        'out_invoice' => 'in_invoice', 'out_refund' => 'in_refund', 'out_receipt' => 'in_receipt',
        'in_invoice' => 'out_invoice', 'in_refund' => 'out_refund', 'in_receipt' => 'out_receipt',
    ];

    public function key(): string
    {
        return 'intercompany_mirrors';
    }

    public function title(): array
    {
        return self::said('Companies agree on what passed between them', 'اتفاق الشركات على ما جرى بينها');
    }

    public function method(): array
    {
        return self::said(
            'A document between two of your companies in the same Odoo account should exist twice, once in each. The other company is recognised by its registration number alone. Its document is looked for by the reference it quotes, and otherwise by the same currency, the same total and a date within '.self::WINDOW_DAYS.' days. Documents of the last '.self::GRACE_DAYS.' days are given time.',
            'المستند بين شركتين من شركاتك في حساب أودو نفسه ينبغي أن يوجد مرتين، مرة لدى كل منهما. وتُعرَف الشركة الأخرى برقم تسجيلها وحده. ويُبحَث عن مستندها بالمرجع الذي تذكره، وإلا فبالعملة نفسها والإجمالي نفسه وبتاريخ لا يبعد أكثر من '.self::WINDOW_DAYS.' يوماً. وتُمهَل مستندات آخر '.self::GRACE_DAYS.' أيام.',
        );
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function confidence(): string
    {
        return Finding::WARNING;
    }

    public function remediation(): array
    {
        return self::said(
            'Open the document and ask the other company\'s accountant for theirs. Enter the missing one in Odoo, quoting this document\'s number as its reference, or correct the total that is wrong.',
            'افتح المستند واطلب من محاسب الشركة الأخرى مستنده المقابل. وأدخل الناقص في أودو مع ذكر رقم هذا المستند مرجعاً له، أو صحّح الإجمالي الخاطئ.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if ($books->sisterIds === []) {
            return CheckResult::notChecked(self::said(
                'Two companies of the same Odoo account are needed to compare one with the other, and only this one is in view.',
                'تلزم شركتان من حساب أودو نفسه لمقارنة إحداهما بالأخرى، ولا يظهر هنا إلا هذه الشركة.',
            ), CheckResult::NEEDS_ANOTHER_COMPANY);
        }

        if (! $books->hasRead('invoices', 'partners')) {
            return self::unread(
                'Documents, customers and suppliers are all needed here, and one of them has never been synchronised.',
                'يحتاج هذا الفحص إلى المستندات والعملاء والمورّدين معاً، ولم يُزامَن أحدها قط.',
            );
        }

        $numbers = RegistrationNumbers::ofCompanies([$books->companyId, ...$books->sisterIds]);
        $own = $numbers[$books->companyId] ?? null;
        $sisters = array_diff_key($numbers, [$books->companyId => true]);

        if ($own === null || $sisters === []) {
            return CheckResult::notChecked(self::said(
                'The companies have no registration number of their own in Odoo, so one cannot be recognised in the other\'s books.',
                'لا رقم تسجيل خاصاً لكل شركة في أودو، فلا يمكن التعرف على إحداها في دفاتر الأخرى.',
            ), CheckResult::NOT_CLASSIFIED);
        }

        $contacts = RegistrationNumbers::contacts($books->connectionId, [$own, ...array_values($sisters)]);
        $missing = $differing = [];
        $examined = $recent = 0;
        $graceFrom = CarbonImmutable::parse($books->today())->subDays(self::GRACE_DAYS)->toDateString();

        foreach ($sisters as $sisterId => $number) {
            $documents = $this->documents($books, $books->companyId, $contacts[$number], $books->from(), $books->to());

            if ($documents === []) {
                continue;
            }

            $theirs = $this->documents(
                $books, $sisterId, $contacts[$own],
                CarbonImmutable::parse($books->from())->subDays(self::WINDOW_DAYS)->toDateString(),
                CarbonImmutable::parse($books->to())->addDays(self::WINDOW_DAYS)->toDateString(),
            );
            $pairs = self::pair($documents, $theirs);

            foreach ($documents as $place => $document) {
                $examined++;
                $document->sister = $sisterId;
                $document->other = isset($pairs[$place]) ? $theirs[$pairs[$place]] : null;

                if ($document->other === null) {
                    $document->on_date > $graceFrom ? $recent++ : $missing[] = $document;
                } elseif (! self::agree($document, $document->other)) {
                    $document->amount = $document->currency === $document->other->currency
                        ? (string) BigDecimal::of($document->total)->minus($document->other->total)
                        : null;
                    $differing[] = $document;
                }
            }
        }

        if ($examined === 0) {
            return self::nothing(
                'No document between this company and another of yours was posted in this period.',
                'لم يُرحَّل في هذه الفترة مستند بين هذه الشركة وشركة أخرى من شركاتك.',
            );
        }

        return (new Suspects($books))
            ->addListed('not_booked_by_the_other_company', 'invoice', self::said(
                'The other company has no document for this one.',
                'لا مستند لدى الشركة الأخرى يقابل هذا المستند.',
            ), $missing, self::describe())
            ->addListed('booked_with_another_total', 'invoice', self::said(
                'The other company booked this document with another total.',
                'سجّلت الشركة الأخرى هذا المستند بإجمالي مختلف.',
            ), $differing, self::describe())
            ->result($examined, ['documents_examined' => $examined], [self::unjudged(
                $recent,
                'Documents of the last '.self::GRACE_DAYS.' days, which the other company may not have entered yet.',
                'مستندات من آخر '.self::GRACE_DAYS.' أيام، قد لا تكون الشركة الأخرى أدخلتها بعد.',
            )]);
    }

    /**
     * Posted documents of one company with these contacts.
     *
     * @param  list<int>  $contacts
     * @return list<object>
     */
    private function documents(CompanyBooks $books, int $companyId, array $contacts, string $from, string $to): array
    {
        return DB::table('invoices as i')
            ->where('i.company_id', $companyId)
            ->where('i.odoo_connection_id', $books->connectionId)
            ->whereNull('i.removed_at')
            ->where('i.state', 'posted')
            ->whereIn('i.move_type', array_keys(self::OTHER_SIDE))
            ->whereBetween('i.invoice_date', [$from, $to])
            ->where(static fn ($who) => $who->whereIn('i.partner_odoo_id', $contacts)->orWhereIn('i.commercial_partner_odoo_id', $contacts))
            ->orderBy('i.invoice_date')->orderBy('i.odoo_id')
            ->selectRaw('i.id as record_id, i.odoo_id, coalesce(i.name, i.ref) as reference, i.invoice_date as on_date, i.amount_total::numeric as amount')
            ->selectRaw('i.amount_total::numeric as total, i.currency_code as currency, i.move_type as type, i.name, i.ref')
            ->get()->all();
    }

    /**
     * Each document beside the one that answers it, taking none of theirs twice. A quoted number
     * comes first, because two invoices of the same month and the same total are quite ordinary.
     *
     * @param  list<object>  $ours
     * @param  list<object>  $theirs
     * @return array<int, int>
     */
    private static function pair(array $ours, array $theirs): array
    {
        $numbered = $quoting = $worth = [];

        foreach ($theirs as $at => $other) {
            $numbered[self::plain($other->name)][] = $at;
            $worth[self::worth($other)][] = $at;

            foreach (self::quoted($other->ref) as $number) {
                $quoting[$number][] = $at;
            }
        }

        // The buyer quotes the seller's number, whichever of the two is being examined.
        $byNumber = static fn (object $document): array => array_merge(
            $document->name === null ? [] : $quoting[self::plain($document->name)] ?? [],
            ...array_map(static fn (string $number): array => $numbered[$number] ?? [], self::quoted($document->ref)),
        );
        $byWorth = static fn (object $document): array => array_filter(
            $worth[self::worth($document)] ?? [],
            static fn (int $at): bool => self::daysApart($document, $theirs[$at]) <= self::WINDOW_DAYS,
        );
        $pairs = $taken = [];

        foreach ([$byNumber, $byWorth] as $candidates) {
            foreach ($ours as $place => $document) {
                if (isset($pairs[$place])) {
                    continue;
                }

                $nearest = null;

                foreach ($candidates($document) as $at) {
                    if (isset($taken[$at]) || $theirs[$at]->type !== self::OTHER_SIDE[$document->type]) {
                        continue;
                    }

                    if ($nearest === null || self::daysApart($document, $theirs[$at]) < self::daysApart($document, $theirs[$nearest])) {
                        $nearest = $at;
                    }
                }

                if ($nearest !== null) {
                    $pairs[$place] = $nearest;
                    $taken[$nearest] = true;
                }
            }
        }

        return $pairs;
    }

    private static function plain(?string $number): string
    {
        return mb_strtolower(trim((string) $number));
    }

    /** @return list<string> the document numbers written in a reference */
    private static function quoted(?string $reference): array
    {
        return array_values(array_unique(array_filter(
            array_map(self::plain(...), preg_split('/[,;\s]+/', (string) $reference) ?: []),
            static fn (string $number): bool => $number !== '',
        )));
    }

    private static function worth(object $document): string
    {
        return $document->currency.'|'.BigDecimal::of($document->total)->strippedOfTrailingZeros();
    }

    private static function agree(object $ours, object $theirs): bool
    {
        return $ours->currency === $theirs->currency && BigDecimal::of($ours->total)->isEqualTo($theirs->total);
    }

    private static function daysApart(object $ours, object $theirs): int
    {
        return (int) abs(CarbonImmutable::parse((string) $ours->on_date)->diffInDays(CarbonImmutable::parse((string) $theirs->on_date)));
    }

    private static function describe(): \Closure
    {
        return static fn (object $row): array => [
            // Whoever is shown this may open both companies, and it is checked again when they ask.
            'other_company_id' => $row->sister,
            'values' => $row->other === null ? [] : [
                Fact::text('Their document', 'مستندهم', (string) ($row->other->name ?? $row->other->ref)),
                Fact::money('This document', 'هذا المستند', $row->total, $row->currency),
                Fact::money('Their total', 'إجماليهم', $row->other->total, $row->other->currency),
            ],
            'link' => Link::invoice($row->record_id),
        ];
    }
}
