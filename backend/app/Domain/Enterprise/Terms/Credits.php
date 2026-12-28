<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Agreements\Bargain;
use App\Domain\Money\Money;
use App\Models\EnterpriseTerm;
use App\Models\EnterpriseTermCredit;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * What the other side really credited for a term, as a person says it with its paper. What was worked out and what was
 * credited are two things here, and the one never becomes the other by itself.
 */
final readonly class Credits
{
    public function __construct(private EntityClock $clock, private AuditLogger $trail) {}

    /**
     * Every credit of one partner that stands, for whichever of his terms it was written down.
     *
     * @param  string  $with  as `Terms::isWith` tells it
     * @return list<EnterpriseTermCredit>
     */
    public static function known(int $company, string $with): array
    {
        $his = array_filter(Terms::speaking([$company], null, '0001-01-01', '9999-12-31'), static fn (EnterpriseTerm $one): bool => Terms::isWith($one) === $with);

        return array_merge(...array_values(array_map(static fn (EnterpriseTerm $one): array => $one->credits->all(), $his)));
    }

    /**
     * The term a credit note was written down for, or null. A paper that somebody only named is the one in the books that has
     * its number, also where it came into the books later.
     *
     * @param  list<EnterpriseTermCredit>  $known
     * @param  list<?string>  $numbers  the number of the books and the one of the supplier
     */
    public static function ofNote(array $known, string $origin, string $key, array $numbers): ?int
    {
        $numbers = array_map(self::plain(...), array_filter($numbers, static fn (?string $one): bool => trim((string) $one) !== ''));

        return array_find($known, static fn (EnterpriseTermCredit $one): bool => $one->origin === null ? in_array(self::plain($one->number), $numbers, true) : $one->origin === $origin && $one->origin_key === $key)?->enterprise_term_id;
    }

    /**
     * Credit notes of the supplier in the books that nobody wrote down for a term yet.
     *
     * @return list<array{origin: string, key: string, number: string, on: string, amount: string, currency: string, link: string}>
     */
    public static function open(EnterpriseTerm $term, User $reader): array
    {
        return $reader->hasPermission(Permissions::FINANCE_VIEW_PAYABLES) ? array_values(array_map(static fn (array $one): array => array_diff_key($one, ['ref' => true, 'of' => true]), array_filter(self::notes($term), static fn (array $one): bool => $one['of'] === null))) : [];
    }

    /** Whether the amounts of a term, and so of what is credited for it, are with tax or before it. */
    public static function taxOf(EnterpriseTerm $term): string
    {
        return $term->body['tax'] ?? Bargain::NET;
    }

    /**
     * What the other side credited, with a paper that shows it. The books say what a paper of theirs comes to, also where its
     * number was only typed. An amount with tax is never set against one that was worked out before it.
     *
     * @param  array{on: ?string, for: string, amount: ?string, currency: ?string, tax: ?string, number: ?string, origin: ?string, key: ?string}  $said  with an origin the books say the amount, the day and the number
     */
    public function say(EnterpriseTerm $term, array $said, User $by): EnterpriseTermCredit
    {
        in_array($term->state, EnterpriseTerm::SPEAK, true) || throw new NotAgreed(['not_in_force']);

        return DB::transaction(function () use ($term, $said, $by): EnterpriseTermCredit {
            DB::statement('select pg_advisory_xact_lock(hashtext(?), ?)', ['enterprise_term_credits', $term->legal_entity_id]);
            $note = $this->note($term, $said, $by);
            $its = $note === null ? $said : [...$said, ...$note];
            $its['number'] ?? throw new NotAgreed(['no_number']);
            $note !== null || $said['tax'] === self::taxOf($term) || throw new NotAgreed([$said['tax'] === null ? 'says_no_tax' : 'credit_with_another_tax']);
            BigDecimal::of($its['amount'])->isPositive() || throw new NotAgreed(['credit_of_nothing']);
            $its['on'] <= $this->clock->today($term->legalEntity)->toDateString() || throw new NotAgreed(['not_yet']);
            // It may be written down after the term ended, and it is for days the term spoke for.
            $said['for'] >= $term->holds_from->toDateString() && $said['for'] <= (Terms::lastDay($term) ?? $said['for']) || throw new NotAgreed(['not_of_its_days']);
            ($term->body['currency'] ?? $its['currency']) === $its['currency'] || throw new NotAgreed(['credit_in_another_currency']);
            // One paper is one credit, for whichever term of the same supplier it was written down.
            ($note['of'] ?? null) === null && self::ofNote(self::known((int) $term->legal_entity_id, Terms::isWith($term)), '', '', [$its['number'], $note['ref'] ?? null]) === null || throw new NotAgreed(['credited_already']);
            $credit = EnterpriseTermCredit::query()->create([
                'legal_entity_id' => $term->legal_entity_id, 'enterprise_term_id' => $term->id, 'on_day' => $its['on'], 'for_day' => $said['for'], 'amount' => (string) Money::of($its['amount'], $its['currency'])->rounded()->amount, 'currency' => $its['currency'], 'tax' => self::taxOf($term),
                'origin' => $note['origin'] ?? null, 'origin_key' => $note['key'] ?? null, 'number' => $its['number'], 'said_by' => $by->id,
            ])->refresh();
            $this->trail->log('enterprise.term.credited', $term, [], ['legal_entity_id' => (int) $term->legal_entity_id, 'credit' => (int) $credit->id], $by);

            return $credit;
        });
    }

    /**
     * The paper in the books that is meant, or null where they have none of that number.
     *
     * @param  array{number: ?string, origin: ?string, key: ?string}  $said
     * @return array{origin: string, key: string, number: string, ref: ?string, on: string, amount: string, currency: string, link: string, of: ?int}|null
     */
    private function note(EnterpriseTerm $term, array $said, User $by): ?array
    {
        $isTyped = $said['origin'] === null;
        $found = array_values(array_filter(self::notes($term), static fn (array $one): bool => $isTyped ? in_array(self::plain((string) $said['number']), [self::plain($one['number']), self::plain((string) $one['ref'])], true) : $one['origin'] === $said['origin'] && $one['key'] === $said['key']));

        if (! $by->hasPermission(Permissions::FINANCE_VIEW_PAYABLES)) {
            return $isTyped && $found === [] ? null : throw new NotAgreed([$isTyped ? 'stands_in_the_books' : 'no_such_credit_note']);
        }

        return match (true) {
            count($found) === 1 => $found[0], $found !== [] => throw new NotAgreed(['several_notes']), $isTyped => null, default => throw new NotAgreed(['no_such_credit_note']),
        };
    }

    /** @return list<array{origin: string, key: string, number: string, ref: ?string, on: string, amount: string, currency: string, link: string, of: ?int}> the credit notes of the supplier in the books, each over what a term is counted in; `of` is the term it was written down for */
    private static function notes(EnterpriseTerm $term): array
    {
        $supplier = Bought::supplierOf($term);

        if ($supplier === null) {
            return [];
        }

        $known = self::known((int) $term->legal_entity_id, $supplier);
        $isGross = self::taxOf($term) === Bargain::GROSS;

        return array_map(static fn (object $one): array => [
            'origin' => 'odoo:'.$one->account, 'key' => (string) $one->odoo_id, 'number' => (string) $one->number, 'ref' => $one->ref, 'on' => $one->on_day, 'amount' => Money::fromDatabase($isGross ? $one->total : $one->untaxed, trim((string) $one->currency))->rounded()->toDecimalString(),
            'currency' => trim((string) $one->currency), 'link' => '/invoices/'.$one->id, 'of' => self::ofNote($known, 'odoo:'.$one->account, (string) $one->odoo_id, [$one->number, $one->ref]),
        ], Bought::bills((int) $term->legal_entity_id, $supplier, $term->holds_from->toDateString(), '9999-12-31', 'in_refund'));
    }

    private static function plain(string $number): string
    {
        return mb_strtolower(trim($number));
    }

    public function takeBack(EnterpriseTerm $term, EnterpriseTermCredit $credit, User $by): void
    {
        DB::transaction(function () use ($term, $credit, $by): void {
            $held = EnterpriseTermCredit::query()->where('enterprise_term_id', $term->id)->lockForUpdate()->findOrFail($credit->id);
            $held->taken_back_at === null || throw new NotAgreed(['taken_back_already']);
            $held->update(['taken_back_at' => now(), 'taken_back_by' => $by->id]);
            $this->trail->log('enterprise.term.credit_taken_back', $term, [], ['legal_entity_id' => (int) $term->legal_entity_id, 'credit' => (int) $held->id], $by);
        });
    }
}
