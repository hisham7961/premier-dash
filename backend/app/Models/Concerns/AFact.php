<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;
use App\Models\ConnectSource;
use App\Models\FabricRecord;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing as it stands now, as its source told it. What it carries is said by its dataset and by nothing else.
 *
 * It is written by `Fabric\Intake\Intake` alone, together with the record it came from, so it cannot be saved from here.
 *
 * @property int $legal_entity_id
 * @property int $connect_source_id
 * @property string $key
 * @property int $revision
 */
trait AFact
{
    use ReadAsItsDatasetSays;

    public static function dataset(): Dataset
    {
        return Datasets::get(substr(self::tableOfIt(), 7));
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class, 'connect_source_id');
    }

    /** @return BelongsTo<FabricRecord, $this> the state that stands here, as it was told */
    public function record(): BelongsTo
    {
        return $this->belongsTo(FabricRecord::class, 'fabric_record_id');
    }

    /** @return array<string, string> */
    private static function common(): array
    {
        return ['revision' => 'integer', 'seen_at' => 'immutable_datetime', 'taken_at' => 'immutable_datetime', 'gone_at' => 'immutable_datetime', 'on_day' => 'immutable_date'];
    }
}
