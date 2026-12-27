<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of an agreed price list, as it stood when it was agreed. */
class EnterpriseTermPrice extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['line' => 'integer', 'connect_source_id' => 'integer'];
    }

    /** @return BelongsTo<EnterpriseTerm, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(EnterpriseTerm::class, 'enterprise_term_id');
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class, 'connect_source_id');
    }
}
