<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row of a file by its number at the source: what it said is with the facts, and what could not be read is only named. */
class ConnectImportRow extends Model
{
    use LegalEntityScoped;

    /** This file was the first to bring it. */
    public const FRESH = 'fresh';

    /** It was there, and the file said the same of it or something newer. */
    public const KNOWN = 'known';

    public const REFUSED = 'refused';

    public const KINDS = [self::FRESH, self::KNOWN, self::REFUSED];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['line' => 'integer'];
    }

    /** @return BelongsTo<ConnectImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(ConnectImport::class, 'connect_import_id');
    }
}
