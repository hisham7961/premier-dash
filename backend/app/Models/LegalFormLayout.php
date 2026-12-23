<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PublishedByAuthority;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One version of how an authority wants the file laid out that it takes a form in.
 *
 * It belongs to one version of the form. What is approved is this description together with the fields
 * it was written for and the schema it is held against, so none of the three moves underneath it.
 *
 * @property array<string, mixed> $settings what is true of the whole file, as `LayoutSettings` reads it
 * @property list<array<string, mixed>> $places as `LayoutPlace` reads them
 */
class LegalFormLayout extends Model
{
    use PublishedByAuthority;

    /** Elements and attributes. */
    public const XML = 'xml';

    /** Lines of text in which everything has its position and its width. */
    public const FIXED = 'fixed';

    /** Columns. */
    public const SHEET = 'sheet';

    public const KINDS = [self::XML, self::FIXED, self::SHEET];

    /** What a file of fixed width is called after its name. Nothing else that is made here is one. */
    public const TEXT = 'txt';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [...$this->publishedCasts(), 'settings' => 'array', 'places' => 'array'];
    }

    /** @return BelongsTo<LegalFormDefinition, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(LegalFormDefinition::class, 'form_definition_id');
    }

    /** The authority's schema, where it published one. @return HasMany<LegalFormLayoutFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(LegalFormLayoutFile::class, 'layout_id')->orderBy('path');
    }

    /** What the file is called after its name. A sheet says itself which of the two it is. */
    public function format(): string
    {
        return match ($this->kind) {
            self::XML => 'xml',
            self::FIXED => self::TEXT,
            default => (string) ($this->settings['file'] ?? 'csv'),
        };
    }

    public function definition(): array
    {
        return [
            'form' => $this->form?->definitionDigest(),
            'kind' => (string) $this->kind,
            'settings' => $this->settings,
            'places' => $this->places,
            'files' => $this->files()->pluck('sha256', 'path')->all(),
        ];
    }
}
