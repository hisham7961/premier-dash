<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Fabric\Contracts\Reference;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * That a key of an origin means a thing: how it was found, what speaks for and against it, how sure it is, who decided
 * and from when to when it held. A row is ended and never removed.
 */
class FabricEntityLink extends Model
{
    use LegalEntityScoped;

    public const PROPOSED = 'proposed';

    public const LINKED = 'linked';

    public const REJECTED = 'rejected';

    /** It was said and taken back, or nothing speaks for it any more. */
    public const UNDONE = 'undone';

    public const STATES = [self::PROPOSED, self::LINKED, self::REJECTED, self::UNDONE];

    public const WAYS = ['number', 'code', 'rule', 'person', 'model'];

    public const CERTAIN = 'certain';

    public const LIKELY = 'likely';

    public const WEAK = 'weak';

    public const SURENESS = [self::CERTAIN, self::LIKELY, self::WEAK];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected $attributes = ['evidence' => '[]', 'against' => '[]', 'told' => '{}', 'rule_version' => 1];

    protected function casts(): array
    {
        return [
            'evidence' => 'array', 'against' => 'array', 'told' => 'array', 'rule_version' => 'integer', 'connect_source_id' => 'integer', 'fabric_entity_id' => 'integer',
            'decided_at' => 'immutable_datetime', 'valid_from' => 'immutable_datetime', 'valid_to' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<FabricEntity, $this> */
    public function thing(): BelongsTo
    {
        return $this->belongsTo(FabricEntity::class, 'fabric_entity_id');
    }

    /** @return BelongsTo<ConnectSource, $this> none for one of the mirror */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class, 'connect_source_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** How this key is named among those a decision was made on. */
    public function ref(): string
    {
        return $this->origin.'|'.$this->key;
    }

    public function reference(): Reference
    {
        return new Reference($this->kind, $this->origin, $this->key);
    }
}
