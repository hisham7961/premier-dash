<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** One of the companies a ceiling is over. */
final class ResearchCeilingCompany extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $guarded = ['id'];
}
