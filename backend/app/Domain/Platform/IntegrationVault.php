<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Domain\Access\AuditLogger;
use App\Models\PlatformIntegration;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of {@see PlatformIntegration} — V4-OPS.
 *
 * Every rule about these rows lives here rather than in a controller, because there will be more
 * than one caller (the settings screen, the handset, a verification job) and a rule enforced in one
 * caller is a rule the second caller does not have.
 *
 * ## What it refuses, and why each refusal exists
 *
 * **A public field the provider did not declare.** A form posting an extra key may be posting a
 * secret into the half that is NOT encrypted — a client secret pasted into the box above the one it
 * belonged in looks exactly like a typo, and lands in a column nothing protects. Refused by name.
 *
 * **Enabling a row that is not configured.** An enabled Sentry row with an empty DSN sends every
 * report into nothing while the screen says monitoring is on. The owner has been shown one
 * connection that reported itself healthy while every dataset under it failed; this is the same
 * failure a layer up.
 *
 * **Enabling without a person.** Turning on an outbound data flow from a finance platform is a
 * governance act, and §22's rule is that those are recorded with who and when. A row that cannot
 * say who turned it on is one whose data flow nobody owns.
 *
 * ## What it never does
 *
 * Read a secret back. There is no method here that returns one, and there is no need for one: the
 * screen shows the last four characters so the owner can tell which key is stored, and the clients
 * that use a secret decrypt it themselves at the point of use.
 */
final class IntegrationVault
{
    /** The audit actions this service records. */
    public const CONFIGURED = 'platform_integration.configured';

    public const SECRET_ROTATED = 'platform_integration.secret_rotated';

    public const ENABLED = 'platform_integration.enabled';

    public const DISABLED = 'platform_integration.disabled';

    public const PRIVACY_CHANGED = 'platform_integration.privacy_changed';

    public const VERIFIED = 'platform_integration.verified';

    public const VERIFICATION_FAILED = 'platform_integration.verification_failed';

    public const ACTIONS = [
        self::CONFIGURED,
        self::SECRET_ROTATED,
        self::ENABLED,
        self::DISABLED,
        self::PRIVACY_CHANGED,
        self::VERIFIED,
        self::VERIFICATION_FAILED,
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Save a provider's configuration.
     *
     * @param  array<string, mixed>  $publicConfig
     * @return array{0: PlatformIntegration|null, 1: list<string>}
     */
    public function save(
        string $provider,
        array $publicConfig,
        ?string $secret,
        User $by,
    ): array {
        $problems = $this->problemsWith($provider, $publicConfig);

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($provider, $publicConfig, $secret, $by): array {
            $row = PlatformIntegration::forProvider($provider);
            $wasConfigured = $row->exists;

            /*
             * Only the declared fields, trimmed, and an empty one dropped rather than stored as an
             * empty string — `publicValue()` treats blank as missing, so storing "" would make
             * `isConfigured()` and the form disagree about whether a field was filled in.
             */
            $clean = [];

            foreach (IntegrationProvider::publicFieldsOf($provider) as $field) {
                $value = $publicConfig[$field] ?? null;

                if (is_string($value) && trim($value) !== '') {
                    $clean[$field] = trim($value);
                }
            }

            $row->public_config = $clean;

            if ($row->privacy_policy === null || $row->privacy_policy === []) {
                // The declared defaults, written once, so the owner's screen shows what is actually
                // in force rather than an empty object it has to interpret.
                $row->privacy_policy = IntegrationProvider::privacyDefaultsOf($provider);
            }

            $rotated = false;

            if (is_string($secret) && trim($secret) !== '') {
                $row->putSecret(trim($secret), $by);
                $rotated = true;
            }

            /*
             * A configuration change un-verifies the row even when the secret did not change: a new
             * DSN or a new redirect URI is a new endpoint, and the old round trip proved nothing
             * about it.
             */
            $row->verified_at = null;
            $row->save();

            $this->audit->log(
                $wasConfigured ? self::SECRET_ROTATED : self::CONFIGURED,
                $row,

                // The field NAMES, never their values — a `public_config` in an audit row is a
                // client id and a redirect in a table built to be read.
                ['provider' => $provider, 'fields' => array_keys($clean), 'secret_rotated' => $rotated],
                [],
                $by,
            );

            /*
             * The per-request cache of the monitoring row is cleared here, so the owner's change
             * takes effect on this request rather than the next. Otherwise a save followed by a
             * read in the same request would answer with the configuration from before the save,
             * and the screen would show the owner their change being ignored.
             */
            PlatformIntegration::forgetCachedSentry();

            return [$row, []];
        });
    }

    /**
     * Turn a provider on.
     *
     * @return array{0: PlatformIntegration|null, 1: list<string>}
     */
    public function enable(string $provider, User $by): array
    {
        $row = PlatformIntegration::forProvider($provider);

        if (! $row->exists) {
            return [null, ['nothing_configured']];
        }

        if (! $row->isConfigured()) {
            /*
             * Named fields, so the owner is told what is missing rather than that something is. An
             * enabled row with an empty DSN sends every report into nothing while the screen says
             * monitoring is on.
             */
            $missing = [];

            foreach (IntegrationProvider::requiredPublicFieldsOf($provider) as $field) {
                if ($row->publicValue($field) === null) {
                    $missing[] = 'missing:'.$field;
                }
            }

            if (IntegrationProvider::secretIsRequiredFor($provider) && ! $row->hasSecret()) {
                $missing[] = 'missing:'.(IntegrationProvider::secretFieldOf($provider) ?? 'secret');
            }

            return [null, $missing === [] ? ['not_configured'] : $missing];
        }

        if ($row->is_enabled === true) {
            return [$row, []];
        }

        $row->is_enabled = true;
        $row->enabled_at = CarbonImmutable::now();
        $row->enabled_by = $by->id;
        $row->save();

        $this->audit->log(self::ENABLED, $row, ['provider' => $provider], [], $by);
        PlatformIntegration::forgetCachedSentry();

        return [$row, []];
    }

