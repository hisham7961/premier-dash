<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifest;
use App\Models\ConnectAccount;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * A right given on the provider's own page. Somebody is sent there with a word that is good once and for ten minutes,
 * and comes back with it to one page of the platform. Only whoever began it, for the same account, can end it, and what
 * reaches further than was asked for is not kept.
 *
 * It keeps nothing itself: what came is handed to the desk of the account.
 */
final readonly class Consent
{
    /** The one page of the platform every provider leads back to. It is typed at the provider once. */
    public const WAY_BACK = '/enterprise/connect/back';

    private const MINUTES = 10;

    public function __construct(private Signing $signing, private Gate $gate) {}

    public static function wayBack(): string
    {
        return rtrim((string) config('app.url'), '/').self::WAY_BACK;
    }

    /** @return string the address of the provider's page for this account and this person */
    public function begin(ConnectAccount $account, Manifest $manifest, User $by): string
    {
        $consent = self::of($manifest);
        $this->gate->mayGetARight($account);
        $words = $this->signing->words($account, $manifest);
        $client = $words['secret:'.$consent['client']] ?? throw new Refused(Refused::AUTHORITY_ENDED, 'no_right');
        // The page that comes back knows from it which account it is about. What it is worth is only the last part.
        $state = "{$account->legal_entity_id}.{$account->id}.".Str::random(48);
        $verifier = Str::random(96);
        Cache::put(self::key($state), Crypt::encryptString(implode('|', [$by->id, $account->id, $account->legal_entity_id, $verifier])), now()->addMinutes(self::MINUTES));

        // What we say comes last, so no constant of a manifest changes where it leads back or what is asked for.
        return $consent['address'].'?'.http_build_query([
            ...array_map(strval(...), (array) ($consent['words'] ?? [])),
            'response_type' => 'code',
            (string) ($consent['client_as'] ?? 'client_id') => $client,
            'redirect_uri' => self::wayBack(),
            'scope' => implode((string) ($consent['between'] ?? ' '), [...$manifest->auth['reads'], ...(array) ($consent['harmless'] ?? [])]),
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param  ?string  $code  null where the person said no at the provider
     * @return array{told: array<string, string>, scopes: list<string>|null, lasts: ?int}
     */
    public function end(ConnectAccount $account, Manifest $manifest, User $by, string $state, ?string $code): array
    {
        $consent = self::of($manifest);
        $this->gate->mayGetARight($account);
        // Taken out before anything is judged: a second try with the same word finds nothing.
        $kept = Cache::pull(self::key($state));

        try {
            [$person, $about, $company, $verifier] = explode('|', is_string($kept) ? Crypt::decryptString($kept) : '|||');
        } catch (DecryptException) {
            [$person, $about, $company, $verifier] = ['', '', '', ''];
        }

        if ($verifier === '' || [$person, $about, $company] !== [(string) $by->id, (string) $account->id, (string) $account->legal_entity_id]) {
            throw new Refused(Refused::NOT_ASKED, 'consent_over');
        }

        if ($code === null || trim($code) === '') {
            throw new Refused(Refused::NOT_ALLOWED, 'consent_refused');
        }

        $got = $this->gate->exchange($account, $manifest, $consent['ask'], ['code' => trim($code), 'back' => self::wayBack(), 'verifier' => $verifier, ...$this->signing->words($account, $manifest)], (array) $consent['gives']);

        if (Rights::beyond($manifest, $got['scopes']) !== []) {
            throw new Refused(Refused::NOT_ALLOWED, 'more_than_asked');
        }

        return $got;
    }

    /** @return array<string, mixed> */
    private static function of(Manifest $manifest): array
    {
        return is_array($manifest->auth['consent'] ?? null) ? $manifest->auth['consent'] : throw new Refused(Refused::NOT_ASKED, 'no_consent');
    }

    private static function key(string $state): string
    {
        return 'connect:consent:'.hash('sha256', $state);
    }
}
