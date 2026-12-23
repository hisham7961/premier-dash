<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file that supports a close, or one step of its checklist.
 *
 * The row is the binding and carries the company. The bytes, their digest and what was read from
 * them are on the attachment, which every other upload in the platform uses too.
 */
class ClosingDocument extends Model
{
    use CompanyScoped;
    use KeptOverOneBook;

    protected $table = 'legal_closing_documents';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['attached_at' => 'datetime'];
    }

    /** @return BelongsTo<ClosingPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(ClosingPeriod::class, 'closing_period_id');
    }

    /** @return BelongsTo<AiAttachment, $this> */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(AiAttachment::class, 'ai_attachment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function attacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attached_by')->withTrashed();
    }
}
