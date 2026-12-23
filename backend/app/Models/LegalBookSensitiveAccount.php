<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An account of the books one company keeps here that takes a permission of its own to see. */
class LegalBookSensitiveAccount extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $table = 'legal_book_sensitive_accounts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['by_code' => 'boolean', 'marked_at' => 'datetime', 'unmarked_at' => 'datetime'];
    }

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by')->withTrashed();
    }
}
