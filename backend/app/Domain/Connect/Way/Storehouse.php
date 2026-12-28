<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Made;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Models\ConnectAccount;
use App\Models\ConnectStorage;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Where a provider laid what it made. The address comes out of an answer, so nothing of it is believed: its host is one
 * the manifest names whole, or one a person said yes to for this one account, and nothing of ours goes along.
 */
final readonly class Storehouse
{
    /** The letters of an address, without the two that some read as its end and others do not. */
    private const ADDRESS = '~^https://(?<host>[a-z0-9.-]{4,253})(?:[/?][!"$-\[\]^-\~]*)?$~iD';

    private const LONGEST = 8_192;

    /** @throws Refused without a word of the address */
    public function holdsFor(ConnectAccount $account, Made $made, #[SensitiveParameter] string $address): void
    {
        $host = self::hostOf($address) ?? throw new Refused(Refused::NOT_ASKED, 'storage_unfit');

        if (! $made->isNamed($host)) {
            $made->isOfAFamily($host) || throw new Refused(Refused::NOT_ASKED, 'storage_not_named');
            $this->isSaidYesTo($account, $host) || throw new Refused(Refused::NOT_ASKED, 'storage_not_approved');
        }
    }

    public static function hostOf(#[SensitiveParameter] string $address): ?string
    {
        if (strlen($address) > self::LONGEST || preg_match(self::ADDRESS, $address, $met) !== 1) {
            return null;
        }

        $host = strtolower($met['host']);

        return ManifestCheck::isAName($host) ? $host : null;
    }

    /** One that nobody has spoken about yet is written down whole, so that somebody can. The last one that was met waits,
     *  in the place of the one before it: whoever says yes to that one is told that the name is another. */
    private function isSaidYesTo(ConnectAccount $account, string $host): bool
    {
        $state = ConnectStorage::query()->where('connect_account_id', $account->id)->where('host', $host)->value('state');

        if ($state === null) {
            DB::transaction(static function () use ($account, $host): void {
                ConnectStorage::query()->where('connect_account_id', $account->id)->where('state', ConnectStorage::ASKED)->update(['host' => $host, 'seen_at' => now()]) > 0
                    || ConnectStorage::query()->insertOrIgnore(['legal_entity_id' => $account->legal_entity_id, 'connect_account_id' => $account->id, 'host' => $host, 'state' => ConnectStorage::ASKED, 'seen_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            });
        }

        return $state === ConnectStorage::APPROVED;
    }
}
