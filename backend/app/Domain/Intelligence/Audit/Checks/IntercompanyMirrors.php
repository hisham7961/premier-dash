<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\LinkedCompanies;
use App\Domain\Intelligence\Audit\RegistrationNumbers;
use App\Domain\Intelligence\Audit\RelatedParties;
use App\Domain\Intelligence\Audit\RelatedParty;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\Invoice;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What one company billed another that belongs to the same owner, and whether the other booked it.
 *
 * Two companies of one Odoo account keep two sets of books and nothing makes them agree. The check
 * reads both, and only where somebody has said that they may be set side by side. What it finds is a
 * fact about both: it says which other company it involves, and nobody who may not open that one is
 * shown it.
 */
final class IntercompanyMirrors extends CompanyCheck
{
    /** Without a reference in common, how far apart two documents of one amount may be dated. */
    public const DAYS_APART = 10;

    /** How far around the period a document is looked for that is only dated elsewhere. */
    private const DAYS_AROUND = 92;

    /** What was sent last week may simply not have been entered yet. */
    private const GRACE_DAYS = 7;

    public function __construct(
        private readonly LinkedCompanies $companies,
        private readonly RelatedParties $register,
    ) {}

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
            'A document between two of your companies in the same Odoo account should exist twice, once in each. Two companies are compared only where they keep the books of one legal entity, or where a link between their two entities has been approved. The other company is recognised by its registration number, or by the contact chosen for it on the register of related parties. Its document is the one somebody paired with this one, otherwise one with the same reference, otherwise the only one of the same currency and total within '.self::DAYS_APART.' days. Documents of the last '.self::GRACE_DAYS.' days before Odoo was last read are given time.',
            'المستند بين شركتين من شركاتك في حساب أودو نفسه ينبغي أن يوجد مرتين، مرة لدى كل منهما. ولا تُقارَن شركتان إلا إذا كانت دفاترهما لكيان قانوني واحد، أو اعتُمد ربط بين كيانيهما. وتُعرَف الشركة الأخرى برقم تسجيلها، أو بجهة الاتصال المختارة لها في سجل الأطراف ذات العلاقة. ومستندها هو الذي ربطه شخص بهذا المستند، وإلا فالذي يحمل المرجع نفسه، وإلا فالوحيد الذي له العملة نفسها والإجمالي نفسه ولا يبعد تاريخه أكثر من '.self::DAYS_APART.' أيام. وتُمهَل مستندات آخر '.self::GRACE_DAYS.' أيام قبل آخر قراءة من أودو.',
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
            'Open the document and ask the other company\'s accountant for theirs. Enter the missing one in Odoo, quoting this document\'s number as its reference, or correct the total that is wrong. If theirs is there and was not recognised, pair the two on the page of related parties.',
            'افتح المستند واطلب من محاسب الشركة الأخرى مستنده المقابل. وأدخل الناقص في أودو مع ذكر رقم هذا المستند مرجعاً له، أو صحّح الإجمالي الخاطئ. وإن كان مستندهم موجوداً ولم يُتعرَّف عليه فاربط المستندين في صفحة الأطراف ذات العلاقة.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        $joined = $this->companies->joinedTo($books->companyId, $books->sisterIds);

        if ($joined === []) {
            // One sentence whatever is missing. To say which would be to say that something is there.
            return CheckResult::notChecked(self::said(
                'Two companies are compared only where they share an Odoo account, are both open to you, and either keep the books of one legal entity or belong to two entities with an approved link between them. There is no such pair here.',
                'لا تُقارَن شركتان إلا إذا كانتا في حساب أودو واحد وكلتاهما متاحة لك، وكانت دفاترهما لكيان قانوني واحد أو بين كيانيهما ربط معتمد. ولا يوجد هنا مثل ذلك.',
            ), CheckResult::NEEDS_ANOTHER_COMPANY);
        }

        if (! $books->hasRead('invoices', 'partners')) {
            return self::unread(
                'Documents, customers and suppliers are all needed here, and one of them has never been synchronised.',
                'يحتاج هذا الفحص إلى المستندات والعملاء والمورّدين معاً، ولم يُزامَن أحدها قط.',
            );
        }

        if (! $books->holdsAll('invoices')) {
            return self::stillReading();
        }

        $from = CarbonImmutable::parse($books->from())->subDays(self::DAYS_AROUND)->toDateString();
        $to = CarbonImmutable::parse($books->to())->addDays(self::DAYS_AROUND)->toDateString();
        $graceFrom = CarbonImmutable::parse($books->readOn('invoices'))->subDays(self::GRACE_DAYS)->toDateString();
        $numbers = RegistrationNumbers::ofCompanies($books->connectionId);
        $carrying = RegistrationNumbers::contacts($books->connectionId, array_values(array_map(strval(...), $numbers)));
        $missing = $differing = [];
        $examined = $recent = $several = $silent = $unknown = 0;

