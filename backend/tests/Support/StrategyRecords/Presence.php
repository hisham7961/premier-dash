<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyChannelFigure;
use App\Models\StrategyChannelImport;
use App\Models\StrategyFeedbackSum;
use App\Models\StrategyMention;
use App\Models\StrategyPresenceAdvice;
use App\Models\StrategyPresenceFinding;
use App\Models\StrategyPresencePlace;
use App\Models\StrategySiteCheck;
use App\Models\StrategySocialPost;
use App\Models\User;

final class Presence implements OneOfEach
{
    public function models(): array
    {
        return [
            'site or channel of a company' => StrategyPresencePlace::class,
            'look at a page' => StrategySiteCheck::class,
            'finding on a site' => StrategyPresenceFinding::class,
            'post of a channel' => StrategySocialPost::class,
            'export of a channel' => StrategyChannelImport::class,
            'figure of a channel' => StrategyChannelFigure::class,
            'sum of what people wrote' => StrategyFeedbackSum::class,
            'mention of a company' => StrategyMention::class,
            'advice on the presence' => StrategyPresenceAdvice::class,
        ];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        app(LegalEntityContext::class)->runOnly((int) $company->id, static function () use ($company, $by): void {
            $its = ['legal_entity_id' => $company->id];
            $said = Said::of('strategy_presence.tower.sites');
            $sure = Confidence::of(Confidence::LOW, $said)->toKept();
            $digest = str_repeat('a', 64);
            $place = StrategyPresencePlace::query()->create($its + ['kind' => 'site', 'address' => 'https://quay.example.test/', 'address_digest' => $digest, 'host' => 'quay.example.test', 'name' => 'Invented']);
            $of = $its + ['strategy_presence_place_id' => $place->id];
            StrategySiteCheck::query()->create($of + ['round' => 'invented', 'kind' => 'home', 'address' => 'https://quay.example.test/', 'address_digest' => $digest, 'state' => 'read', 'found' => [], 'checked_on' => '2027-01-31', 'checked_at' => '2027-01-31 06:00:00']);
            StrategyPresenceFinding::query()->create($of + ['kind' => 'certificate_ends', 'severity' => 'high', 'nature' => 'fact', 'digest' => $digest, 'said' => $said->toKept(), 'confidence' => $sure, 'first_seen_on' => '2027-01-31', 'last_seen_on' => '2027-01-31']);
            $post = StrategySocialPost::query()->create($of + ['address' => 'https://quay.example.test/post', 'address_digest' => $digest, 'format' => 'article', 'language' => 'ar', 'topics' => [], 'offer_keys' => [], 'origin' => 'public', 'first_seen_on' => '2027-01-31', 'last_seen_on' => '2027-01-31']);
            $import = StrategyChannelImport::query()->create($of + ['kind' => 'figures', 'file_name' => 'invented.csv', 'file_digest' => $digest, 'taken_from' => 'Invented', 'rows' => 1, 'taken' => 1, 'problems' => [], 'left_out' => [], 'brought_by' => $by->id]);
            StrategyChannelFigure::query()->create($of + ['strategy_social_post_id' => $post->id, 'strategy_channel_import_id' => $import->id, 'metric' => 'reach', 'value' => '1', 'origin' => 'export', 'seen_on' => '2027-01-31']);
            StrategyFeedbackSum::query()->create($of + ['strategy_channel_import_id' => $import->id, 'language' => 'ar', 'sample' => 1, 'with_rating' => 0, 'tone' => [], 'themes' => [], 'confidence' => $sure]);
            $mention = StrategyMention::query()->create($its + ['address' => 'https://quay.example.test/about', 'address_digest' => $digest, 'host' => 'quay.example.test', 'kind' => 'article', 'nature' => 'fact', 'strength' => 'strong', 'signs' => [], 'named' => [], 'concerns' => [], 'first_seen_on' => '2027-01-31', 'last_seen_on' => '2027-01-31', 'found_by' => 'person', 'added_by' => $by->id]);
            StrategyPresenceAdvice::query()->create($of + ['strategy_mention_id' => $mention->id, 'kind' => 'repair_pages', 'area' => 'site', 'digest' => $digest, 'priority' => 2, 'said' => $said->toKept(), 'why' => [], 'supposed' => $said->toKept(), 'effort' => 'small', 'measure' => $said->toKept(), 'steps' => [], 'confidence' => $sure, 'finding_ids' => [], 'offer_keys' => [], 'worked_on' => '2027-01-31']);
        });
    }
}
