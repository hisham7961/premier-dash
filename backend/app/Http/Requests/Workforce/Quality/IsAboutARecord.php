<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Quality;

use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Model;

/** A record of another office is not there, before anything is said of what was sent about it. */
trait IsAboutARecord
{
    /** @return array{0: class-string<Model>, 1: string} the kind of record and its place in the address */
    abstract protected function record(): array;

    protected function prepareForValidation(): void
    {
        [$model, $place] = $this->record();
        $office = $this->route('office');

        $model::query()->where('office_id', $office instanceof WorkforceOffice ? $office->id : (int) $office)->findOrFail((int) $this->route($place));
    }
}
