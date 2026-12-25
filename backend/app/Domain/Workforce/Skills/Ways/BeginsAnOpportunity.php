<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Strategy\Chances\ChanceDesk;
use App\Domain\Strategy\Chances\ChanceType;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Workforce\Skills\Part;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;

/** A new opportunity in the book of the strategic center, at its first stage, with the reason as something stated. */
final readonly class BeginsAnOpportunity extends ForOneCompany
{
    public function takes(): array
    {
        return [
            'type' => Fields::oneOf(ChanceType::ALL), 'scope' => Fields::oneOf(ChanceType::SCOPES), 'title' => Fields::words(250, 3), 'because' => Fields::words(2000, 3),
            'country' => ['type' => 'string', 'pattern' => '^[A-Z]{2}$'],
        ];
    }

    public function requires(): array
    {
        return ['type', 'title', 'because'];
    }

    protected function leave(Knowledge $who, SkillCall $call, Reading $reading, Part $part): array
    {
        $says = $call->input;
        $made = app(ChanceDesk::class)->begin($who, [
            'type' => $says['type'], 'scope' => $says['scope'] ?? 'company', 'title' => $says['title'], 'title_ar' => null, 'country' => $says['country'] ?? null, 'offer_keys' => [], 'because' => $says['because'], 'owner_id' => null,
        ], $reading->language, $call->for->user);

        if (is_array($made)) {
            return $made;
        }

        $reading->made('strategy_opportunity', (int) $made->id);
        $reading->source('strategy_opportunity', (int) $made->id, $says['title'], $part->company->freshTimestamp()->toDateString());

        return [];
    }
}
