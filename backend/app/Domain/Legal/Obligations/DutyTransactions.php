<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Money\Money;
use App\Models\Invoice;
use App\Models\LegalEntity;
use App\Models\LegalObligationEvidence;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The entries of the books that can show a duty was met: what was paid, and the bills and invoices.
 *
 * Only those of the companies the duty's own entity is verified to run, and of them the ones this
 * reader may open, by the permissions their own pages ask for. An entry is never proposed as proof.
 * A person says that this is it.
 */
final readonly class DutyTransactions
{
    public const PAYMENT = 'payment';

    public const INVOICE = 'invoice';

    /** @var list<string> */
    public const WHAT = [self::PAYMENT, self::INVOICE];

    /** The entry counts in the books as it is. */
    public const STANDS = 'stands';

    /** It is there and counts for nothing: cancelled, or a draft again. */
    public const SET_ASIDE = 'set_aside';

    /** The books have it no longer. What was recorded of it stays. */
    public const GONE = 'gone';

    private const COUNTED = [self::PAYMENT => Payment::SETTLED_STATES, self::INVOICE => ['posted']];

    /** How many of each are offered at once. Whoever wants an older one types its number. */
    private const OFFERED = 15;

    /** What opens every one of them. Without the second, what was paid out and what was bought is left out. */
    public const NEEDS = [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PAYABLES];

    public function __construct(private ReadableBooks $books) {}

    /**
     * What somebody may choose from, the latest first.
     *
     * @return list<array<string, mixed>>
     */
    public function offered(LegalEntity $entity, User $reader, string $words = ''): array
    {
        $found = [];

        foreach (self::WHAT as $what) {
            $dated = $what === self::PAYMENT ? 'date' : 'invoice_date';
            $rows = $this->readable($entity, $reader, $what)
                ->whereIn('state', self::COUNTED[$what])
                ->when($words !== '', static function (Builder $query) use ($what, $words): void {
                    $like = '%'.addcslashes($words, '%_\\').'%';
                    $query->where(static fn (Builder $any): Builder => $any
                        ->where('name', 'ilike', $like)
                        ->orWhere('partner_name', 'ilike', $like)
                        ->orWhere($what === self::PAYMENT ? 'memo' : 'ref', 'ilike', $like));
                })
                ->orderByDesc($dated)->orderByDesc('id')
                ->limit(self::OFFERED)
                ->get();

            foreach ($rows as $row) {
                $found[] = self::shown($row);
            }
        }

        usort($found, static fn (array $a, array $b): int => [$b['on'], $b['id']] <=> [$a['on'], $a['id']]);

        return $found;
    }

    /** What an entry is called where nobody typed a reference: by the number it has in the books. */
    public static function numbered(Payment|Invoice $entry): string
    {
        return $entry->name ?? sprintf(
            $entry instanceof Payment ? 'Payment %1$d / الدفعة %1$d' : 'Invoice %1$d / الفاتورة %1$d', $entry->id,
        );
    }

    /** The day an entry is dated, in the books. */
    public static function dated(Payment|Invoice $entry): ?string
    {
        return ($entry instanceof Payment ? $entry->date : ($entry->invoice_date ?? $entry->date))?->toDateString();
    }

    /** One of them, or null where the entity does not run its company or this reader may not open it. */
    public function find(LegalEntity $entity, User $reader, string $what, int $id): Payment|Invoice|null
    {
        /** @var Payment|Invoice|null $found */
        $found = $this->readable($entity, $reader, $what)->find($id);

        return $found;
    }

    /**
     * What a piece of evidence names in the books, as this reader may be told of it, and whether the
     * books still have it so: a payment cancelled after it was put forward shows nothing any more.
     *
     * @return array<string, mixed>|null null where the piece names no entry
     */
    public function of(LegalObligationEvidence $evidence, LegalEntity $entity, User $reader): ?array
    {
        [$what, $id] = match (true) {
            $evidence->payment_id !== null => [self::PAYMENT, (int) $evidence->payment_id],
            $evidence->invoice_id !== null => [self::INVOICE, (int) $evidence->invoice_id],
            default => [null, null],
        };

        if ($what === null) {
            return null;
        }

        /** @var Payment|Invoice|null $found */
        $found = $this->readable($entity, $reader, $what)->withRemoved()->find($id);

        return $found === null
            ? ['what' => $what, 'id' => null, 'company_id' => null, 'number' => null, 'called' => null, 'party' => null, 'on' => null, 'amount' => null, 'withheld' => true, 'standing' => null]
            : self::shown($found) + ['withheld' => false, 'standing' => match (true) {
                $found->removed_at !== null => self::GONE,
                in_array($found->state, self::COUNTED[$what], true) => self::STANDS,
                default => self::SET_ASIDE,
            }];
    }

    /** @return array{what: string, id: int, company_id: int, number: string|null, called: string, party: string|null, on: string|null, amount: array<string, mixed>} */
    private static function shown(Payment|Invoice $row): array
    {
        $isAPayment = $row instanceof Payment;

        return [
            'what' => $isAPayment ? self::PAYMENT : self::INVOICE,
            'id' => (int) $row->id,
            // Its page answers for the companies being looked at, so a client has to choose this one first.
            'company_id' => (int) $row->company_id,
            'number' => $row->name,
            'called' => self::numbered($row),
            'party' => $row->partner_name,
            'on' => self::dated($row),
            'amount' => Money::fromDatabase($isAPayment ? $row->amount : $row->amount_total, (string) $row->currency_code)->jsonSerialize(),
        ];
    }

    /**
     * Everything of one kind this reader may open in the entity's books, whichever of its companies
     * the page is narrowed to.
     *
     * @return Builder<Payment>|Builder<Invoice>
     */
    private function readable(LegalEntity $entity, User $reader, string $what): Builder
    {
        $paidOut = $reader->hasPermission(Permissions::FINANCE_VIEW_PAYABLES);
        [$model, $column, $kinds] = $what === self::PAYMENT
            ? [Payment::class, 'payment_type', [
                ...($reader->hasPermission(Permissions::FINANCE_VIEW_RECEIVABLES) ? ['inbound'] : []),
                ...($paidOut ? ['outbound'] : []),
            ]]
            : [Invoice::class, 'move_type', [...Invoice::CUSTOMER_TYPES, ...($paidOut ? Invoice::SUPPLIER_TYPES : [])]];

        return $model::query()->withoutCompanyScope()
            ->whereIn('company_id', $reader->hasPermission(Permissions::FINANCE_VIEW) ? $this->books->of($entity) : [])
            ->whereIn($column, $kinds);
    }
}
