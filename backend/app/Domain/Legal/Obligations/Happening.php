<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\DutyEvent;
use App\Domain\Legal\Rules\RuleWords;
use App\Models\LegalEntity;
use App\Models\LegalGovernanceAct;
use App\Models\ProductAdverseEvent;
use App\Models\ProductRecall;
use App\Models\RelatedParty;
use Carbon\CarbonImmutable;

/** One thing that happened to a company, or is about to, and the record that says so. */
final readonly class Happening
{
    /**
     * A registration limit passed on a day, or by it. Nobody records that: the documents add up to it. So no
     * duty is told apart by it, and it is only said beside the one it made.
     */
    public const LIMIT_PASSED = 'limit_passed';

    public const LIMIT_PASSED_BY = 'limit_passed_by';

    /**
     * @param  string  $event  one of `DutyEvent::ALL`
     * @param  CarbonImmutable  $on  the calendar day of it
     * @param  string  $key  the same for the same thing whenever it is read, so that with its day it
     *                       makes one duty
     * @param  int|null  $place  the jurisdiction it happened in, or null where it is about the company itself
     * @param  array{table: string, id: int}|null  $record  the row it was read off
     * @param  string|null  $tax  which tax a registration is for
     * @param  string|null  $doubt  why nobody can say that it was the first, or null
     * @param  string|null  $country  the country a first sale went to
     * @param  bool  $isCounted  nobody wrote this day down: a rule's cycle counts it from the first one
     */
    public function __construct(
        public string $event,
        public CarbonImmutable $on,
        public string $key,
        public ?int $place,
        public ?array $record = null,
        public ?string $tax = null,
        public ?string $doubt = null,
        public ?string $country = null,
        public bool $isCounted = false,
    ) {}

    /** The day it is told apart by in a list, and what sets it apart from everything else. @return array{0: string, 1: string} */
    public function identity(): array
    {
        return [$this->on->toDateString(), $this->key.':'.$this->on->toDateString()];
    }

    /** Whether it is known of before its day, as the end of a licence is. */
    public function isAnnounced(): bool
    {
        return in_array($this->event, DutyEvent::STILL_TO_COME, true);
    }

    /**
     * What a duty follows from, as one sentence with the page of the record it speaks of.
     *
     * @param  array<string, mixed>  $kept  what {@see self::toArray()} wrote beside the duty
     * @return array{en: string, ar: string, link: string|null}|null
     */
    public static function said(array $kept, int $entityId): ?array
    {
        $on = is_string($kept['on'] ?? null) ? RuleWords::day($kept['on']) : null;

        $isALimit = in_array($kept['code'] ?? null, [self::LIMIT_PASSED, self::LIMIT_PASSED_BY], true);

        if ($on === null || (! $isALimit && ! in_array($kept['code'] ?? null, DutyEvent::ALL, true))) {
            return null;
        }

        $country = is_string($kept['country'] ?? null) ? RuleWords::country($kept['country']) : ['en' => '', 'ar' => ''];
        $said = RuleWords::saying('happened.'.($kept['counted'] ?? false ? 'comes_round' : $kept['code']), ['day' => $on, 'country' => $country]);
        $doubt = in_array($kept['doubt'] ?? null, Happenings::DOUBTS, true) ? RuleWords::say('doubt.'.$kept['doubt']) : null;
        $again = is_string($kept['again_on'] ?? null) ? RuleWords::saying('happened.limit_passed_again', ['day' => RuleWords::day($kept['again_on'])]) : null;
        $page = match ($kept['record']['table'] ?? null) {
            'legal_entities', 'legal_entity_facts', 'legal_entity_registrations' => RecordPage::PAGES[LegalEntity::class].$entityId,
            'legal_governance_acts' => RecordPage::PAGES[LegalGovernanceAct::class].$kept['record']['id'],
            'related_parties' => RecordPage::PAGES[RelatedParty::class].$kept['record']['id'],
            'invoices' => '/legal/cross-border/documents/'.$kept['record']['id'],
            'product_adverse_events' => RecordPage::PAGES[ProductAdverseEvent::class].$kept['record']['id'],
            'product_recalls' => RecordPage::PAGES[ProductRecall::class].$kept['record']['id'],
            default => $isALimit ? '/legal/thresholds' : null,
        };

        return [
            'en' => $said['en'].($again === null ? '' : ' '.$again['en']).($doubt === null ? '' : ' '.$doubt['en']),
            'ar' => $said['ar'].($again === null ? '' : ' '.$again['ar']).($doubt === null ? '' : ' '.$doubt['ar']),
            'link' => RecordPage::of($page, $entityId),
        ];
    }

    /** @return array<string, mixed> what is kept beside the duty it made */
    public function toArray(): array
    {
        return array_filter([
            'code' => $this->event, 'on' => $this->on->toDateString(), 'country' => $this->country,
            'record' => $this->record, 'doubt' => $this->doubt, 'counted' => $this->isCounted ? true : null,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
