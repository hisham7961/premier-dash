<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Access\AuditLogger;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Money\Money;
use App\Models\EnterpriseAccountJournal;
use App\Models\EnterpriseMovementWord;
use App\Models\EnterpriseRestriction;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * What a person says of the money of one company: that an amount may not be used, what a movement was, which journal an
 * account is. It is kept beside what the bank told. No entry is made, nothing is moved and nobody outside hears of it.
 */
final readonly class SaidOfMoney
{
    private const ONLY_IN = ['loan_in', 'owner_in'];

    private const ONLY_OUT = ['loan_back', 'owner_out'];

    public function __construct(private Holdings $holdings, private AccountDesk $desk, private AuditLogger $audit) {}

    /**
     * @param  array{currency: string, amount: string, reason: string, about: string, paper: ?string, from_day: string, until_day: ?string, is_left_out: bool}  $said
     *
     * @throws DecisionRefused
     */
    public function restrict(LegalEntity $company, int $account, array $said, User $by): EnterpriseRestriction
    {
        $id = (int) $company->id;

        return $this->alone($company, [$account], function () use ($id, $account, $said, $by): EnterpriseRestriction {
            $holds = array_map(static fn (Holding $one): string => $one->position->currency, array_filter($this->holdings->every([$id]), static fn (Holding $one): bool => $one->source === $account && $one->position->day !== null));
            $holds === [] || in_array($said['currency'], $holds, true) || throw new DecisionRefused('another_currency');
            $said['until_day'] === null || $said['until_day'] >= $this->holdings->today([$id])[$id] || throw new DecisionRefused('is_over');
            // Sent twice, it would be taken off twice.
            EnterpriseRestriction::query()->where('legal_entity_id', $id)->where('connect_source_id', $account)->where('state', EnterpriseRestriction::STANDS)
                ->where(array_intersect_key($said, array_flip(['currency', 'amount', 'reason', 'about', 'from_day'])))->exists() && throw new DecisionRefused('stands_already', 409);
            $made = EnterpriseRestriction::query()->create($said + ['legal_entity_id' => $id, 'connect_source_id' => $account, 'recorded_by' => $by->id])->refresh();
            $this->audit->log('enterprise.restriction.recorded', $made, [], ['reason' => $made->reason, 'source' => $account], $by);

            return $made;
        });
    }

    /** @throws DecisionRefused */
    public function release(LegalEntity $company, int $restriction, int $version, string $why, User $by): EnterpriseRestriction
    {
        return DB::transaction(function () use ($company, $restriction, $version, $why, $by): EnterpriseRestriction {
            $its = EnterpriseRestriction::query()->where('legal_entity_id', $company->id)->lockForUpdate()->findOrFail($restriction);
            $its->state === EnterpriseRestriction::STANDS && $its->lock_version === $version || throw new DecisionRefused('changed_meanwhile', 409);
            $its->forceFill(['state' => EnterpriseRestriction::ENDED, 'ended_by' => $by->id, 'ended_at' => now(), 'ended_why' => $why, 'lock_version' => $version + 1])->save();
            $this->audit->log('enterprise.restriction.ended', $its, [], ['reason' => $its->reason, 'source' => (int) $its->connect_source_id], $by);

            return $its;
        });
    }

    /**
     * What a movement was. Between two accounts of the company the other side is said with it, and then both are. Said again
     * without a word on the other side, a transfer keeps the one it has.
     *
     * @param  bool  $keepsItsOther  nothing was said of the other side, which is not the same as that it has none
     *
     * @throws DecisionRefused
     */
    public function movementWas(LegalEntity $company, int $movement, string $isA, ?string $about, ?int $otherSide, User $by, bool $keepsItsOther = true): EnterpriseMovementWord
    {
        $its = $this->movement($company, $movement);
        $has = $this->desk->otherSideOf($company, $movement);
        $otherSide ??= $keepsItsOther && $isA === EnterpriseMovementWord::OWN_TRANSFER ? $has : null;
        $other = $otherSide === null ? null : $this->movement($company, $otherSide);

        return $this->alone($company, array_filter([(int) $its->connect_source_id, $other === null ? null : (int) $other->connect_source_id]), function () use ($company, $its, $isA, $about, $other, $has, $by): EnterpriseMovementWord {
            $amount = Money::fromDatabase($its->amount, trim($its->currency));
            $its->state === 'booked' || throw new DecisionRefused('not_booked');
            in_array($isA, $amount->isNegative() ? self::ONLY_IN : self::ONLY_OUT, true) && throw new DecisionRefused('the_other_way');

            if ($other !== null) {
                $isA === EnterpriseMovementWord::OWN_TRANSFER && ((int) $other->id === $has || in_array((int) $other->id, $this->desk->couldBeTheOtherSideOf($company, (int) $its->id), true)) || throw new DecisionRefused('not_its_other_side');
                $this->unsay($company, $other, $by);
            }

            $this->unsay($company, $its, $by);
            $said = $this->say($company, $its, $isA, $about, $other, $by);
            $other === null || $this->say($company, $other, $isA, $about, $its, $by);
            $this->audit->log('enterprise.movement.said', $said, [], ['is_a' => $isA, 'source' => (int) $its->connect_source_id], $by);

            return $said;
        });
    }

    /** What was said of a movement is taken back, of both sides where it was a transfer. */
    public function takeBack(LegalEntity $company, int $movement, User $by): void
    {
        $its = $this->movement($company, $movement);

        $this->alone($company, [(int) $its->connect_source_id], function () use ($company, $its, $by): void {
            $said = $this->unsay($company, $its, $by) ?? throw new DecisionRefused('changed_meanwhile', 409);
            $this->audit->log('enterprise.movement.taken_back', $said, [], ['is_a' => $said->is_a, 'source' => (int) $its->connect_source_id], $by);
        });
    }

    /**
     * Which journal of the books an account is, or that it is none of them any more.
     *
     * @throws DecisionRefused
     */
    public function isJournal(LegalEntity $company, int $account, ?string $journal, User $by): void
    {
        $is = $journal === null ? null : ($this->desk->journal((int) $company->id, $journal) ?? throw new DecisionRefused('no_such_journal'));

        $this->alone($company, [$account], function () use ($company, $account, $is, $by): void {
            $before = EnterpriseAccountJournal::query()->where('legal_entity_id', $company->id)->where('connect_source_id', $account)->whereNull('valid_to')->first();
            $before?->forceFill(['valid_to' => now(), 'ended_by' => $by->id])->save();

            if ($is === null) {
                $before === null || $this->audit->log('enterprise.bank_account.journal_ended', $before, [], ['source' => $account], $by);

                return;
            }

            try {
                $made = EnterpriseAccountJournal::query()->create([
                    'legal_entity_id' => $company->id, 'connect_source_id' => $account, 'books_account_id' => $is->odoo_connection_id, 'books_company' => $is->company_id, 'journal_number' => $is->odoo_id, 'said_by' => $by->id, 'said_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new DecisionRefused('journal_is_taken', 409);
            }

            $this->audit->log('enterprise.bank_account.journal_said', $made, [], ['source' => $account, 'journal' => (int) $is->odoo_id], $by);
        });
    }

    private function say(LegalEntity $company, object $its, string $isA, ?string $about, ?object $other, User $by): EnterpriseMovementWord
    {
        return EnterpriseMovementWord::query()->create([
            'legal_entity_id' => $company->id, 'connect_source_id' => $its->connect_source_id, 'movement_key' => $its->key, 'is_a' => $isA, 'about' => $about,
            'other_source_id' => $other?->connect_source_id, 'other_key' => $other?->key, 'said_by' => $by->id, 'said_at' => now(),
        ]);
    }

    /** The word that stands ends, and with a transfer that of its other side, which would else point at nothing. */
    private function unsay(LegalEntity $company, object $its, User $by): ?EnterpriseMovementWord
    {
        $of = static fn (int $source, string $key) => EnterpriseMovementWord::query()->where('legal_entity_id', $company->id)->whereNull('valid_to')->where('connect_source_id', $source)->where('movement_key', $key);
        $said = $of((int) $its->connect_source_id, (string) $its->key)->first();

        if ($said?->other_key !== null) {
            $of((int) $said->other_source_id, $said->other_key)->where('other_source_id', $said->connect_source_id)->where('other_key', $said->movement_key)->update(['valid_to' => now(), 'ended_by' => $by->id]);
        }

        $said?->forceFill(['valid_to' => now(), 'ended_by' => $by->id])->save();

        return $said;
    }

    private function movement(LegalEntity $company, int $movement): object
    {
        return $this->desk->movement((int) $company->id, $movement) ?? throw new DecisionRefused('no_such_movement', 404);
    }

    /**
     * Two people at one account wait for each other. The rows are taken in one order, so that two transfers never block.
     *
     * @template T
     *
     * @param  array<int, int>  $accounts
     * @param  Closure(): T  $does
     * @return T
     */
    private function alone(LegalEntity $company, array $accounts, Closure $does): mixed
    {
        return DB::transaction(static function () use ($company, $accounts, $does): mixed {
            DB::table('connect_sources')->where('legal_entity_id', $company->id)->whereIn('id', $accounts)->orderBy('id')->lock('for no key update')->pluck('id');

            return $does();
        });
    }
}
