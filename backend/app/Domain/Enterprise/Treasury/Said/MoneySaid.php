<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Said;

use App\Domain\Access\AuditLogger;
use App\Models\ConnectSource;
use App\Models\EnterpriseAccountJournal;
use App\Models\EnterpriseMovementWord;
use App\Models\EnterpriseRestriction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What a person says of money at a bank: that some of it may not be used, what a movement was, and which journal of the
 * books an account is. None of it is an entry, moves money or is told to a bank. Whoever says it stands on the trail.
 */
final readonly class MoneySaid
{
    public function __construct(private AuditLogger $trail) {}

    /** @param  array{currency: string, amount: string, reason: string, about: string, paper: ?string, from_day: string, until_day: ?string, is_left_out: bool}  $what */
    public function restrict(ConnectSource $account, array $what, User $by): EnterpriseRestriction
    {
        return DB::transaction(function () use ($account, $what, $by): EnterpriseRestriction {
            $made = EnterpriseRestriction::query()->create($what + ['legal_entity_id' => $account->legal_entity_id, 'connect_source_id' => $account->id, 'recorded_by' => $by->id])->refresh();
            $this->trail->log('enterprise.restriction.recorded', $made, ['reason' => $made->reason, 'from_day' => $what['from_day'], 'until_day' => $what['until_day']], ['legal_entity_id' => (int) $account->legal_entity_id, 'account' => (int) $account->id], $by);

            return $made;
        });
    }

    /** It is over. What was marked stays to be read with who ended it and why. */
    public function end(int $restriction, int $lock, string $why, User $by): EnterpriseRestriction
    {
        return DB::transaction(function () use ($restriction, $lock, $why, $by): EnterpriseRestriction {
            $one = EnterpriseRestriction::query()->lockForUpdate()->findOrFail($restriction);
            $one->state === EnterpriseRestriction::STANDS || throw new NotSaid('ended_already', 409);
            (int) $one->lock_version === $lock || throw new NotSaid('changed_since', 409);
            $one->update(['state' => EnterpriseRestriction::ENDED, 'ended_by' => $by->id, 'ended_at' => now(), 'ended_why' => $why, 'lock_version' => $lock + 1]);
            $this->trail->log('enterprise.restriction.ended', $one, ['state' => ['from' => EnterpriseRestriction::STANDS, 'to' => EnterpriseRestriction::ENDED]], ['legal_entity_id' => (int) $one->legal_entity_id], $by);

            return $one->refresh();
        });
    }

    /**
     * What a movement was. Of money that went between two accounts of the company it is said on both sides at once, so
     * that neither is ever counted as money that came in or went out.
     *
     * @param  object{id: int, connect_source_id: int, key: string, amount: string, currency: string}  $movement
     * @param  ?object{id: int, connect_source_id: int, key: string, amount: string, currency: string}  $other
     */
    public function movement(int $company, object $movement, string $isA, ?string $about, ?object $other, User $by): void
    {
        $isOwn = $isA === EnterpriseMovementWord::OWN_TRANSFER;

        if ($isOwn !== ($other !== null)) {
            throw new NotSaid($isOwn ? 'other_side_is_missing' : 'needs_no_other_side');
        }

        if ($other !== null && ((int) $other->connect_source_id === (int) $movement->connect_source_id || $other->currency !== $movement->currency || bccomp(bcadd((string) $other->amount, (string) $movement->amount, 6), '0', 6) !== 0)) {
            throw new NotSaid('not_the_other_side');
        }

        $this->alone($company, function () use ($company, $movement, $isA, $about, $other, $by): void {
            $this->takeBackWords($company, array_values(array_filter([$movement, $other])), $by);

            foreach ($other === null ? [[$movement, null]] : [[$movement, $other], [$other, $movement]] as [$one, $beside]) {
                $said = EnterpriseMovementWord::query()->create([
                    'legal_entity_id' => $company, 'connect_source_id' => $one->connect_source_id, 'movement_key' => $one->key, 'is_a' => $isA, 'about' => $about,
                    'other_source_id' => $beside?->connect_source_id, 'other_key' => $beside?->key, 'said_by' => $by->id, 'said_at' => now(),
                ]);
                $this->trail->log('enterprise.movement.said', $said, ['is_a' => $isA], ['legal_entity_id' => $company, 'account' => (int) $one->connect_source_id], $by);
            }
        });
    }

    public function takeBack(int $company, object $movement, User $by): void
    {
        $this->alone($company, fn (): bool => $this->takeBackWords($company, [$movement], $by) || throw new NotSaid('nothing_was_said', 409));
    }

    /**
     * Which journal of the books an account is, or none. One journal is one account and one account is one journal.
     *
     * @param  ?object{odoo_connection_id: int, company_id: int, odoo_id: int}  $journal
     */
    public function journal(ConnectSource $account, ?object $journal, User $by): void
    {
        $company = (int) $account->legal_entity_id;

        $this->alone($company, function () use ($company, $account, $journal, $by): void {
            if ($journal !== null && EnterpriseAccountJournal::query()->whereNull('valid_to')->where('connect_source_id', '!=', $account->id)
                ->where(['books_account_id' => $journal->odoo_connection_id, 'books_company_id' => $journal->company_id, 'journal_number' => $journal->odoo_id])->exists()) {
                throw new NotSaid('journal_is_another_account', 409);
            }

            $was = EnterpriseAccountJournal::query()->where('connect_source_id', $account->id)->whereNull('valid_to')->first();
            $was?->update(['ended_by' => $by->id, 'valid_to' => now()]);

            if ($journal === null) {
                $was === null || $this->trail->log('enterprise.journal.disconnected', $was, [], ['legal_entity_id' => $company, 'account' => (int) $account->id], $by);

                return;
            }

            $made = EnterpriseAccountJournal::query()->create([
                'legal_entity_id' => $company, 'connect_source_id' => $account->id, 'books_account_id' => $journal->odoo_connection_id, 'books_company_id' => $journal->company_id, 'journal_number' => $journal->odoo_id, 'said_by' => $by->id, 'said_at' => now(),
            ]);
            $this->trail->log('enterprise.journal.connected', $made, ['journal' => (int) $journal->odoo_id], ['legal_entity_id' => $company, 'account' => (int) $account->id], $by);
        });
    }

    /**
     * What stands of these movements ends, and with a transfer the word on its other side.
     *
     * @param  list<object>  $movements
     */
    private function takeBackWords(int $company, array $movements, User $by): bool
    {
        $ended = false;

        foreach ($movements as $one) {
            $word = EnterpriseMovementWord::query()->where('legal_entity_id', $company)->where('connect_source_id', $one->connect_source_id)->where('movement_key', $one->key)->whereNull('valid_to')->first();
            $beside = $word?->other_key === null ? null : EnterpriseMovementWord::query()->where('legal_entity_id', $company)->where('connect_source_id', $word->other_source_id)->where('movement_key', $word->other_key)->whereNull('valid_to')->first();

            foreach (array_filter([$word, $beside]) as $each) {
                $each->update(['ended_by' => $by->id, 'valid_to' => now()]);
                $this->trail->log('enterprise.movement.unsaid', $each, ['is_a' => $each->is_a], ['legal_entity_id' => $company, 'account' => (int) $each->connect_source_id], $by);
                $ended = true;
            }
        }

        return $ended;
    }

    /** One after the other for each company: two people who say something of the same money at once do not both stand. */
    private function alone(int $company, callable $work): void
    {
        DB::transaction(static function () use ($company, $work): void {
            DB::select("select pg_advisory_xact_lock(hashtext('enterprise.treasury'), ?)", [$company]);
            $work();
        });
    }
}
