<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Domain\Workforce\Rhythm\Triggers;
use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * A change an office heard of, once however often it was told, and the work that came of it. What may be said of it is
 * written in {@see TriggerCatalogue}: codes and numbers, and no words of a record. Written by {@see Triggers}.
 */
class WorkforceHeard extends Model
{
    use KeptInAnOffice;

    public const WAITING = 'waiting';

    public const GIVEN = 'given';

    /** It is part of work that had not begun yet. */
    public const JOINED = 'joined';

    public const NOTHING = 'nothing';

    protected $table = 'workforce_heard';

    protected $guarded = ['id'];

    protected $attributes = ['facts' => '{}', 'is_critical' => false, 'state' => self::WAITING, 'orders' => '[]', 'serves' => '[]'];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'version' => 'integer', 'subject_id' => 'integer', 'facts' => 'array', 'is_critical' => 'boolean', 'orders' => 'array', 'projects' => 'array', 'serves' => 'array',
            'happened_at' => 'immutable_datetime', 'heard_at' => 'immutable_datetime', 'settled_at' => 'immutable_datetime',
        ];
    }
}
