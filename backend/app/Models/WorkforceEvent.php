<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Workforce\Events\EventType;
use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * Something that happened in an office, under its number there. Written by `OfficeEvents` in the transaction of the
 * change, and kept as it was written.
 *
 * @property EventType $type
 */
class WorkforceEvent extends Model
{
    use KeptInAnOffice;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $attributes = ['facts' => '{}'];

    protected function casts(): array
    {
        return ['type' => EventType::class, 'facts' => 'array', 'at' => 'immutable_datetime', 'seq' => 'integer', 'version' => 'integer', 'office_id' => 'integer'];
    }
}
