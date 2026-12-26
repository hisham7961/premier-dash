<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** The keys one page of a reading brought, kept until the reading is over: what is not among them is missing at the source. */
class ConnectRunKeys extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $table = 'connect_run_keys';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['keys' => 'array'];
    }
}
