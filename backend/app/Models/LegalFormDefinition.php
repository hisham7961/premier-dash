<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PublishedByAuthority;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One version of a form an authority publishes: which fields it has and where each is filled from.
 *
 * Public legal knowledge. Nothing in it belongs to a company, and every field is described by a
 * person who read the form: the platform ships none.
 *
 * @property list<array<string, mixed>> $fields
 */
class LegalFormDefinition extends Model
{
    use PublishedByAuthority;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [...$this->publishedCasts(), 'fields' => 'array'];
    }

    /** How its authority wants the file of it laid out, version by version. @return HasMany<LegalFormLayout, $this> */
    public function layouts(): HasMany
    {
        return $this->hasMany(LegalFormLayout::class, 'form_definition_id')->orderBy('code')->orderByDesc('effective_from')->orderByDesc('id');
    }

    public function definition(): array
    {
        return ['fields' => $this->fields];
    }
}
