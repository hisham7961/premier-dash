<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How often one kind of legal work gave up on one day. It says nothing about whose record it was. */
class LegalWorkFailure extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'on_day' => 'immutable_date',
            'times' => 'integer',
            'first_at' => 'immutable_datetime',
            'last_at' => 'immutable_datetime',
        ];
    }
}
