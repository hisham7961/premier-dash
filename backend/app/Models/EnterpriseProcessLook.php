<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** What the steps of a process came to over some days, kept because there were too many to read them for a page. */
class EnterpriseProcessLook extends Model
{
    use LegalEntityScoped;

    public const WAITING = 'waiting';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public const STATES = [self::WAITING, self::READY, self::FAILED];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['told' => 'array', 'steps' => 'integer', 'from_day' => 'immutable_date', 'to_day' => 'immutable_date', 'asked_at' => 'immutable_datetime', 'told_at' => 'immutable_datetime'];
    }
}
