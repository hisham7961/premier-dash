<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Words of a page in another language, beside the original and never in its place. */
final class ResearchTranslation extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['made_at' => 'immutable_datetime'];
    }
}
