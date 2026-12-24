<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How one way to the public web stands: whether it is on, with which key and price, and what came of it last. */
final class ResearchAdapter extends Model
{
    public const BROWSER = 'browser';

    public const LISTS = 'lists';

    public const NAMED = 'named';

    public const SERVICE = 'service';

    public const MODEL = 'model';

    /** Numbers a statistical office publishes. It costs nothing, and nobody is asked before somebody says so. */
    public const STATISTICS = 'statistics';

    protected $guarded = [];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'is_on' => 'boolean',
            'secret' => 'encrypted',
            'searches_a_day' => 'integer',
            'asked_that_day' => 'integer',
            'day' => 'immutable_date',
            'last_success_at' => 'immutable_datetime',
            'last_error_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_id')->withTrashed();
    }
}
