<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Access\AuditLogger;
use App\Domain\Connect\Files\Shapes\KnownCodes;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use DateTimeZone;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What files are brought to: a bank account, a carrier, a supplier's list. It is a source like any other, with the
 * difference that nobody is asked at a provider. All of a company hang on one account of its own that has no secret.
 */
final readonly class FileSources
{
    public const PROVIDER = 'file';

    /** The kinds a file can be about. An ad account or a store that is read by itself is not among them only by its name. */
    public const KINDS = ConnectSource::KINDS;

    public function __construct(private AuditLogger $audit) {}

    /** @return Collection<int, ConnectSource> */
    public function of(int $company): Collection
    {
        return ConnectSource::query()->where('legal_entity_id', $company)->where('state', ConnectSource::GIVEN)->whereHas('account', static fn ($account) => $account->where('origin', ConnectAccount::FILE))->orderBy('name')->get();
    }

    public function find(int $company, int $id): ?ConnectSource
    {
        return $this->of($company)->firstWhere('id', $id);
    }

    /** @throws ImportRefused */
    public function open(LegalEntity $company, User $by, string $kind, string $name, ?string $currency, string $zone): ConnectSource
    {
        $name = Str::squish($name);
        $problems = array_filter([
            $name === '' ? 'source_without_a_name' : null,
            in_array($kind, self::KINDS, true) ? null : 'source_kind_unknown',
            $currency === null || KnownCodes::exists($currency) ? null : 'currency_unknown',
            in_array($zone, DateTimeZone::listIdentifiers(), true) ? null : 'zone_unknown',
        ]);

        if ($problems !== []) {
            throw new ImportRefused(...array_values($problems));
        }

        return DB::transaction(function () use ($company, $by, $kind, $name, $currency, $zone): ConnectSource {
            LegalEntity::query()->whereKey($company->id)->lockForUpdate()->first();

            if ($this->of((int) $company->id)->contains(static fn (ConnectSource $one): bool => $one->kind === $kind && mb_strtolower($one->name) === mb_strtolower($name))) {
                throw new ImportRefused('source_named_twice');
            }

            $account = ConnectAccount::query()->firstOrCreate(['legal_entity_id' => $company->id, 'origin' => ConnectAccount::FILE, 'provider' => self::PROVIDER], [
                'name' => 'Files', 'manifest_version' => 1, 'state' => ConnectAccount::ACTIVE, 'created_by' => $by->id, 'state_by' => $by->id, 'state_at' => now(),
            ]);
            $source = ConnectSource::query()->create([
                'legal_entity_id' => $company->id, 'connect_account_id' => $account->id, 'held_by' => $company->id, 'kind' => $kind, 'key' => (string) Str::ulid(), 'name' => mb_substr($name, 0, 160),
                'currency' => $currency, 'zone' => $zone, 'state' => ConnectSource::GIVEN, 'given_at' => now(), 'given_by' => $by->id,
            ]);
            $this->audit->log('enterprise.files.source_opened', $source, context: ['legal_entity_id' => (int) $company->id, 'kind' => $kind], actor: $by);

            return $source;
        });
    }
}
