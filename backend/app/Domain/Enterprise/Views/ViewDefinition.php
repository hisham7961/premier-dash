<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

use App\Domain\Strategy\Said;
use JsonSerializable;

/** What a view is, before anybody asks it. */
final readonly class ViewDefinition implements JsonSerializable
{
    /**
     * @param  string  $key  lasting: `<area>.<name>`
     * @param  Said  $about  the question it answers, in one sentence
     * @param  list<string>  $permissions  every one of them is needed, beside `enterprise.view`
     * @param  list<string>  $asks  rows of `tools/v7/requirements.txt` it answers
     * @param  list<string>  $datasets  what it rests on, for its coverage: a dataset of the fabric, or `odoo:<step>`
     * @param  list<string>  $filters  of `Filter`, beside companies and days
     * @param  list<string>  $fits  kinds of business it makes sense for; none named is any
     * @param  list<array{key: string, title: Said}>  $sorts
     * @param  bool  $isKept  false where the engine behind it keeps its answer by everything it rests on: kept here as well it would be older than the page of that engine
     */
    public function __construct(
        public string $key,
        public string $area,
        public Said $title,
        public Said $about,
        public array $permissions,
        public array $asks,
        public array $datasets,
        public array $filters = [],
        public array $fits = [],
        public array $sorts = [],
        public bool $isOfDays = true,
        public bool $takesSeveral = true,
        public bool $isExported = true,
        public int $version = 1,
        public bool $isKept = true,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'key' => $this->key, 'area' => $this->area, 'title' => $this->title, 'about' => $this->about, 'filters' => $this->filters, 'sorts' => $this->sorts,
            'is_of_days' => $this->isOfDays, 'takes_several' => $this->takesSeveral, 'is_exported' => $this->isExported, 'version' => $this->version,
        ];
    }
}