        foreach ($joined as $sisterId) {
            $theyAre = $this->knownAs($sisterId, $books->companyId, $carrying[$numbers[$sisterId] ?? ''] ?? [], $from, $to);

            if ($theyAre === []) {
                $unknown++;

                continue;
            }

            $ours = self::documents($books, $books->companyId, $theyAre, $from, $to);
            $asked = array_filter($ours, static fn (object $document): bool => $document->state === 'posted'
                && $document->on_date >= $books->from() && $document->on_date <= $books->to());

            if ($asked === []) {
                continue;
            }

            $examined += count($asked);
            $weAre = $this->knownAs($books->companyId, $sisterId, $carrying[$numbers[$books->companyId] ?? ''] ?? [], $from, $to);

            // Nothing of theirs can be told to be with us, so nothing of ours can be said to be missing.
            if ($weAre === []) {
                $silent += count($asked);

                continue;
            }

            $paired = $this->companies->paired($books->companyId, $sisterId);
            $theirs = self::documents($books, $sisterId, $weAre, $from, $to, array_values($paired));
            $answers = $this->companies->answers($ours, $theirs, $paired);

            foreach ($asked as $id => $document) {
                if (array_key_exists($id, $answers) && $answers[$id] === null) {
                    $several++;

                    continue;
                }

                $document->sister = $sisterId;
                $document->other = isset($answers[$id]) ? $theirs[$answers[$id]] : null;

                if ($document->other?->state !== 'posted') {
                    $document->on_date > $graceFrom ? $recent++ : $missing[] = $document;
                } elseif (! self::agree($document, $document->other)) {
                    $document->amount = $document->currency === $document->other->currency
                        ? (string) BigDecimal::of($document->total)->minus($document->other->total)
                        : null;
                    $differing[] = $document;
                }
            }
        }

        if ($unknown === count($joined)) {
            return CheckResult::notChecked(self::said(
                'Nothing in these books says which contact is the other company. It has no registration number of its own in Odoo that a contact here carries, and no contact was chosen for it on the register of related parties.',
                'لا شيء في هذه الدفاتر يبيّن أي جهة اتصال هي الشركة الأخرى. فلا رقم تسجيل خاصاً بها في أودو تحمله جهة اتصال هنا، ولم تُختَر لها جهة اتصال في سجل الأطراف ذات العلاقة.',
            ), CheckResult::NOT_CLASSIFIED);
        }

        if ($examined === 0) {
            return self::nothing(
                'No document posted in this period is with a contact known to be another of your companies.',
                'لم يُرحَّل في هذه الفترة مستند مع جهة اتصال معروف أنها شركة أخرى من شركاتك.',
            );
        }

        if ($silent === $examined) {
            return CheckResult::notChecked(self::said(
                'Nothing in the other company\'s books says which contact is this one, so nobody can tell from them what it booked. This company needs a registration number of its own in Odoo that a contact there carries, or a contact chosen for it on the other entity\'s register of related parties.',
                'لا شيء في دفاتر الشركة الأخرى يبيّن أي جهة اتصال هي هذه الشركة، فلا يُعرَف منها ما الذي سجّلته. ويلزم أن يكون لهذه الشركة رقم تسجيل خاص بها في أودو تحمله جهة اتصال هناك، أو أن تُختَر لها جهة اتصال في سجل الأطراف ذات العلاقة للكيان الآخر.',
            ), CheckResult::NOT_CLASSIFIED);
        }

