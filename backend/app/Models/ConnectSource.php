<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Fabric\Contracts\SourceScope;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One thing found in an account at a provider: a store, an ad account, a bank account, a project. A person gives it to
 * one company, and every fact read from it is that company's.
 */
class ConnectSource extends Model
{
    use LegalEntityScoped;

    public const KINDS = ['store', 'marketplace', 'ad_account', 'web_property', 'payment_account', 'bank_account', 'carrier', 'warehouse', 'project', 'app', 'system', 'table'];

    /** Seen in the account and given to no company. Nothing is read from it. */
    public const FOUND = 'found';

    public const GIVEN = 'given';

    /** Given back, given to another company, or gone at the provider. What was read stays where it was. */
    public const ENDED = 'ended';

    public const STATES = [self::FOUND, self::GIVEN, self::ENDED];

    /** Why nothing is read from it for now, though it stands with a company: the account was changed and it was not seen since, */
    public const NOT_SEEN_AGAIN = 'not_seen_again';

    /** the account was looked into and it was not there, */
    public const NOT_THERE = 'not_there';

    /** its amounts are in another currency than those that were read. */
    public const IN_ANOTHER_CURRENCY = 'in_another_currency';

    /** or the account answers again, but the provider never says whose it is: a person gives it to its company once more. */
    public const WHOSE_NOT_TOLD = 'whose_not_told';

    public const HELD_BACK = [self::NOT_SEEN_AGAIN, self::NOT_THERE, self::IN_ANOTHER_CURRENCY, self::WHOSE_NOT_TOLD];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::FOUND, 'zone' => 'UTC', 'held_before' => '[]'];

    protected function casts(): array
    {
        return [
            'held_by' => 'integer', 'is_tax_inside' => 'boolean', 'held_before' => 'array',
            'seen_at' => 'immutable_datetime', 'given_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'held_back_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<ConnectAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ConnectAccount::class, 'connect_account_id');
    }

    /** @return BelongsTo<LegalEntity, $this> whose the facts of it are */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    /** What a fact is written with. A source that no company was named for brings nothing in, and neither does one nobody is sure of. */
    public function asScope(string $provider): SourceScope
    {
        if ($this->state !== self::GIVEN) {
            throw new LogicException("Source {$this->id} belongs to no company now, so nothing is taken in from it.");
        }

        if ($this->held_back_at !== null) {
            throw new LogicException("Source {$this->id} is held back, so nothing is taken in from it.");
        }

        return new SourceScope((int) $this->legal_entity_id, (int) $this->id, (int) $this->connect_account_id, $provider, $this->currency, $this->zone, $this->is_tax_inside);
    }
}
