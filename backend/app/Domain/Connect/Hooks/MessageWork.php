<?php

declare(strict_types=1);

namespace App\Domain\Connect\Hooks;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\ReadsASource;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Life\NotSo;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\Messages;
use App\Domain\Connect\Reading\RowOfAMessage;
use App\Domain\Connect\Runs\EndOfARight;
use App\Domain\Connect\Runs\Its;
use App\Domain\Connect\Runs\Refusals;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\TakesFactsIn;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Events\Pause;
use App\Domain\Fabric\Events\Thread;
use App\Domain\Fabric\Intake\Intake;
use App\Jobs\Enterprise\WorkOffMessages;
use App\Models\ConnectAccount;
use App\Models\ConnectDelivery;
use App\Models\ConnectHook;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * What is done about a message once it is inside: the row it points at is read again at the source, with our own right and
 * by the question of the manifest, or, where the connector says that a message is the whole row, taken in from it. Either
 * way it goes through the one intake, so that a message, a reading and a replay of one change are one fact.
 *
 * Whether anything may be read is asked before and once more while it is written down, because a source can be taken
 * away between the two.
 */
final readonly class MessageWork
{
    private const HELD_SECONDS = 300;

    /** A provider may tell of a row a moment before it can be read. */
    private const LOOKS_FOR_IT = 3;

    public function __construct(
        private LegalEntityContext $entities,
        private ReadsASource $reader,
        private RowOfAMessage $rows,
        private TakesFactsIn $facts,
        private Manifests $manifests,
        private Its $its,
        private Refusals $refusals,
        private EndOfARight $rights,
        private Thread $thread,
        private AuditLogger $audit,
    ) {}

    /** @return bool whether more is due in this company */
    public function slice(int $company): bool
    {
        return $this->entities->runOnly($company, function (): bool {
            $until = hrtime(true) + (int) config('premier.hub.slice_seconds') * 1_000_000_000;

            for ($nth = 0; $nth < (int) config('premier.hub.slice'); $nth++) {
                $delivery = $this->claim();

                if ($delivery === null) {
                    return false;
                }

                $this->take($delivery);

                if (hrtime(true) >= $until) {
                    break;
                }
            }

            return self::due()->exists();
        });
    }

    /** Somebody lets one that was set aside be worked off once more, and says why. */
    public function again(ConnectDelivery $delivery, string $why, User $by): ConnectDelivery
    {
        return $this->entities->runOnly((int) $delivery->legal_entity_id, function () use ($delivery, $why, $by): ConnectDelivery {
            $now = DB::transaction(function () use ($delivery, $why, $by): ConnectDelivery {
                $now = ConnectDelivery::query()->lockForUpdate()->findOrFail($delivery->id);
                $now->state === ConnectDelivery::SET_ASIDE || throw NotSo::because('message_is_not_set_aside');
                $now->key !== null || throw NotSo::because('message_names_nothing');
                $now->update(['state' => ConnectDelivery::WAITING, 'why' => null, 'detail' => null, 'tries' => 0, 'due_at' => now(), 'worked_at' => null, 'again_by' => $by->id, 'again_at' => now(), 'again_why' => $why]);
                $this->audit->log('enterprise.hub.message_again', $now, context: ['legal_entity_id' => (int) $now->legal_entity_id, 'source' => (int) $now->connect_source_id, 'dataset' => $now->dataset], actor: $by);

                return $now;
            });
            WorkOffMessages::dispatch((int) $now->legal_entity_id);

            return $now;
        });
    }

    /** @return Builder<ConnectDelivery> */
    private static function due(): Builder
    {
        return ConnectDelivery::query()->where('due_at', '<=', CarbonImmutable::now()->format('Y-m-d H:i:s.uP'))->whereIn('state', [ConnectDelivery::WAITING, ConnectDelivery::HELD_BACK, ConnectDelivery::WORKING]);
    }

    private function claim(): ?ConnectDelivery
    {
        return DB::transaction(static function (): ?ConnectDelivery {
            $one = self::due()->orderBy('due_at')->orderBy('id')->lock('for update skip locked')->first();

            if ($one === null) {
                return null;
            }

            $until = CarbonImmutable::now()->addSeconds((int) config('premier.hub.lease_seconds'));
            $one->update(['tries' => $one->tries + ($one->state === ConnectDelivery::WORKING ? 1 : 0), 'state' => ConnectDelivery::WORKING, 'lease' => (string) Str::uuid(), 'lease_until' => $until, 'due_at' => $until]);

            // Whatever else waits for the same row is answered by reading it once, now that all of them are here.
            if ($one->getRawOriginal('sealed') === null) {
                $same = ConnectDelivery::query()->where('connect_source_id', $one->connect_source_id)->where('dataset', $one->dataset)->where('key', $one->key)
                    ->where('state', ConnectDelivery::WAITING)->whereNull('sealed')->orderBy('id')->limit(500)->lock('for update skip locked')->pluck('id');
                $same->isEmpty() || ConnectDelivery::query()->whereKey($same)->update(['state' => ConnectDelivery::WORKING, 'lease' => $one->lease, 'lease_until' => $until, 'due_at' => $until]);
            }

            return $one;
        });
    }

    private function take(ConnectDelivery $one): void
    {
        $source = ConnectSource::query()->findOrFail($one->connect_source_id);
        $account = $this->its->account($source);
        $whyNot = $this->whyNot($one, $source, $account);

        if ($whyNot !== null) {
            $this->end($one, $whyNot);

            return;
        }

        if (Pause::isEnough($one->tries)) {
            $this->end($one, ['state' => ConnectDelivery::SET_ASIDE, 'why' => 'the_worker_stopped']);

            return;
        }

        try {
            $page = $one->getRawOriginal('sealed') === null ? $this->readAgain($source, $one) : $this->rows->of($source, $account, (string) $one->dataset, $this->placeOf($account, $one), (string) $one->sealed);
            $this->thread->during($one->correlation, fn () => $this->takeIn($one, $source, $account, $page));
        } catch (Refused $refused) {
            $this->wentWrong($one, $account, $refused);
        } catch (Throwable $e) {
            report($e);
            $this->tryAgain($one, 'it_failed', class_basename($e));
        }
    }

    /** @return array<string, mixed>|null how it ends without anything being asked, or null where it may go on */
    private function whyNot(ConnectDelivery $one, ConnectSource $source, ConnectAccount $account): ?array
    {
        $why = $this->its->whyNot($source, $account);

        if ($why === 'source_of_no_company' || $account->isOver()) {
            return ['state' => ConnectDelivery::DROPPED, 'why' => 'source_taken_away'];
        }

        if (ConnectHook::query()->whereKey($one->connect_hook_id)->where('state', ConnectHook::CLOSED)->exists()) {
            return ['state' => ConnectDelivery::DROPPED, 'why' => 'door_is_closed'];
        }

        if ($why !== null) {
            // The reading by rhythm finds the same once it may go on, so nothing is lost with one that waited for weeks.
            return $one->received_at->lessThan(now()->subDays((int) config('premier.hub.keep_words_days')))
                ? ['state' => ConnectDelivery::DROPPED, 'why' => 'waited_too_long'] : ['state' => ConnectDelivery::HELD_BACK, 'why' => $why, 'due_at' => now()->addSeconds(self::HELD_SECONDS + random_int(0, 60))];
        }

        return ConnectStream::query()->where('connect_source_id', $source->id)->where('dataset', $one->dataset)->where('is_on', true)->exists() ? null : ['state' => ConnectDelivery::NOT_FOR_US, 'why' => 'turned_off'];
    }

    private function readAgain(ConnectSource $source, ConnectDelivery $one): Page
    {
        foreach ($this->reader->pages($source, (string) $one->dataset, new Wanted(Taking::MESSAGE, key: (string) $one->key)) as $page) {
            // Whoever answers with another row than the one that was asked for is not believed.
            $its = array_filter($page->rows, static fn (Row $row): bool => $row->key === $one->key);

            return count($its) === count($page->rows) ? $page : throw new Refused(Refused::NOT_AN_ANSWER, 'another_row');
        }

        return new Page([], [], null, true);
    }

    private function placeOf(ConnectAccount $account, ConnectDelivery $one): string
    {
        $means = Messages::of($this->manifests->of($account))->means[$one->kind] ?? null;

        return $means !== null && $means['dataset'] === $one->dataset ? $means['row'] : throw new Refused(Refused::NOT_ASKED, 'message_reads_otherwise');
    }

    private function takeIn(ConnectDelivery $one, ConnectSource $source, ConnectAccount $account, Page $page): void
    {
        DB::transaction(function () use ($one, $source, $account, $page): void {
            $held = ConnectDelivery::query()->where('lease', $one->lease)->lockForUpdate()->pluck('id');

            if (! $held->contains($one->id)) {
                return;
            }

            // Held in place, so that nobody gives the source away between this look and what is written.
            $source = ConnectSource::query()->sharedLock()->findOrFail($source->id);
            $whyNot = $this->whyNot($one, $source, $this->its->account($source));

            if ($whyNot !== null) {
                $this->end($one, $whyNot);

                return;
            }

            $taken = $this->facts->take($source->asScope($account->provider), (string) $one->dataset, $page->rows, new Taking(Taking::MESSAGE, $account->provider, (int) $account->manifest_version));
            $refused = array_map(static fn (array $row): array => [...$row, 'key' => $row['key'] === null ? null : Intake::keyOf($row['key'])], [...$page->refused, ...$taken->refused]);
            // Laid aside where every row is that could not be taken in. It belongs to no reading.
            $nobodys = new ConnectRun(['legal_entity_id' => (int) $source->legal_entity_id, 'connect_source_id' => (int) $source->id, 'connect_account_id' => (int) $account->id]);
            $refused === [] ? $this->refusals->cameIn($nobodys, (string) $one->dataset, array_map(static fn (Row $row): string => $row->key, $page->rows)) : $this->refusals->keep($nobodys, (string) $one->dataset, $refused);
            $this->end($one, ['state' => ConnectDelivery::DONE, 'why' => null, 'detail' => null, 'came' => array_filter([
                'fresh' => $taken->fresh, 'changed' => $taken->changed, 'same' => $taken->same, 'older' => $taken->older, 'gone' => $taken->gone, 'refused' => count($refused), 'left_out' => $page->rows === [] && $refused === [] ? 1 : 0,
            ])]);
        });
    }

    private function wentWrong(ConnectDelivery $one, ConnectAccount $account, Refused $refused): void
    {
        // An ended right is said of the whole account at once: until somebody gave a new one nothing is asked for this or any other message.
        $refused = $this->rights->heard($account, $refused);
        $detail = $refused->detail === null ? null : Refusals::code($refused->detail);

        if ($refused->why === Refused::GONE) {
            // Whether it is really gone there says the reading that compares everything, and not one answer to one question.
            $one->tries + 1 < self::LOOKS_FOR_IT ? $this->tryAgain($one, $refused->why, $detail) : $this->end($one, ['state' => ConnectDelivery::DONE, 'why' => 'not_there', 'came' => ['not_there' => 1]]);
        } elseif ($refused->why === Refused::TOO_FAST) {
            // Told to wait is no failure, and it is not asked in vain meanwhile.
            $this->end($one, ['state' => ConnectDelivery::HELD_BACK, 'why' => $refused->why, 'detail' => $detail, 'due_at' => now()->addSeconds(Pause::after(1, (int) $refused->againAfter))]);
        } elseif ($refused->why === Refused::AUTHORITY_ENDED) {
            $this->end($one, ['state' => ConnectDelivery::HELD_BACK, 'why' => $refused->why, 'due_at' => now()->addSeconds(Pause::after(4))]);
        } elseif ($refused->mayPass() || Refused::mayBeAStumble($refused->why, $refused->detail)) {
            $this->tryAgain($one, $refused->why, $detail);
        } elseif ($refused->why === Refused::NOT_ASKED && $this->whyNot($one, ConnectSource::query()->findOrFail($one->connect_source_id), $this->its->account(ConnectSource::query()->findOrFail($one->connect_source_id))) !== null) {
            // Something was stopped while it was asked. What that means for this one is worked out when it comes again.
            $this->end($one, ['state' => ConnectDelivery::HELD_BACK, 'why' => $detail ?? $refused->why, 'due_at' => now()]);
        } else {
            $this->end($one, ['state' => ConnectDelivery::SET_ASIDE, 'why' => $refused->why, 'detail' => $detail]);
        }
    }

    private function tryAgain(ConnectDelivery $one, string $why, ?string $detail): void
    {
        $tries = $one->tries + 1;
        $this->end($one, ['tries' => $tries, 'why' => $why, 'detail' => $detail === null ? null : mb_substr($detail, 0, 64)]
            + (Pause::isEnough($tries) ? ['state' => ConnectDelivery::SET_ASIDE] : ['state' => ConnectDelivery::WAITING, 'due_at' => now()->addSeconds(Pause::after($tries))]));
    }

    /**
     * For it and for all that were taken with it, and only while the lease is held.
     *
     * @param  array<string, mixed>  $how
     */
    private function end(ConnectDelivery $one, array $how): void
    {
        $isLive = in_array($how['state'], ConnectDelivery::LIVE, true);
        $keepsItsWords = $isLive || $how['state'] === ConnectDelivery::SET_ASIDE;
        ConnectDelivery::query()->where('lease', $one->lease)->update([
            ...$how, ...(isset($how['came']) ? ['came' => json_encode((object) $how['came'], JSON_THROW_ON_ERROR)] : []), ...($keepsItsWords ? [] : ['sealed' => null]),
            'lease' => null, 'lease_until' => null, 'worked_at' => $isLive ? null : now(),
        ]);
    }
}
