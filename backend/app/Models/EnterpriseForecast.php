<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** What was said of one period of one figure before it began, and what it brought. The first word stands. */
class EnterpriseForecast extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'made_at' => 'immutable_datetime', 'came_at' => 'immutable_datetime', 'value' => 'string', 'lower' => 'string', 'upper' => 'string', 'simple' => 'string', 'came' => 'string'];
    }

    /** Whether it came inside the range that was told, null where it has not come or no range was told. */
    public function wasInside(): ?bool
    {
        return $this->came === null || $this->lower === null || $this->upper === null ? null : bccomp($this->came, $this->lower, 6) >= 0 && bccomp($this->came, $this->upper, 6) <= 0;
    }
}
