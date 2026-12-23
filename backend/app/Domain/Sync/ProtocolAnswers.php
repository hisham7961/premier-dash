<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Odoo\ProtocolProbe;
use App\Models\OdooConnection;
use Illuminate\Support\Arr;

/**
 * What each protocol answered when an account's server was last asked, in words.
 *
 * Both clients show it and neither has words of its own for it. A refusal is said by the name and with
 * the advice it has everywhere else on the platform.
 */
final class ProtocolAnswers
{
    /**
     * @return list<array{protocol: string, state: string, missing: list<string>, says: array{en: string, ar: string}, fix: array{en: string, ar: string}|null}>
     */
    public static function of(OdooConnection $connection): array
    {
        return array_map(static function (array $answer): array {
            $refused = $answer['state'] === ProtocolProbe::REFUSES ? SyncFailure::describe($answer['reason'] ?? null) : null;

            return [
                'protocol' => (string) $answer['protocol'],
                'state' => (string) $answer['state'],
                'missing' => $answer['missing'] ?? [],
                'says' => $refused['title'] ?? ['en' => self::say($answer, 'en'), 'ar' => self::say($answer, 'ar')],
                'fix' => $refused['fix'] ?? null,
            ];
        }, $connection->protocol_answers ?? []);
    }

    /** @param  array<string, mixed>  $answer */
    private static function say(array $answer, string $locale): string
    {
        $words = static fn (string $key, array $with = []): string => (string) trans('odoo.protocol_answer.'.$key, $with, $locale);
        $missing = $answer['missing'] ?? [];

        return match ($answer['state']) {
            ProtocolProbe::NOT_THERE => ($answer['series'] ?? null) === null ? $words('not_there_unnamed') : $words('not_there', ['series' => $answer['series']]),
            ProtocolProbe::NOT_ASKED => $missing === [] ? $words('same_address') : $words('not_asked', [
                'what' => Arr::join(array_map(static fn (string $field): string => $words('needs.'.$field), $missing), $locale === 'ar' ? '، ' : ', ', $words('and')),
            ]),
            default => $words('answers'),
        };
    }
}
