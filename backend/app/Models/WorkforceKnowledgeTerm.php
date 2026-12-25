<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;

/** What an office agreed for one kind of knowledge: taken without a person or not, how long it holds, when its words go. */
class WorkforceKnowledgeTerm extends Model
{
    use KeptInAnOffice;

    protected $table = 'workforce_knowledge_terms';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['by_rule' => 'boolean', 'stays_days' => 'integer', 'forget_after_days' => 'integer'];
    }
}
