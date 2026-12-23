<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Models\OdooCapability;
use App\Models\OdooConnection;

/**
 * What the Odoo of one account does not record, and what it calls by another name than usual.
 *
 * It is said on the page of the account, before anybody lets it go live. Once the account was tested its
 * own server has described itself and that is what counts, because a database can differ from its release.
 * Until then it is said as the release is published, by whoever named the release.
 */
final class ReleaseDifferences
{
    /** The names everything here is compared with: those of the one release that is read for real. */
    public const COMPARED_WITH = ServerIdentity::READ_FOR_REAL['series'];

    public const BY_THE_SERVER = 'server';

    public const BY_A_PERSON = 'person';

    /**
     * @return array{
     *     series: ?string, named_by: ?string, says: array{en: string, ar: string},
     *     unknown: list<array{key: string, what: array{en: string, ar: string}, says: array{en: string, ar: string}}>,
     *     otherwise: list<array{key: string, what: array{en: string, ar: string}, model: string, names: list<string>, says: array{en: string, ar: string}|null}>,
     * }
     */
    public static function for(OdooConnection $connection): array
    {
        $series = $connection->server_series ?? $connection->configured_series;
        $release = ReleaseNames::readFor($series);
        $described = self::described($connection);
        $unknown = $otherwise = [];

        foreach (ReleaseNames::facts() as $fact) {
            $usual = ReleaseNames::in(self::COMPARED_WITH, $fact);
            $published = $release === null ? null : ReleaseNames::in($release, $fact);

            if (array_key_exists($fact['model'], $described)) {
                if ($described[$fact['model']] === null) {
                    // It has no such model at all, which the list of models says.
                    continue;
                }

                $names = self::standingIn($described[$fact['model']], $fact);
                // The release has it and this server does not show it. That is no matter of releases.
                $withheld = $names === null && $published !== null;
            } elseif ($release !== null) {
                [$names, $withheld] = [$published, false];
            } else {
                continue;
            }

            $about = ['key' => $fact['key'], 'what' => self::pair($fact['what'])];

            if ($names === null) {
                $unknown[] = [...$about, 'says' => self::pair(match (true) {
                    $withheld => [
                        'Odoo has it and does not show it to the user of this account. That user’s rights in Odoo decide it.',
                        'هو موجود في أودو ولا يُعرض لمستخدم هذا الحساب، وصلاحيات هذا المستخدم في أودو هي ما يحدد ذلك.',
                    ],
                    // It speaks of releases, so it is only true of one whose source was read.
                    $release !== null && $fact['without'] !== null => $fact['without'],
                    default => [
                        'This server does not have it, so it is shown as not known.',
                        'ليس في هذا الخادم، فيظهر غير معروف.',
                    ],
                })];
            } elseif ($usual !== null && $names !== $usual) {
                $otherwise[] = [
                    ...$about,
                    'model' => $fact['model'],
                    'names' => $names,
                    'says' => $fact['note'] === null ? null : self::pair($fact['note']),
                ];
            }
        }

        return [
            'series' => $series,
            'named_by' => match (true) {
                $connection->server_series !== null => self::BY_THE_SERVER,
                $connection->configured_series !== null => self::BY_A_PERSON,
                default => null,
            },
            'says' => self::pair(self::says($series, $release, $described !== [], $connection->server_series !== null)),
            'unknown' => $unknown,
            'otherwise' => $otherwise,
        ];
    }

    /**
     * What this account's own server said of the models these facts are about.
     *
     * Not while the account shows the demonstration data: what is on record may be that data's answer.
     *
     * @return array<string, ?OdooCapability> by model, null where the server has no such model
     */
    private static function described(OdooConnection $connection): array
    {
        if ($connection->isMock()) {
            return [];
        }

        return OdooCapability::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereNotNull('probed_at')
            ->whereIn('model', array_unique(array_column(ReleaseNames::facts(), 'model')))
            ->get()
            // One it refuses says nothing about what it is made of.
            ->reject(static fn (OdooCapability $one): bool => $one->available && blank($one->fields))
            ->mapWithKeys(static fn (OdooCapability $one): array => [(string) $one->model => $one->available ? $one : null])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $fact
     * @return list<string>|null
     */
    private static function standingIn(OdooCapability $model, array $fact): ?array
    {
        if ($fact['of_model']) {
            return [$model->odoo_name ?? $fact['model']];
        }

        // The latest first: a database that kept an older name beside the present one is read by the present.
        foreach (array_reverse($fact['names']) as $name) {
            if (array_diff($name['names'], array_keys($model->fields ?? [])) === []) {
                return $name['names'];
            }
        }

        return null;
    }

    /** @return array{0: string, 1: string} */
    private static function says(?string $series, ?string $release, bool $described, bool $read): array
    {
        return match (true) {
            $series === null && ! $described => [
                'Which release this server runs is not known yet. It is read when the account is tested, or you can name it above.',
                'لم يُعرف بعد أي إصدار يعمل عليه هذا الخادم. يُقرأ عند اختبار الحساب، ويمكنك تسميته في الأعلى.',
            ],
            $described => [
                'This is what the account’s own server says of itself.',
                'هذا ما يقوله خادم الحساب عن نفسه.',
            ],
            $release === null => [
                "What Odoo {$series} calls by another name is not on record here. It is read from the server when the account is tested.",
                "ما يسمّيه أودو {$series} باسم آخر غير مسجّل هنا، ويُقرأ من الخادم عند اختبار الحساب.",
            ],
            $read => [
                "This is Odoo {$series} as it is published. What this server itself has is read after the account goes live.",
                "هذا أودو {$series} كما نُشر. أما ما لدى هذا الخادم نفسه فيُقرأ بعد أن يصبح الحساب مباشراً.",
            ],
            default => [
                "This is Odoo {$series} as it is published, the release you named. The server is asked when the account is tested.",
                "هذا أودو {$series} كما نُشر، وهو الإصدار الذي سمّيته. ويُسأل الخادم عند اختبار الحساب.",
            ],
        };
    }

    /**
     * @param  array{0: string, 1: string}  $said
     * @return array{en: string, ar: string}
     */
    private static function pair(array $said): array
    {
        return ['en' => $said[0], 'ar' => $said[1]];
    }
}
