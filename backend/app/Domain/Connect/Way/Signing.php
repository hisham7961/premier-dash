<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way;

use App\Domain\Connect\Adapters\Known;
use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Asked;
use App\Domain\Connect\Manifest\Blanks;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Place;
use App\Domain\Connect\Reading\Exact;
use App\Models\ConnectAccount;
use App\Models\ConnectSecret;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;
use LogicException;

/**
 * Puts the right to a question, at the last moment and nowhere else: what it hands out goes into the request and is
 * kept by nobody. It runs inside the scope of the company that holds the account.
 *
 * A lasting right is exchanged for a short one here. The row of the lasting one is locked while that happens, so two
 * workers never exchange it twice; whoever waited finds the short one the first has got.
 */
final class Signing
{
    /** A right that ends while the question is on its way is no right. */
    private const SPARE_SECONDS = 90;

    /** How long a short right is taken to last where the provider does not say. */
    private const LASTS = 3_000;

    private const CEILING = 262_144;

    public function __construct(private readonly Line $line, private readonly Destinations $destinations) {}

    /**
     * @param  ?string  $spent  a short right the provider has just refused
     * @return array{headers: array<string, string>, query: array<string, string>, short: ?string}
     */
    public function on(ConnectAccount $account, Manifest $manifest, Asked $asked, Call $call, ?string $spent = null): array
    {
        $auth = $manifest->auth;

        // A file at another place is handed out by its address alone. Nothing of ours goes along.
        if ($asked->isBare || $auth['kind'] === 'none') {
            return ['headers' => [], 'query' => [], 'short' => null];
        }

        $isShort = in_array($auth['kind'], ['refresh', 'client'], true);
        $secrets = self::opened($this->held($account, $manifest));
        $short = $isShort ? $this->short($account, $manifest, $spent) : null;
        $words = self::wordsOf($account, $manifest, $secrets);
        $first = (string) (array_values($secrets)[0] ?? '');
        $name = (string) ($auth['name'] ?? 'Authorization');

        $signed = match ($auth['kind']) {
            'header' => [$name => ((string) ($auth['before'] ?? '')).$first],
            'bearer' => ['Authorization' => 'Bearer '.$first],
            'basic' => ['Authorization' => 'Basic '.base64_encode($first.':'.(string) (array_values($secrets)[1] ?? ''))],
            'query' => ['?'.$name => $first],
            'refresh', 'client' => [(string) ($auth['as']['name'] ?? 'Authorization') => ((string) ($auth['as']['before'] ?? 'Bearer ')).$short],
            'signed' => Known::signer($auth['by'])->headers(new Call($call->of, $call->method, $call->host, $call->path, $call->query, $call->body, $call->ceiling, $asked->bodyAs, $asked->headersOf($call)), $secrets, array_map(strval(...), self::all((array) ($auth['with'] ?? []), $words + array_combine(Signers\Hmac::OVER, array_map(static fn (string $one): string => '{'.$one.'}', Signers\Hmac::OVER)))) + Destinations::settings($account, $manifest)),
            default => throw new Refused(Refused::NOT_ASKED, 'sign_in_unknown'),
        };

        foreach ((array) ($auth['also'] ?? []) as $also => $value) {
            $signed[$also] = (string) self::filled($value, $words);
        }

        $put = ['headers' => [], 'query' => [], 'short' => $short];

        foreach ($signed as $to => $value) {
            if (preg_match('/[\r\n\x00]/', $value) === 1) {
                throw new Refused(Refused::NOT_ASKED, 'secret_unfit');
            }

            str_starts_with((string) $to, '?') ? $put['query'][substr((string) $to, 1)] = $value : $put['headers'][(string) $to] = $value;
        }

        return $put;
    }

    /**
     * Something exchanged for a right: a code from the consent page, or a lasting right for a short one.
     *
     * @param  array<string, mixed>  $ask
     * @param  array<string, scalar|null>  $words
     * @param  array<string, string>  $gives
     * @return array{told: array<string, string>, scopes: list<string>|null, lasts: ?int}
     */
    public function exchange(ConnectAccount $account, Manifest $manifest, array $ask, array $words, array $gives): array
    {
        $as = (string) ($ask['body_as'] ?? 'form');
        $method = strtoupper((string) ($ask['method'] ?? 'POST'));
        $call = new Call('auth', $method, $this->destinations->host($account, $manifest, $ask['host'] ?? null), Blanks::path($ask['path'], Destinations::settings($account, $manifest)), self::all((array) ($ask['query'] ?? []), $words));
        $headers = ['Accept' => 'application/json', ...array_map(strval(...), (array) ($ask['headers'] ?? []))];

        if ($method === 'POST') {
            $headers['Content-Type'] = $as === 'form' ? 'application/x-www-form-urlencoded' : 'application/json';
        }

        if (isset($ask['basic'])) {
            $headers['Authorization'] = 'Basic '.base64_encode(implode(':', array_map(static fn (string $key): string => (string) ($words['secret:'.$key] ?? ''), $ask['basic'])));
        }

        $body = $method === 'POST' ? Written::body(self::all((array) ($ask['body'] ?? []), $words), $as) : null;
        $raw = null;

        try {
            $raw = $this->line->ask($method, Written::address($call), $headers, $body, self::CEILING);
            $got = self::got($manifest, $raw, $gives);
        } catch (Refused $refused) {
            Gate::line($account, $call, $raw, $refused->why, $refused->detail);

            throw $refused;
        }

        Gate::line($account, $call, $raw, 'answered');

        return $got;
    }

