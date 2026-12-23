<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PartOfAGroupRecord;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One company as it went into one run: how, how much of it, and how complete its books were. */
class ConsolidationRunCompany extends Model implements ReadByHolders
{
    use PartOfAGroupRecord;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['books_read_at' => 'datetime', 'is_complete' => 'boolean', 'coverage' => 'array'];
    }

    public static function partOf(): string
    {
        return ConsolidationRun::class;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
