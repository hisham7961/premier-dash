<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Somebody stopped the reading of an account, of a provider, of an area or of everything of a company. A right that was given stays, and going on is a decision. */
class ConnectStop extends Model
{
    use LegalEntityScoped;

    public const COMPANY = 'company';

    public const ACCOUNT = 'account';

    public const PROVIDER = 'provider';

    /** Shops, banks, advertising: what the manifest of a connector says that it is for. */
    public const AREA = 'area';

    public const SCOPES = [self::COMPANY, self::ACCOUNT, self::PROVIDER, self::AREA];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['until' => 'immutable_datetime', 'stopped_at' => 'immutable_datetime', 'lifted_at' => 'immutable_datetime'];
    }

    /** @param  Builder<static>  $query */
    public function scopeStanding(Builder $query): void
    {
        $query->whereNull('lifted_at')->where(static fn (Builder $either): Builder => $either->whereNull('until')->orWhere('until', '>', now()));
    }

    /** @return BelongsTo<ConnectAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ConnectAccount::class, 'connect_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function stopper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stopped_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function lifter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lifted_by')->withTrashed();
    }
}
