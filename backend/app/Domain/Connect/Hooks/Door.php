<?php

declare(strict_types=1);

namespace App\Domain\Connect\Hooks;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Connect\Life\HookDesk;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\Messages;
use App\Domain\Fabric\Intake\Intake;
use App\Jobs\Enterprise\WorkOffMessages;
use App\Models\ConnectAccount;
use App\Models\ConnectDelivery;
use App\Models\ConnectHook;
use App\Models\ConnectHookRefusal;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Where a provider knocks. Whoever stands outside learns one thing: it came in, or there is nothing here. A door that is
 * not there, one that is shut, a wrong signature and an old message are the same answer after the same work.
 *
 * Whose a message is, the door says and never the message. Inside, it is only put away; what it means is worked out
 * later and by somebody else.
 */
final readonly class Door
{
    /** What a day of messages of kinds nobody described is called. */
    private const OTHER = 'other';

    public function __construct(private LegalEntityContext $entities, private Manifests $manifests, private SaysWhetherToRead $switch) {}

    /**
     * @param  array<string, string>  $headers  by name in small letters
     * @return bool whether it was let in, now or before
     */
    public function knock(#[\SensitiveParameter] string $door, array $headers, string $body): bool
    {
        $digest = HookDesk::digest($door);
        $hook = $this->entities->runUnscoped(static fn (): ?ConnectHook => ConnectHook::query()->where('door', $digest)->first());

        if ($hook === null) {
            Signature::judgeNothing($body);

            return false;
        }

        return $this->entities->runOnly((int) $hook->legal_entity_id, function () use ($hook, $headers, $body): bool {
            $told = $this->whatItSends($hook);

            if ($told === null) {
                Signature::judgeNothing($body);

                return false;
            }

            $now = CarbonImmutable::now();
            $secrets = array_values(array_filter([$hook->sealed, $hook->before_until?->isFuture() === true ? $hook->sealed_before : null], is_string(...)));
            $judged = Signature::judge($told, $headers, $body, $secrets, $now);
            $said = $judged->why === null ? Told::read($body, $headers) : null;
            $why = $judged->why ?? ($said === null ? ConnectHookRefusal::NOT_READABLE : null);

            if ($why !== null || $said === null) {
                $this->turnedAway($hook, (string) $why, $judged->offBy, $now);

                return false;
            }

            if ($this->putAway($hook, $told, $said, $body, $judged->saidAt, $now)) {
                WorkOffMessages::dispatch((int) $hook->legal_entity_id);
            }

            return true;
        });
    }

    /** What the connector says of its messages, or null where nothing is taken at this door now. */
    private function whatItSends(ConnectHook $hook): ?Messages
    {
        $source = ConnectSource::query()->find($hook->connect_source_id);

        if ($hook->state !== ConnectHook::OPEN || $source === null || $source->state !== ConnectSource::GIVEN || $this->switch->whyNot((int) $hook->legal_entity_id) === 'off') {
            return null;
        }

        $account = $this->entities->runOnly((int) $source->held_by, static fn (): ?ConnectAccount => ConnectAccount::query()->find($hook->connect_account_id));

        if ($account === null || $account->isOver()) {
            return null;
        }

        try {
            // Sealed with a key this installation no longer has, a secret proves nothing.
            [$hook->sealed, $hook->sealed_before];

            return Messages::of($this->manifests->of($account), (array) $account->settings);
        } catch (Refused|DecryptException) {
            return null;
        }
    }

    /** One line for each reason and day, however often somebody tries. */
    private function turnedAway(ConnectHook $hook, string $why, ?int $offBy, CarbonImmutable $now): void
    {
        DB::insert(
            'insert into connect_hook_refusals as kept (legal_entity_id, connect_hook_id, on_day, why, times, off_by, first_at, last_at) values (?, ?, ?, ?, 1, ?, ?, ?)
                on conflict (connect_hook_id, on_day, why) do update set times = kept.times + 1, off_by = excluded.off_by, last_at = excluded.last_at',
            [$hook->legal_entity_id, $hook->id, $now->utc()->toDateString(), $why, $offBy, self::told($now), self::told($now)],
        );
    }

    private static function told(CarbonImmutable $at): string
    {
        return $at->utc()->format('Y-m-d H:i:s.uP');
    }

    /** @return bool whether there is work in it */
    private function putAway(ConnectHook $hook, Messages $told, Told $said, string $body, ?CarbonImmutable $saidAt, CarbonImmutable $now): bool
    {
        $number = $said->word($told->once);
        $digest = hash('sha256', $body);
        $kind = $said->word($told->of) ?? self::OTHER;
        $means = $told->means[$kind] ?? null;
        $kind = $means !== null || preg_match('/^[\w.\/:-]{1,120}$/D', $kind) === 1 ? mb_substr($kind, 0, 120) : self::OTHER;
        $key = $means === null ? null : Intake::keyOf($said->word($means['key']) ?? '');
        // One number that stands over two things is the number of neither alone. Without a number of its own the words are
        // the number, for as long as the same words are looked at once.
        $sameFor = (int) config('premier.hub.same_words_seconds');
        $once = hash('sha256', implode("\n", $number === null ? ['words', $digest, $kind, $saidAt?->getTimestamp() ?? intdiv($now->getTimestamp(), $sameFor)] : ['number', $number, $kind, $key]));
        $whyNot = match (true) {
            $means === null => 'kind_not_read',
            $told->source !== null && $said->word($told->source) !== ($told->host ?? ConnectSource::query()->whereKey($hook->connect_source_id)->value('key')) => 'of_another_source',
            $key === null => 'key_missing',
            default => null,
        };
        $isForUs = $whyNot === null;
        // Read again at the source it needs no more than its number, so nothing else of it is kept.
        $sealed = $isForUs && $told->takes ? Crypt::encryptString($body) : null;

        $isNew = DB::transaction(function () use ($hook, $body, $saidAt, $now, $digest, $once, $kind, $isForUs, $whyNot, $sealed, $means, $key, $sameFor): bool {
            // The number is not signed everywhere. Under a new one the same words are only done again after a while, and
            // not at all while they still wait to be done.
            $same = $isForUs ? ConnectDelivery::query()->where('connect_hook_id', $hook->id)->where('digest', $digest)->where('kind', $kind)->where('once', '<>', $once)
                ->where('received_at', '>', $now->subSeconds($sameFor))->orderByDesc('received_at')->orderByDesc('id')->first(['id', 'state']) : null;

            if ($same !== null && $same->state === ConnectDelivery::WAITING) {
                ConnectDelivery::query()->whereKey($same->id)->increment('times');

                return false;
            }

            $kept = DB::selectOne(
                'insert into connect_deliveries as kept (legal_entity_id, connect_hook_id, connect_source_id, once, digest, kind, correlation, sealed, bytes, said_at, received_at, state, why, due_at, worked_at, dataset, key)
                    values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) on conflict (connect_hook_id, once) do update set times = kept.times + 1 returning (xmax = 0) as is_new',
                [
                    $hook->legal_entity_id, $hook->id, $hook->connect_source_id, $once, $digest, $kind, (string) Str::uuid(), $sealed, strlen($body), $saidAt === null ? null : self::told($saidAt), self::told($now),
                    $isForUs ? ConnectDelivery::WAITING : ConnectDelivery::NOT_FOR_US, $whyNot, self::told($same === null ? $now : $now->addSeconds($sameFor)), $isForUs ? null : self::told($now),
                    $means['dataset'] ?? null, $key,
                ],
            );

            return (bool) $kept->is_new;
        });

        return $isNew && $isForUs;
    }
}
