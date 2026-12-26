<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\Contracts\SaysWhatIsStopped;
use App\Domain\Support\ReadOnce;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Builder;

/** The one stop there is: of everything, or of the office a company has. A pause of an office rests its employees and no more. */
final readonly class StopsOfTheWorkforce implements SaysWhatIsStopped
{
    public function among(array $companies): array
    {
        sort($companies);

        return $companies === [] ? [] : ReadOnce::of('the work is stopped among '.implode(',', $companies), static function () use ($companies): array {
            $standing = WorkforceHold::query()->whateverTheOffice()->standing()
                ->where(static fn (Builder $either): Builder => $either->where('scope', WorkforceHold::EVERYTHING)
                    ->orWhere(static fn (Builder $one): Builder => $one->where('scope', WorkforceHold::OFFICE)->where('kind', WorkforceHold::STOP)))->get(['scope', 'office_id']);

            return match (true) {
                $standing->isEmpty() => [],
                $standing->contains('scope', WorkforceHold::EVERYTHING) => $companies,
                default => WorkforceOffice::query()->whateverTheOffice()->whereKey($standing->pluck('office_id'))->where('kind', WorkforceOffice::COMPANY)
                    ->whereIn('legal_entity_id', $companies)->orderBy('legal_entity_id')->pluck('legal_entity_id')->map(intval(...))->all(),
            };
        });
    }
}
