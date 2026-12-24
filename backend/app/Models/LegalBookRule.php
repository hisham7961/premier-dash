<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What an owner said about who answers for the books one company keeps here. The latest holds, and all stay. */
class LegalBookRule extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $table = 'legal_book_rules';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['one_person_reviews_and_approves' => 'boolean', 'said_at' => 'datetime'];
    }

    public function saidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'said_by')->withTrashed();
    }
}
