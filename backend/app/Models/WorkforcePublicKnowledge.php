<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What everybody may know: public law, a general concept, an observation or a template that names no company. A
 * person read it before it became common. It keeps neither who proposed it nor who looked for it.
 */
class WorkforcePublicKnowledge extends Model
{
    /** @var list<string> */
    public const KINDS = ['law', 'concept', 'observation', 'template'];

    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const REPLACED = 'replaced';

    /** @var list<string> */
    public const STATES = [self::PROPOSED, self::APPROVED, self::REFUSED, self::WITHDRAWN, self::REPLACED];

    protected $table = 'workforce_public_knowledge';

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::PROPOSED];

    protected function casts(): array
    {
        return ['as_of' => 'immutable_date', 'valid_until' => 'immutable_date', 'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
