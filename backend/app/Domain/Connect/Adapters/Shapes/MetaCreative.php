<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/** What an advertisement of Meta is made of: a link, a picture, a film and cards each stand in another place there. */
final class MetaCreative implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        if ($dataset !== 'creatives') {
            return [$told];
        }

        $spec = is_array($told['object_story_spec'] ?? null) ? $told['object_story_spec'] : [];
        [$link, $film, $feed] = [(array) ($spec['link_data'] ?? []), (array) ($spec['video_data'] ?? []), (array) ($told['asset_feed_spec'] ?? [])];
        $cards = $link['child_attachments'] ?? null;

        return [$told + [
            '@format' => match (true) {
                // Meta puts one together of several pictures and texts for each who sees it.
                $feed !== [] => 'other',
                is_array($cards) && count($cards) > 1 => 'carousel',
                isset($told['video_id']) || $film !== [] || ($told['object_type'] ?? null) === 'VIDEO' => 'video',
                isset($told['image_hash']) || isset($link['image_hash']) || isset($spec['photo_data']) || ($told['object_type'] ?? null) === 'PHOTO' => 'image',
                default => 'other',
            },
            '@headline' => $told['title'] ?? $link['name'] ?? $film['title'] ?? null,
            '@path' => Landing::path($link['link'] ?? $film['call_to_action']['value']['link'] ?? $told['object_url'] ?? null),
        ]];
    }
}
