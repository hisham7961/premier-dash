<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who was asked into a meeting. Of a person it holds what they did there, of an employee the piece of work it was
 * given for it. A person who did nothing was invited, and that is all that is known. Written by `Talk\MeetingDesk`.
 */
final class WorkforceMeetingPerson extends Model
{
    use KeptInAnOffice;

    protected $table = 'workforce_meeting_people';

    protected $guarded = ['id'];

    protected $attributes = ['stays' => '[]'];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'meeting_id' => 'integer', 'user_id' => 'integer', 'deployment_id' => 'integer', 'order_id' => 'integer', 'agrees_to_keep' => 'boolean', 'stays' => 'array',
            'joined_at' => 'immutable_datetime', 'last_did_at' => 'immutable_datetime', 'left_at' => 'immutable_datetime',
        ];
    }

    /** The stay that is open ends. Each is kept with its hours: whoever came twice was not there in between. */
    public function leaves(CarbonImmutable $at): void
    {
        $stays = $this->stays;
        $stays === [] || $stays[array_key_last($stays)]['to'] = $at->utc()->toIso8601ZuluString();
        $this->update(['left_at' => $at, 'last_did_at' => $at, 'stays' => $stays]);
    }

    /** What is known of a person: `invited`, `joined` or `left`. */
    public function did(): string
    {
        return match (true) {
            $this->joined_at === null => 'invited',
            $this->left_at !== null => 'left',
            default => 'joined',
        };
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class);
    }

    /** @return BelongsTo<WorkforceOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(WorkforceOrder::class);
    }
}
