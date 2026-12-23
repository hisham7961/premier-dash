<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PartOfAGroupRecord;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One line of one run: what the companies have, what was taken out, what was adjusted, and what is left.
 *
 * A column with no figure is null and says why. It is never nought.
 */
class ConsolidationRunLine extends Model implements ReadByHolders
{
    use PartOfAGroupRecord;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['missing' => 'array'];
    }

    public static function partOf(): string
    {
        return ConsolidationRun::class;
    }

    /** What it adds up from. The parts make up the line exactly, before anything is rounded. */
    public function madeOf(): HasMany
    {
        return $this->hasMany(ConsolidationRunPart::class)->orderBy('position');
    }
}
