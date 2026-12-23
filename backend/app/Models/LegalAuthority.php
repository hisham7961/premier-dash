<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A body that issues obligations inside one jurisdiction: a tax authority, a registrar, a ministry.
 *
 * Public legal knowledge, so not company-scoped — see {@see Jurisdiction}'s note. `website` is
 * stored and read by nothing in M1: §8's fetching is allowlisted and separately authorised, and
 * arrives in M2. Holding the address here means the allowlist is derived from a table an
 * administrator maintains rather than from a constant in code.
 */
class LegalAuthority extends Model
{
    use HasFactory;

    public const KINDS = [
        'tax', 'registrar', 'ministry', 'customs', 'labor', 'regulator',
        'court', 'municipality', 'central_bank', 'statistics', 'other',
    ];

    /** Whether a law is on file that names it, which is not the same as somebody having typed it in. */
    public const NAMED_IN_AN_ACCEPTED_TEXT = 'named_in_an_accepted_text';

    public const TEXT_NOT_ACCEPTED = 'text_not_accepted';

    public const NO_TEXT_NAMED = 'no_text_named';

    protected $table = 'legal_authorities';

    protected $guarded = ['id'];

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    /** The version of a text that names it. */
    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'legal_source_version_id');
    }

    /** Read from the text each time: one that was accepted can be withdrawn afterwards. */
    public function standing(): string
    {
        return match (true) {
            $this->legal_source_version_id === null => self::NO_TEXT_NAMED,
            in_array((string) $this->sourceVersion?->status, LegalSourceVersion::CITABLE, true) => self::NAMED_IN_AN_ACCEPTED_TEXT,
            default => self::TEXT_NOT_ACCEPTED,
        };
    }

    public function displayName(string $locale = 'en'): string
    {
        return $locale === 'ar' && $this->name_ar ? (string) $this->name_ar : (string) $this->name;
    }
}