    /**
     * @param  array<string, string>  $gives
     * @return array{told: array<string, string>, scopes: list<string>|null, lasts: ?int}
     */
    private static function got(Manifest $manifest, Raw $raw, array $gives): array
    {
        try {
            $told = $raw->body === null ? null : Exact::json($raw->body);
        } catch (JsonException) {
            $told = null;
        }

        $given = array_map(static fn (string $place): mixed => is_array($told) ? Place::read($place)->in($told)[1] : null, $gives);

        if (($gives['token'] ?? null) === Manifest::COOKIES) {
            $given['token'] = self::cookies((string) ($raw->headers['set-cookie'] ?? ''));
        }

        $error = is_array($told) && is_string($told['error'] ?? null) ? $told['error'] : null;

        if ($raw->status < 200 || $raw->status >= 300 || $error !== null || ! array_all(array_diff_key($given, array_flip(['lasts', 'scopes', 'lasting'])), static fn (mixed $one): bool => is_string($one) && $one !== '')) {
            throw new Refused(match (true) {
                in_array($error, ['invalid_grant', 'invalid_client', 'unauthorized_client', 'access_denied', 'invalid_token'], true), $raw->status === 401 => Refused::AUTHORITY_ENDED,
                $raw->status === 403 => Refused::NOT_ALLOWED,
                $raw->status === 429 => Refused::TOO_FAST,
                $raw->status >= 500 => Refused::THEIR_FAULT,
                $raw->status >= 400 => Refused::BAD_QUESTION,
                default => Refused::NOT_AN_ANSWER,
            }, 'exchange', $raw->status);
        }

        $scopes = Rights::told($given['scopes'] ?? null);

        if (Rights::tooWide($manifest, $scopes) !== []) {
            throw new Refused(Refused::NOT_ALLOWED, 'right_too_wide');
        }

        return [
            'told' => array_filter(array_diff_key($given, array_flip(['lasts', 'scopes'])), static fn (mixed $one): bool => is_string($one) && $one !== ''),
            'scopes' => $scopes,
            'lasts' => is_numeric($given['lasts'] ?? null) ? max(0, (int) $given['lasts']) : null,
        ];
    }

    /** The names and values of what an answer sets, without how long and for which path; the line puts several into one text. */
    private static function cookies(string $set): string
    {
        $kept = [];

        foreach (preg_split('/,\s*(?=[^=;,\s]+=)/', $set) ?: [] as $one) {
            [$name, $value] = explode('=', trim(explode(';', $one)[0]), 2) + [1 => ''];

            if (preg_match('/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+$/D', $name) === 1 && preg_match('/^[\x21-\x7e]+$/D', $value) === 1) {
                $kept[$name] = "{$name}={$value}";
            }
        }

        return implode('; ', $kept);
    }

    /**
     * What was typed and given for this account so far, for {@see Consent}: some secrets come first and one at the end.
     *
     * @return array<string, string>
     */
    public function words(ConnectAccount $account, Manifest $manifest): array
    {
        return self::wordsOf($account, $manifest, self::opened($this->kept($account, $manifest)->get()));
    }

