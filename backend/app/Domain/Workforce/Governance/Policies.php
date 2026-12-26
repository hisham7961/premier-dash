<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Ai\Privacy\Classification;
use App\Domain\Support\ReadOnce;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePolicy;
use Illuminate\Database\Eloquent\Collection;

/** What an office says of an act by one of its employees, whatever their terms and level say. A no goes before a yes that is wanted. */
final readonly class Policies
{
    /**
     * @param  string|null  $data  class of the data the act reads. Null where nobody can say: a rule for a class holds then as well, because what is not known is not allowed
     * @param  WorkforceOrder|null  $order  the piece of work, which says which brand and which activity it is about
     * @return WorkforcePolicy|null the strictest that applies, or null where the office says nothing
     */
    public function over(WorkforceOffice $office, WorkforceDeployment $deployment, string $act, ?string $data = null, ?WorkforceOrder $order = null): ?WorkforcePolicy
    {
        $departments = WorkChain::departments($deployment->department_id === null ? null : (int) $deployment->department_id, (int) $office->id);

        $about = null;

        // An employee is told of many acts one after the other, and the rules of its office are one short list.
        return ReadOnce::of('policies in force in the office '.$office->id, static fn (): Collection => WorkforcePolicy::query()->whateverTheOffice()->inForce()->where('office_id', $office->id)->orderByRaw("rule = 'forbid' desc, id")->get())
            ->filter(static fn (WorkforcePolicy $one): bool => ($one->act === null || $one->act === $act) && ($one->department_id === null || in_array((int) $one->department_id, $departments, true)))
            ->first(static function (WorkforcePolicy $one) use ($data, $deployment, $order, &$about): bool {
                if ($one->brand_id !== null || $one->activity !== null) {
                    $about ??= WhatItIsAbout::of($deployment, $order);

                    if (($one->brand_id !== null && ! in_array($one->brand_id, $about->brands, true)) || ($one->activity !== null && ! in_array($one->activity, $about->activities, true))) {
                        return false;
                    }
                }

                return $one->data === null || $data === null || Classification::rank($data) >= Classification::rank($one->data);
            });
    }
}
