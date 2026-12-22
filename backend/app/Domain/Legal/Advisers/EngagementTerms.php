<?php

declare(strict_types=1);

namespace App\Domain\Legal\Advisers;

use App\Domain\Access\Engagement;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;

/**
 * What one engagement says, in the one form that is asked about, approved and written down.
 *
 * Built once from what was typed. The approval is bound to it as it stands here, so the row written
 * afterwards cannot open an area or a day the person deciding did not see.
 */
final readonly class EngagementTerms
{
    /**
     * @param  list<string>  $areas
     * @param  list<string>  $opens  categories from {@see Engagement::CATEGORIES}
     */
    private function __construct(
        public int $adviserId,
        public string $discipline,
        public string $purpose,
        public ?string $from,
        public ?string $until,
        public array $areas,
        public array $opens,
        public bool $copies,
    ) {}

    /** @param  array<string, mixed>  $given */
    public static function from(User $adviser, array $given): self
    {
        return self::read(['adviser_id' => (int) $adviser->id] + $given);
    }

    /** @param  array<string, mixed>  $payload  what an approval holds */
    public static function read(array $payload): self
    {
        $words = static function (mixed $list): array {
            $kept = array_values(array_unique(array_filter((array) $list, is_string(...))));
            sort($kept);

            return $kept;
        };

        return new self(
            adviserId: (int) ($payload['adviser_id'] ?? 0),
            discipline: (string) ($payload['discipline'] ?? ''),
            purpose: trim((string) ($payload['purpose'] ?? '')),
            from: isset($payload['from']) ? (string) $payload['from'] : null,
            until: isset($payload['until']) ? (string) $payload['until'] : null,
            areas: $words($payload['areas'] ?? []),
            opens: $words($payload['opens'] ?? []),
            copies: (bool) ($payload['copies'] ?? false),
        );
    }

    /** @return array<string, mixed> */
    public function payload(int $legalEntityId, string $adviser): array
    {
        return [
            'legal_entity_id' => $legalEntityId,
            'adviser_id' => $this->adviserId,
            // Beside the number, so that whoever decides reads a name and not only an id.
            'adviser' => $adviser,
            'discipline' => $this->discipline,
            'purpose' => $this->purpose,
            'from' => $this->from,
            'until' => $this->until,
            'areas' => $this->areas,
            'opens' => $this->opens,
            'copies' => $this->copies,
        ];
    }

    /** The first moment of it: now where it begins today, and otherwise the start of that day here. */
    public function begins(): CarbonImmutable
    {
        $day = CarbonImmutable::parse((string) $this->from, self::zone())->startOfDay();

        return $day->isFuture() ? $day->utc() : CarbonImmutable::now();
    }

    /** The end of the last day, which counts to its end. */
    public function ends(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->until, self::zone())->endOfDay()->utc();
    }

    /** Whether it stands from now. One asked for last week and approved today does. */
    public function beginsNow(): bool
    {
        return $this->from !== null && $this->from <= self::today();
    }

    /** @return array<string, mixed> the columns of the grant */
    public function columns(): array
    {
        $open = [];

        foreach (Engagement::CATEGORIES as $category => $meta) {
            $open[$meta['column']] = in_array($category, $this->opens, true);
        }

        return [
            'user_id' => $this->adviserId,
            'kind' => UserLegalEntityAccess::ADVISOR,
            'discipline' => $this->discipline,
            'purpose' => $this->purpose,
            'starts_at' => $this->begins(),
            'expires_at' => $this->ends(),
            'areas' => $this->areas,
            'may_take_copies' => $this->copies,
        ] + $open;
    }

    public static function today(): string
    {
        return CarbonImmutable::now(self::zone())->toDateString();
    }

    public static function zone(): string
    {
        return (string) config('premier.business_timezone', 'Asia/Kuwait');
    }
}
