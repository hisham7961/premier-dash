<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Why one change in the law concerns one legal entity, with the reason each time it matched. */
class LegalChangeImpact extends Model
{
    use LegalEntityScoped;

    /** The entity is present in the place the law belongs to. */
    public const IN_THE_JURISDICTION = 'in_the_jurisdiction';

    /** It owes nothing under it yet, and a rule that applies where it is cites this source. */
    public const QUOTED_WHERE_IT_IS = 'a_rule_in_force_there_quotes_it';

    /** It has a duty decided by a rule that cites this source. */
    public const OWES_UNDER_A_RULE = 'owes_under_a_rule_that_cites_it';

    /** A rule that cites this source names an activity the entity carries on. */
    public const ACTIVITY_NAMED = 'carries_on_an_activity_it_names';

    public const REASONS = [self::IN_THE_JURISDICTION, self::QUOTED_WHERE_IT_IS, self::OWES_UNDER_A_RULE, self::ACTIVITY_NAMED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reasons' => 'array',
            'activities' => 'array',
            'rule_version_ids' => 'array',
            'assessed_at' => 'immutable_datetime',
        ];
    }

    public function change(): BelongsTo
    {
        return $this->belongsTo(LegalSourceChange::class, 'legal_source_change_id');
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }
}
