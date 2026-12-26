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

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::FOUND, 'zone' => 'UTC'];

    protected function casts(): array
    {
        return [
            'held_by' => 'integer', 'is_tax_inside' => 'boolean',
            'seen_at' => 'immutable_datetime', 'given_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime',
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

    /** What a fact is written with. A source that no company was named for brings nothing in. */
    public function asScope(string $provider): SourceScope
    {
        if ($this->state !== self::GIVEN) {
            throw new LogicException("Source {$this->id} belongs to no company now, so nothing is taken in from it.");
        }

        return new SourceScope((int) $this->legal_entity_id, (int) $this->id, (int) $this->connect_account_id, $provider, $this->currency, $this->zone, $this->is_tax_inside);
    }
}
