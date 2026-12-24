<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Reputation;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Research\Reading\KeptObservations;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Parties\PartyDraft;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\ResearchObservation;
use App\Models\ResearchPageVersion;
use App\Models\StrategyMention;
use App\Models\User;

/** Public pages of others that name us, each once, with what a person made of it. Nobody is written to. */
final readonly class Mentions
{
    public function __construct(private MentionReader $reader, private EvidenceDesk $evidence, private PartyBook $parties, private EntityClock $clock, private AuditLogger $audit) {}

    /** @param  string  $foundBy  `search`, `research` or `person` */
    public function take(Knowledge $who, ResearchPageVersion $version, string $foundBy, ?int $addedBy = null): ?StrategyMention
    {
        $said = $this->reader->read($who, $version);

        if ($said === null) {
            return null;
        }

        $seen = $said['observations'];
        unset($said['observations']);
        $today = $this->clock->today($who->company)->toDateString();
        $party = $said['kind'] === 'shop' ? $this->parties->samePartyAs($who, self::seller($said['address'], $said['host'])) : null;
        $mention = StrategyMention::query()->whateverItNeeds()->createOrFirst(['legal_entity_id' => $who->company->id, 'address_digest' => $said['address_digest']], [
            ...$said, 'strategy_party_id' => $party?->id, 'first_seen_on' => $today, 'last_seen_on' => $today, 'looked_at' => now(), 'found_by' => $foundBy, 'added_by' => $addedBy, 'state' => StrategyMention::OPEN,
        ]);

        if (! $mention->wasRecentlyCreated) {
            // Something else to ask is something new to look at, whatever somebody said about the last question. So is another price or rating behind the same question.
            $isOther = $said['issue'] !== null && $said['issue'] !== $mention->issue;
            $isNew = $isOther || ($said['issue'] !== null && $mention->gist !== null && $said['gist'] !== $mention->gist);

            if ($isNew && ($mention->state !== StrategyMention::OPEN || $mention->law_link !== null)) {
                $this->audit->log('strategy.mention.became_another', $mention, context: ['legal_entity_id' => (int) $mention->legal_entity_id, 'issue' => $mention->issue, 'state' => $mention->state, 'link' => $mention->law_link]);
            }

            $mention->update([
                ...$said, 'strategy_party_id' => $mention->strategy_party_id ?? $party?->id, 'last_seen_on' => $today, 'looked_at' => now(),
                ...$isNew ? [...$mention->askedAgain($mention->state), 'state' => StrategyMention::OPEN] : [],
                // The matter of a shop stays its matter at another price. Another question was not asked yet.
                ...$isOther ? ['law_link' => null] : [],
            ]);
        }

        $about = Said::of('strategy_presence.a_mention', ['where' => $said['host'], 'day' => $today]);

        foreach (ResearchObservation::query()->with('translations')->whereKey($seen)->get() as $row) {
            $this->evidence->attach($mention, $this->evidence->keep($who->company, EvidenceDraft::ofObservation(KeptObservations::one($row), $about)), EvidenceKind::SUPPORTS);
        }

        if ($seen === []) {
            $this->evidence->attach($mention, $this->evidence->keep($who->company, new EvidenceDraft(
                EvidenceKind::PUBLIC_OBSERVATION, ['observation_id' => null, 'version_id' => $version->id, 'text' => $version->title, 'address' => $said['address']],
                Standing::OBSERVED_PUBLIC, $about, publishedOn: $said['published_on'], observedAt: $version->observed_at,
            )), EvidenceKind::SUPPORTS);
        }

        return $mention;
    }

    /** What a person made of it. `looked_at` says that it was dealt with, `set_aside` that it is nothing. */
    public function decide(StrategyMention $mention, string $state, ?string $because, User $by): void
    {
        $mention->update($state === StrategyMention::OPEN ? [...$mention->askedAgain($mention->state), 'state' => $state]
            : ['state' => $state, 'because' => $because, 'decided_by' => $by->id, 'decided_at' => now()]);
        $this->audit->log('strategy.mention.'.$state, $mention, context: ['legal_entity_id' => (int) $mention->legal_entity_id, 'issue' => $mention->issue], actor: $by);
    }

    public function linkTheLaw(StrategyMention $mention, ?string $link, User $by): void
    {
        $mention->update(['law_link' => $link]);
        $this->audit->log('strategy.mention.law_linked', $mention, context: ['legal_entity_id' => (int) $mention->legal_entity_id, 'issue' => $mention->issue, 'link' => $link], actor: $by);
    }

    /** Put the shop into the one book of outside parties, where it waits for a person like everybody else. @return list<string> what stands in the way */
    public function putInTheBook(Knowledge $who, StrategyMention $mention, string $name, User $by): array
    {
        if ($mention->kind !== 'shop') {
            return ['is_no_shop'];
        }

        $party = $this->parties->suggest($who, self::seller($mention->address, $name));

        if ($party === null) {
            return ['left_out_by_the_profile'];
        }

        $mention->update(['strategy_party_id' => $party->id]);
        $this->audit->log('strategy.mention.party_suggested', $mention, context: ['legal_entity_id' => (int) $who->company->id, 'party_id' => (int) $party->id], actor: $by);

        return [];
    }

    /** What a person could do next. Every step is one of theirs. */
    public static function nextStep(StrategyMention $mention): Said
    {
        return Said::of('strategy_presence.next.'.match (true) {
            $mention->state !== StrategyMention::OPEN => 'nothing_waits',
            $mention->issue === null => 'read_it',
            default => $mention->issue,
        });
    }

    /** Whose right it is and what follows from it is answered in the compliance center, and only there. */
    public static function asksTheLaw(StrategyMention $mention): bool
    {
        return in_array($mention->issue, ['looks_like_our_site', 'uses_our_name', 'price_far_below', 'unknown_seller'], true);
    }

    private static function seller(string $address, string $name): PartyDraft
    {
        $because = Said::of('strategy_presence.a_shop_that_lists_us', ['where' => (string) parse_url($address, PHP_URL_HOST)]);
        $root = 'https://'.parse_url($address, PHP_URL_HOST).'/';

        return new PartyDraft($name, 'presence', [PartyRole::RESELLER => [$because]], Confidence::of(Confidence::MEDIUM, $because), address: PublicPlace::of($root)?->isShared ? $address : $root);
    }
}
