<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;

/** What somebody narrowed a page of the workforce center to, in one office. Nobody else sees it. */
class WorkforceSavedView extends Model
{
    use KeptInAnOffice;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['view' => 'array', 'office_id' => 'integer', 'user_id' => 'integer'];
    }
}
