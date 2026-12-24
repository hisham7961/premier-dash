<?php

declare(strict_types=1);

namespace App\Domain\Research\Search;

use App\Domain\Access\AuditLogger;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\Way\Address;
use App\Models\ResearchList;
use App\Models\User;

/** The public lists of the installation. They are shared by all its companies, so what one of them follows does not belong here. */
final class ListDesk
{
    public const NOT_USABLE = 'list_address_not_usable';

    public const THERE_ALREADY = 'list_is_there_already';

    public const NO_PLACE_FOR_WORDS = 'list_has_no_place_for_the_words';

    public function __construct(private readonly HostRules $rules, private readonly AuditLogger $audit) {}

    /** @param  array{kind: string, name: string, address: string, language?: ?string, country?: ?string, finds: string}  $said */
    public function add(array $said, User $by): ResearchList|string
    {
        $isSearch = $said['kind'] === ResearchList::OPEN_SEARCH;

        // The place for the words is no part of an address yet, so it is judged with a word in it.
        $address = Address::of(strtr($said['address'], ['{words}' => 'words', '{language}' => 'en', '{country}' => 'gb']));

        if ($address === null || $this->rules->whyNot($address) !== null) {
            return self::NOT_USABLE;
        }

        if ($isSearch !== str_contains($said['address'], '{words}')) {
            return self::NO_PLACE_FOR_WORDS;
        }

        $kept = $isSearch ? trim($said['address']) : $address->url;
        $list = ResearchList::query()->firstOrCreate(['address_digest' => hash('sha256', $kept)], [
            'kind' => $said['kind'], 'name' => $said['name'], 'address' => $kept, 'finds' => $said['finds'],
            'language' => $said['language'] ?? null, 'country' => isset($said['country']) ? strtoupper($said['country']) : null,
        ]);

        if (! $list->wasRecentlyCreated) {
            return self::THERE_ALREADY;
        }

        $this->audit->log('research.list_added', $list, [], ['address' => $kept], $by);

        return $list;
    }

    public function turn(ResearchList $list, bool $on, User $by): void
    {
        $before = $list->getAttributes();
        $list->update(['is_on' => $on]);
        $list->wasChanged('is_on') && $this->audit->logChange('research.list_changed', $list, $before, $by);
    }

    public function remove(ResearchList $list, User $by): void
    {
        $this->audit->log('research.list_removed', $list, [], ['address' => $list->address], $by);
        $list->delete();
    }
}
