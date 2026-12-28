<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a creative is about, in the word of a person of the company. No platform tells it, and none is told. */
class EnterpriseCreativeTheme extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['connect_source_id' => 'integer', 'said_by' => 'integer'];
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class, 'connect_source_id');
    }

    /** @return BelongsTo<User, $this> */
    public function saidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'said_by')->withTrashed();
    }
}
