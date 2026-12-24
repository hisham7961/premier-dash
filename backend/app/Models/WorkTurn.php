<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use Illuminate\Database\Eloquent\Model;

/**
 * One turn of a piece of unattended work for one company: which, when it was taken, and how it ended.
 *
 * Written by `WorkTurns` (in `Domain\Support`) and by nothing else.
 */
class WorkTurn extends Model
{
    use CompanyScoped;
    use KeptOverOneBook;

    public const RUNNING = 'running';

    public const FINISHED = 'finished';

    public const FAILED = 'failed';

    /** It was not allowed to run, which is not having run and found nothing. */
    public const REFUSED = 'refused';

    /** @var list<string> */
    public const STATES = [self::RUNNING, self::FINISHED, self::FAILED, self::REFUSED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'takes' => 'integer',
            'due_at' => 'immutable_datetime',
            'taken_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'came_to' => 'array',
        ];
    }
}