    private function short(ConnectAccount $account, Manifest $manifest, ?string $spent): string
    {
        // Inside somebody else's transaction a lasting right that was replaced would be lost with that transaction.
        if (DB::transactionLevel() > (app()->runningUnitTests() ? 1 : 0)) {
            throw new LogicException('A provider is not asked inside a transaction.');
        }

        $kept = self::usable($this->shortOne($account), $spent);

        return $kept ?? DB::transaction(function () use ($account, $manifest, $spent): string {
            $lasting = $this->held($account, $manifest, isLocked: true);
            $kept = self::usable($this->shortOne($account), $spent);

            if ($kept !== null) {
                return $kept;
            }

            $auth = $manifest->auth;
            $words = self::wordsOf($account, $manifest, self::opened($lasting));

            if (isset($auth['assertion'])) {
                $made = $auth['assertion'];
                // A number for this one claim, where the provider takes none twice.
                $words['once'] = (string) Str::uuid();
                $claims = array_map(static fn (mixed $one): mixed => is_string($one) ? self::filled($one, $words) : $one, (array) ($made['claims'] ?? []));
                $head = array_map(static fn (string $one): mixed => self::filled($one, $words), (array) ($made['head'] ?? []));
                $words['assertion'] = Signers\Jwt::make($made['kind'] === 'jwt_es256' ? 'ES256' : 'RS256', $claims, (string) ($words['secret:'.($made['key'] ?? 'private_key')] ?? ''), $head);
            }

            $got = $this->exchange($account, $manifest, $auth['ask'], $words, (array) $auth['gives']);
            ConnectSecret::query()->updateOrCreate(
                ['legal_entity_id' => $account->legal_entity_id, 'connect_account_id' => $account->id, 'key' => ConnectSecret::SHORT, 'ended_at' => null],
                ['sealed' => $got['told']['token'], 'scopes' => $got['scopes'], 'given_at' => now(), 'ends_at' => now()->addSeconds($got['lasts'] ?? self::LASTS)],
            );

            // The one that comes back takes the place of the one that was used, in the same step or not at all.
            $rotates = $auth['rotates'] ?? null;

            if (isset($got['told']['lasting']) && is_string($rotates)) {
                $lasting->firstWhere('key', $rotates)?->update(['sealed' => $got['told']['lasting'], 'given_at' => now()]);
            }

            return $got['told']['token'];
        });
    }

    /** @return list<int> the rows of the lasting right an account holds now. A short one that is got with it is no other right */
    public static function rightOf(ConnectAccount $account): array
    {
        return ConnectSecret::query()->where('connect_account_id', $account->id)->whereNull('ended_at')->where('key', '<>', ConnectSecret::SHORT)->orderBy('id')->pluck('id')->map(intval(...))->all();
    }

    private static function usable(?ConnectSecret $short, ?string $spent): ?string
    {
        return $short === null || $short->sealed === $spent || $short->ends_at === null || $short->ends_at->lessThan(now()->addSeconds(self::SPARE_SECONDS)) ? null : $short->sealed;
    }

    private function shortOne(ConnectAccount $account): ?ConnectSecret
    {
        return ConnectSecret::query()->where('connect_account_id', $account->id)->where('key', ConnectSecret::SHORT)->whereNull('ended_at')->first();
    }

    /** @return Builder<ConnectSecret> */
    private function kept(ConnectAccount $account, Manifest $manifest): Builder
    {
        return ConnectSecret::query()->where('connect_account_id', $account->id)->whereIn('key', $manifest->secrets())->whereNull('ended_at')->orderBy('id');
    }

    /** @return Collection<int, ConnectSecret> in the order the manifest names them */
    private function held(ConnectAccount $account, Manifest $manifest, bool $isLocked = false): Collection
    {
        $names = $manifest->secrets();
        $held = $this->kept($account, $manifest)
            ->when($isLocked, static fn (Builder $query): Builder => $query->lockForUpdate())->get();
        $needed = array_column(array_filter($manifest->auth['secrets'], static fn (array $one): bool => ! ($one['optional'] ?? false)), 'key');

        if (array_diff($needed, $held->pluck('key')->all()) !== []) {
            throw new Refused(Refused::AUTHORITY_ENDED, 'no_right');
        }

        if ($held->contains(static fn (ConnectSecret $one): bool => $one->isOver())) {
            throw new Refused(Refused::AUTHORITY_ENDED, 'right_over');
        }

        return $held->sortBy(static fn (ConnectSecret $one): int => (int) array_search($one->key, $names, true))->values();
    }

    /**
     * @param  Collection<int, ConnectSecret>  $held
     * @return array<string, string> in the order the manifest names them
     */
    private static function opened(Collection $held): array
    {
        return $held->mapWithKeys(static fn (ConnectSecret $one): array => [$one->key => (string) $one->sealed])->all();
    }

    /**
     * @param  array<string, string>  $secrets
     * @return array<string, string>
     */
    private static function wordsOf(ConnectAccount $account, Manifest $manifest, array $secrets): array
    {
        $words = Destinations::settings($account, $manifest);

        foreach ($secrets as $key => $value) {
            $words['secret:'.$key] = $value;
        }

        return $words;
    }

    /** @param  array<string, scalar|null>  $words */
    private static function filled(string $template, array $words): mixed
    {
        return preg_replace_callback('/\{((?:secret:)?[a-z][a-z0-9_]*)\}/', static fn (array $met): string => (string) ($words[$met[1]] ?? throw new Refused(Refused::NOT_ASKED, 'secret_missing')), $template);
    }

    /**
     * @param  array<string, mixed>  $template
     * @param  array<string, scalar|null>  $words
     * @return array<string, mixed>
     */
    private static function all(array $template, array $words): array
    {
        return array_map(static fn (mixed $one): mixed => is_string($one) ? self::filled($one, $words) : $one, $template);
    }
}
