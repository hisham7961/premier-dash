<?php

declare(strict_types=1);

namespace App\Domain\Legal\Registry;

use Illuminate\Database\Eloquent\Model;

/** One kind of legal record: what holds it, whose it is, what it is called and what can happen to it. */
final readonly class LegalRecordKind
{
    /**
     * @param  class-string<Model>  $model
     * @param  string  $module  where what writes it stands, under `app/Domain`
     * @param  list<string>  $events  how the acts recorded about it begin on the audit trail
     * @param  string|null  $permission  what somebody needs besides reaching the entity, to be told what one says
     */
    public function __construct(
        public string $key,
        public string $model,
        public string $module,
        public string $label,
        public string $labelAr,
        public array $events = [],
        public ?string $permission = null,
    ) {}
}
