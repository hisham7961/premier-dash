<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A link under an answer, pointing at a record the application itself read.
 *
 * Every row here was created from a tool's own result. Nothing a model wrote reaches this
 * table, which is the only way a source link can be trusted at all.
 */
class AiMessageSource extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(AiMessage::class, 'ai_message_id');
    }
}