        return (new Suspects($books))
            ->addListed('not_booked_by_the_other_company', 'invoice', self::said(
                'The other company has no posted document for this one.',
                'ليس لدى الشركة الأخرى مستند مُرحَّل يقابل هذا المستند.',
            ), $missing, self::describe())
            ->addListed('booked_with_another_total', 'invoice', self::said(
                'The other company booked this document with another total.',
                'سجّلت الشركة الأخرى هذا المستند بإجمالي مختلف.',
            ), $differing, self::describe())
            ->result($examined, ['documents_examined' => $examined], [
                self::unjudged(
                    $recent,
                    'Documents of the last '.self::GRACE_DAYS.' days before Odoo was last read, which the other company may not have entered by then.',
                    'مستندات من آخر '.self::GRACE_DAYS.' أيام قبل آخر قراءة من أودو، قد لا تكون الشركة الأخرى أدخلتها حينها.',
                ),
                self::unjudged(
                    $several,
                    'Documents that more than one of the other company\'s could answer. Somebody has to say which, on the page of related parties.',
                    'مستندات قد يقابلها أكثر من مستند لدى الشركة الأخرى. ولا بد أن يحدد شخص أيها المقصود، في صفحة الأطراف ذات العلاقة.',
                ),
                self::unjudged(
                    $silent,
                    'Documents with a company whose own books do not say which contact is this one, so nobody can tell from them what it booked.',
                    'مستندات مع شركة لا تبيّن دفاترها أي جهة اتصال هي هذه الشركة، فلا يُعرَف منها ما الذي سجّلته.',
                ),
                self::unjudged(
                    $unknown,
                    'Companies that no contact in these books is known to be.',
                    'شركات لا يُعرَف أن أي جهة اتصال في هذه الدفاتر هي إحداها.',
                ),
            ]);
    }

    /**
     * What stands for one company in the other's books: the contacts that carry its registration
     * number, and the one somebody chose for it on the other's register, for the days given there.
     *
     * A contact chosen for an entity that keeps two companies here says nothing of which one it is.
     *
     * @param  list<int>  $carrying  the contacts that carry its number
     * @return list<array{0: list<int>, 1: string, 2: string}> contacts, first day, last day
     */
    private function knownAs(int $companyId, int $inWhose, array $carrying, string $from, string $to): array
    {
        $chosen = array_filter(
            $this->register->of($inWhose, $from, $to) ?? [],
            static fn (RelatedParty $party): bool => $party->companyIds === [$companyId] && $party->partnerOdooIds !== [],
        );

        return [
            ...($carrying === [] ? [] : [[$carrying, $from, $to]]),
            ...array_values(array_map(
                static fn (RelatedParty $party): array => [$party->partnerOdooIds, max($from, $party->from), min($to, $party->until ?? $to)],
                $chosen,
            )),
        ];
    }

    /**
     * One company's documents with the other, whatever became of them. A draft or a cancelled one is
     * never the answer to a posted document, and it does explain why there is none.
     *
     * @param  list<array{0: list<int>, 1: string, 2: string}>  $known  as {@see self::knownAs()} gives it
     * @param  list<int>  $paired  ones somebody paired with a document of the other, whatever their day
     * @return array<int, object> by record
     */
    private static function documents(CompanyBooks $books, int $companyId, array $known, string $from, string $to, array $paired = []): array
    {
        $day = 'coalesce(i.invoice_date, i.date)';

        return DB::table('invoices as i')
            ->where('i.company_id', $companyId)
            ->where('i.odoo_connection_id', $books->connectionId)
            ->whereNull('i.removed_at')
            ->whereIn('i.move_type', [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES])
            ->where(static function (Builder $which) use ($known, $day, $paired): void {
                $which->whereIn('i.id', $paired);

                foreach ($known as [$contacts, $since, $until]) {
                    $which->orWhere(static fn (Builder $with): Builder => $with
                        ->whereBetween(DB::raw($day), [$since, $until])
                        ->where(static fn (Builder $who): Builder => $who
                            ->whereIn('i.partner_odoo_id', $contacts)
                            ->orWhereIn('i.commercial_partner_odoo_id', $contacts)));
                }
            })
            ->orderByRaw($day)->orderBy('i.odoo_id')
            ->selectRaw("i.id as record_id, i.odoo_id, coalesce(i.name, i.ref) as reference, {$day} as on_date")
            ->selectRaw('i.amount_total::numeric as amount, i.amount_total::numeric as total, i.amount_untaxed::numeric as untaxed')
            ->selectRaw('i.currency_code as currency, i.move_type as type, i.state, i.name, i.ref')
            ->get()->keyBy('record_id')->all();
    }

    private static function agree(object $ours, object $theirs): bool
    {
        return $ours->currency === $theirs->currency && BigDecimal::of($ours->total)->isEqualTo($theirs->total);
    }

    private static function describe(): Closure
    {
        return static fn (object $row): array => [
            // Whoever is shown this may open both companies, and it is asked again whenever it is shown.
            'other_company_id' => $row->sister,
            'values' => match (true) {
                $row->other === null => [],
                $row->other->state !== 'posted' => Fact::held([
                    Fact::text('Their document', 'مستندهم', $row->other->name ?? $row->other->ref),
                    $row->other->state === 'cancel'
                        ? Fact::words('Its state there', 'حالته لديهم', 'Cancelled', 'ملغى')
                        : Fact::words('Its state there', 'حالته لديهم', 'Draft', 'مسودة'),
                ]),
                default => [
                    Fact::text('Their document', 'مستندهم', (string) ($row->other->name ?? $row->other->ref)),
                    Fact::money('This document', 'هذا المستند', $row->total, $row->currency),
                    Fact::money('Their total', 'إجماليهم', $row->other->total, $row->other->currency),
                ],
            },
            'link' => Link::invoice($row->record_id),
        ];
    }
}