    /**
     * Turn a provider off.
     *
     * The key STAYS. Turning monitoring off is not the same as throwing away the DSN, and an owner
     * who had to paste it again every time they paused reporting would stop pausing it.
     */
    /** @return array{0: PlatformIntegration|null, 1: list<string>} */
    public function disable(string $provider, User $by): array
    {
        $row = PlatformIntegration::forProvider($provider);

        if (! $row->exists) {
            return [null, ['nothing_configured']];
        }

        if ($row->is_enabled === false) {
            return [$row, []];
        }

        $row->is_enabled = false;

        /*
         * `enabled_at` and `enabled_by` are cleared with it, because the CHECK ties them to the
         * flag — the history of who turned it on lives in the audit trail, which is where a history
         * belongs; a column holding the last person to enable a thing that is now off reads as the
         * person responsible for its current state.
         */
        $row->enabled_at = null;
        $row->enabled_by = null;
        $row->save();

        $this->audit->log(self::DISABLED, $row, ['provider' => $provider], [], $by);
        PlatformIntegration::forgetCachedSentry();

        return [$row, []];
    }

    /**
     * Change what a provider is allowed to be sent.
     *
     * Only the keys the provider declared, for the same reason as the public config: a policy key
     * nothing reads is a switch in the UI that does nothing, and the owner cannot tell it apart
     * from one that works.
     *
     * @param  array<string, mixed>  $policy
     * @return array{0: PlatformIntegration|null, 1: list<string>}
     */
    public function setPrivacy(string $provider, array $policy, User $by): array
    {
        $row = PlatformIntegration::forProvider($provider);

        if (! $row->exists) {
            return [null, ['nothing_configured']];
        }

        $declared = IntegrationProvider::privacyDefaultsOf($provider);
        $unknown = array_diff(array_keys($policy), array_keys($declared));

        if ($unknown !== []) {
            return [null, array_map(static fn (string $k): string => 'unknown_policy:'.$k, array_values($unknown))];
        }

        $next = $declared;

        foreach ($policy as $key => $value) {
            $next[$key] = (bool) $value;
        }

        $before = $row->privacy_policy;
        $row->privacy_policy = $next;
        $row->save();
        PlatformIntegration::forgetCachedSentry();

        /*
         * What CHANGED, by name and by value. A privacy policy is the one audit payload where the
         * values matter and are safe: they are booleans about categories, never the data itself.
         */
        $changed = [];

        foreach ($next as $key => $value) {
            $was = is_array($before) ? ($before[$key] ?? $declared[$key] ?? false) : ($declared[$key] ?? false);

            if ((bool) $was !== $value) {
                $changed[$key] = ['from' => (bool) $was, 'to' => $value];
            }
        }

        if ($changed !== []) {
            $this->audit->log(self::PRIVACY_CHANGED, $row, [
                'provider' => $provider,
                'changed' => $changed,
            ], [], $by);
        }

        return [$row, []];
    }

    /**
     * Record the result of a real round trip to the provider.
     *
     * Called only by the verifier, never by a form. `verified_at` means an authenticated request
     * reached the provider and came back as expected — a key typed with a trailing space looks
     * perfect in the form and fails here, which is the whole point of having a third state.
     */
    public function recordCheck(
        string $provider,
        bool $succeeded,
        ?string $errorCode,
        ?string $errorDetail,
        ?User $by = null,
    ): ?PlatformIntegration {
        $row = PlatformIntegration::forProvider($provider);

        if (! $row->exists) {
            return null;
        }

        $now = CarbonImmutable::now();
        $row->last_checked_at = $now;

        if ($succeeded) {
            $row->verified_at = $now;
            $row->last_error_code = null;
            $row->last_error_detail = null;
        } else {
            /*
             * A failed check does NOT clear an earlier success. A provider that is briefly
             * unreachable has not become misconfigured, and blanking `verified_at` on a timeout
             * would tell the owner to re-enter a key that is perfectly good.
             */
            $row->last_error_code = $errorCode;
            $row->last_error_detail = $errorDetail;
        }

        $row->save();

        $this->audit->log(
            $succeeded ? self::VERIFIED : self::VERIFICATION_FAILED,
            $row,
            ['provider' => $provider, 'error_code' => $errorCode],
            [],
            $by,
        );

        return $row;
    }

    /**
     * What is wrong with a save, by name.
     *
     * @param  array<string, mixed>  $publicConfig
     * @return list<string>
     */
    private function problemsWith(string $provider, array $publicConfig): array
    {
        if (! IntegrationProvider::known($provider)) {
            return ['unknown_provider'];
        }

        $declared = IntegrationProvider::publicFieldsOf($provider);
        $problems = [];

        /*
         * A field the provider did not declare. This is the refusal that matters most: a client
         * secret pasted into the box above the one it belonged in looks exactly like a typo and
         * lands in a column nothing protects.
         */
        foreach (array_diff(array_keys($publicConfig), $declared) as $extra) {
            $problems[] = 'unknown_field:'.$extra;
        }

        foreach (IntegrationProvider::requiredPublicFieldsOf($provider) as $field) {
            $value = $publicConfig[$field] ?? null;

            if (! is_string($value) || trim($value) === '') {
                $problems[] = 'missing:'.$field;
            }
        }

        return $problems;
    }
}
