<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * How a check worked, in its own words, at the time it found something.
 *
 * Written once for each wording and never changed: a check that is improved gets a new row, and
 * what it found before goes on saying how it was found. No company is named in one, so it carries
 * no company scope.
 */
final class BooksAuditMethod extends Model
{
    protected $guarded = ['id'];
}
