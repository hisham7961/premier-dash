<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Runs\Health;
use App\Domain\Support\Redactor;
use App\Models\ConnectAccount;
use App\Models\ConnectChange;
use App\Models\ConnectRefused;
use App\Models\ConnectRun;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\FabricDrift;
use Carbon\CarbonInterface;

/**
 * What somebody who helps needs to know about an account that does not read as it should: words of ours, days and counts.
 * No right and no mark of one, no address, no name, no setting, and nothing a provider said. It is shown before it is
 * taken, and what is taken is what was shown.
 */
final readonly class Diagnosis
{
    /** What the file says it is, for the policy that decides on files. */
    public const FILE = 'enterprise_diagnosis';

    public const FORMAT = 'json';

    /** The last readings of each stream, and the last moves of the account. */
    public const LAST = 10;

    /** All that is let through: a word of ours, or a word of a list a provider keeps. Whatever else stands in such a place is left out. */
    private const A_WORD = '/^[A-Za-z][A-Za-z0-9_.:-]{0,79}$/';

    public function __construct(private AccountDesk $desk, private Versions $versions, private Health $health, private LegalEntityContext $entities) {}

    /** @return array<string, mixed> of the companies in scope */
    public function of(ConnectAccount $account): array
    {
        $manifest = $this->desk->manifestOf($account);
        $health = $this->health->of($account);
        $sources = ConnectSource::query()->where('connect_account_id', $account->id)->orderBy('id')->limit(50)->get();
        $secrets = $this->entities->runOnly((int) $account->legal_entity_id, static fn () => ConnectSecret::query()->where('connect_account_id', $account->id)->whereNull('ended_at')->orderBy('id')->get());
        $changes = ConnectChange::query()->where('connect_account_id', $account->id)->orderByDesc('id')->limit(self::LAST)->get();

        return Redactor::array([
            'about' => 'premier_dash_connector_diagnosis', 'version' => 1,
            'connector' => ['key' => $account->provider, 'origin' => $account->origin, 'runs_on' => $account->manifest_version, 'before' => $account->version_before, 'newest' => $this->versions->newer($account)?->version, 'is_retired' => $manifest->whyRetired() !== null, 'way' => $manifest->auth['kind']],
            'account' => [
                'number' => (int) $account->id, 'state' => $account->state, 'why' => self::word($account->state_why), 'begun' => self::day($account->created_at), 'proven' => self::day($account->proven_at),
                'settings_filled' => array_values(array_intersect(array_column($manifest->told['settings'] ?? [], 'key'), array_keys(array_filter((array) $account->settings, static fn (mixed $one): bool => $one !== null && $one !== '')))),
                'rights' => $secrets->map(static fn (ConnectSecret $one): array => ['what' => $one->key === ConnectSecret::SHORT ? 'short' : $one->key, 'given' => self::day($one->given_at), 'ends' => self::day($one->ends_at), 'is_over' => $one->isOver()])->all(),
                'reaches_beyond' => $account->state_why === 'right_beyond' || $account->state_why === 'right_reaches_further',
            ],
            'health' => ['state' => $health->state, 'why' => self::word($health->why), 'evidence' => array_map(static fn (mixed $one): mixed => $one instanceof CarbonInterface ? $one->toIso8601String() : $one, $health->evidence)],
            'sources' => $sources->map(fn (ConnectSource $one): array => $this->source($one))->all(),
            'changes' => $changes->map(static fn (ConnectChange $one): array => ['what' => $one->what, 'from' => $one->state_before, 'to' => $one->state_after, 'on' => $one->at->toIso8601String()])->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private function source(ConnectSource $source): array
    {
        $aside = ConnectRefused::query()->where('connect_source_id', $source->id)->where('state', 'open')->selectRaw('dataset, why, count(*) as many')->groupBy('dataset', 'why')->orderByDesc('many')->limit(20)->get();
        $drifts = FabricDrift::query()->where('connect_source_id', $source->id)->where('state', '<>', FabricDrift::MENDED)->orderByDesc('id')->limit(30)->get();

        return [
            'number' => (int) $source->id, 'kind' => $source->kind, 'state' => $source->state, 'held_back' => self::word($source->held_back_why),
            'streams' => ConnectStream::query()->where('connect_source_id', $source->id)->orderBy('dataset')->get()->map(static fn (ConnectStream $one): array => [
                'dataset' => $one->dataset, 'is_on' => (bool) $one->is_on, 'state' => $one->state, 'why' => self::word($one->why), 'every_minutes' => $one->every_minutes, 'asked' => $one->asked_at?->toIso8601String(), 'whole' => $one->whole_at?->toIso8601String(), 'next' => $one->next_at?->toIso8601String(),
                'readings' => ConnectRun::query()->where('connect_stream_id', $one->id)->orderByDesc('id')->limit(self::LAST)->get()->map(static fn (ConnectRun $run): array => [
                    'lane' => $run->lane, 'state' => $run->state, 'why' => self::word($run->why), 'by_version' => $run->manifest_version, 'pages' => $run->pages, 'seen' => $run->rows_seen, 'refused' => $run->rows_refused, 'tries' => $run->tries, 'began' => $run->began_at?->toIso8601String(), 'ended' => $run->ended_at?->toIso8601String(),
                ])->all(),
            ])->all(),
            'laid_aside' => $aside->map(static fn (ConnectRefused $one): array => ['dataset' => $one->dataset, 'why' => self::word($one->why), 'count' => (int) $one->getAttribute('many')])->all(),
            // The word itself is the provider's. Only one that looks like a word of a list is told.
            'not_described' => $drifts->map(static fn (FabricDrift $one): array => ['dataset' => $one->dataset, 'kind' => $one->kind, 'field' => $one->field, 'word' => $one->kind === FabricDrift::STATE ? self::word($one->word) : null, 'since' => $one->from_day->toDateString()])->all(),
        ];
    }

    private static function word(?string $said): ?string
    {
        return $said === null ? null : (preg_match(self::A_WORD, $said) === 1 ? $said : 'left_out');
    }

    private static function day(?CarbonInterface $at): ?string
    {
        return $at?->toDateString();
    }
}
