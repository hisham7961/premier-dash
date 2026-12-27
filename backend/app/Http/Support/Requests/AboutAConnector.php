<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Models\Approval;

/** A version of a connector written here: which servers it asks, for what, with which right, and how it differs from the one in force. */
final class AboutAConnector implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $names = is_array($asked['names'] ?? null) ? $asked['names'] : [];
        $said->words('connector', ['en' => (string) ($names['en'] ?? $asked['connector'] ?? ''), 'ar' => (string) ($names['ar'] ?? $asked['connector'] ?? '')], self::page($request))
            ->typed('version', $asked['version'] ?? null)->typed('version_before', $asked['follows'] ?? null);

        foreach (['host', 'question', 'right', 'meaning', 'field'] as $what) {
            $times = (int) ($asked['new'][$what] ?? 0);
            $times === 0 || $said->words('differs', ['en' => __("enterprise_builder.differs.{$what}", ['times' => $times], 'en'), 'ar' => __("enterprise_builder.differs.{$what}", ['times' => $times], 'ar')]);
        }

        $said->items('servers_asked', self::plain($asked['hosts'] ?? []))->items('questions_asked', self::plain($asked['questions'] ?? []))->items('rights_used', self::plain($asked['rights'] ?? []))
            ->typed('why', $asked['because'] ?? null);
    }

    /** Where the whole difference stands. */
    private static function page(Approval $request): ?string
    {
        return $request->subject_id === null ? null : "/enterprise/connectors/written/{$request->subject_id}";
    }

    /** @return list<array{en: string, ar: string}> */
    private static function plain(mixed $all): array
    {
        return array_map(static fn (string $one): array => ['en' => $one, 'ar' => $one], array_slice(array_values(array_filter((array) $all, is_string(...))), 0, 40));
    }
}
