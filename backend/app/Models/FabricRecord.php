<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One state of one thing as a source told it, with who read it and when. Only ever added to: what was believed yesterday
 * can be worked out again from here. The database refuses a change of it as well.
 *
 * @property array<string, mixed> $body the declared fields, amounts as told, those of its parts under their own dataset
 * @property bool $is_last whether it is the state that holds now
 */
class FabricRecord extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $hidden = ['person'];

    protected static function booted(): void
    {
        $refuse = static fn (): never => throw new LogicException('What a source said is kept as it was told.');

        static::saving($refuse);
        static::deleting($refuse);
    }

    protected function casts(): array
    {
        return [
            'legal_entity_id' => 'integer', 'connect_source_id' => 'integer', 'revision' => 'integer', 'version' => 'integer', 'run' => 'integer',
            'seen_at' => 'immutable_datetime', 'taken_at' => 'immutable_datetime', 'body' => 'array', 'is_gone' => 'boolean', 'is_ours' => 'boolean', 'is_last' => 'boolean',
        ];
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class, 'connect_source_id');
    }

    /** @return BelongsTo<User, $this> who brought it, where a person did */
    public function takenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by')->withTrashed();
    }
}
