<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One record a run read, made or moved on, by its kind and its number.
 *
 * It carries no words. What the record says is read where the record is, under its own rules, so a
 * reader who may not open it learns from here that there is one and nothing else.
 */
class LegalOfficerItem extends Model
{
    use LegalEntityScoped;

    public const READ = 'read';

    public const MADE = 'made';

    public const MOVED = 'moved';

    /** @var list<string> */
    public const PARTS = [self::READ, self::MADE, self::MOVED];

    public const AS_A_DRAFT = 'draft';

    public const AS_A_PROPOSAL = 'proposed';

    public const AS_OPEN_WORK = 'open';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['record_id' => 'integer', 'rests_on_id' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(LegalOfficerRun::class, 'legal_officer_run_id');
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(LegalOfficerStep::class, 'legal_officer_step_id');
    }
}
