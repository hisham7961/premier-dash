<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something said about a piece of work on its way: a question, its answer, a handing over. Only added to. */
class WorkforceOrderNote extends Model
{
    use KeptInAnOffice;

    public const QUESTION = 'question';

    public const ANSWER = 'answer';

    public const HANDOVER = 'handover';

    public const REASON = 'reason';

    public const DONE = 'done';

    /** Said by the person who has it: that they do it, or that they do not and why. */
    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    /** What speaks for it, and what shows that it was done outside the house. */
    public const EVIDENCE = 'evidence';

    public const OUTSIDE = 'outside';

    /** Why it has another aim, and why it was taken up again after it was finished. */
    public const REDIRECTED = 'redirected';

    public const REOPENED = 'reopened';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'office_id' => 'integer', 'order_id' => 'integer', 'document_id' => 'integer', 'happened_on' => 'immutable_date'];
    }

    /** @return BelongsTo<User, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by_user_id')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'by_deployment_id');
    }
}
