<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Metrics;

use JsonSerializable;

/** One figure of the center as the dictionary keeps it: what it is called, how it is worked out and what it rests on. */
final readonly class Figure implements JsonSerializable
{
    /**
     * @param  string  $formula  in words, in both languages, naming the other figures it is made of
     * @param  string  $basis  the date and the side of tax it is of
     * @param  string  $unit  `money`, `percent`, `count`, `quantity` or `decimal`
     * @param  list<string>  $permissions  all of them are asked for
     * @param  string  $version  changes whenever the way it is worked out does
     * @param  list<string>  $restsOn  sets of facts, by their name in the engine
     * @param  bool  $isAsked  whether the engine answers it alone; otherwise the page that shows it works it out
     */
    public function __construct(
        public string $id, public string $en, public string $ar, public string $aboutEn, public string $aboutAr, public string $formulaEn, public string $formulaAr,
        public string $basisEn, public string $basisAr, public string $unit, public array $permissions, public string $version, public array $restsOn, public string $group, public bool $isAsked = true,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id, 'name' => ['en' => $this->en, 'ar' => $this->ar], 'about' => ['en' => $this->aboutEn, 'ar' => $this->aboutAr], 'formula' => ['en' => $this->formulaEn, 'ar' => $this->formulaAr],
            'basis' => ['en' => $this->basisEn, 'ar' => $this->basisAr], 'unit' => $this->unit, 'permissions' => $this->permissions, 'version' => $this->version, 'rests_on' => $this->restsOn, 'group' => $this->group, 'is_asked' => $this->isAsked,
        ];
    }
}
