<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One of those that are believed together: a source of the company, or the books of one account of the mirror.
 */
class FabricAuthorityVoice extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['connect_source_id' => 'integer', 'believed_account_id' => 'integer'];
    }

    /** `source:12` or `odoo:3`. */
    public function origin(): string
    {
        return $this->connect_source_id === null ? 'odoo:'.$this->believed_account_id : 'source:'.$this->connect_source_id;
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class);
    }

    /** @return BelongsTo<OdooConnection, $this> */
    public function odooConnection(): BelongsTo
    {
        return $this->belongsTo(OdooConnection::class);
    }
}
