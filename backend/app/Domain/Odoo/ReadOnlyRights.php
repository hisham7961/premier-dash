<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;

/**
 * What the integration user may do in Odoo, model by model, in Odoo's own answer.
 *
 * A key can do whatever its user can, so a key made for a user who may write is a key that could
 * write, whatever this platform sends. Asking reports rights and performs nothing. A user who may do
 * neither is safe and of no use, and is not called read-only.
 *
 * The command line and the page read it here. The page used to say that the check was missing and had
 * no way to make it, so an account set up on the page never got past it.
 */
final readonly class ReadOnlyRights
{
    public const PASSED = 'passed';

    public const MAY_CHANGE = 'may_change';

    public const MAY_NOT_READ = 'may_not_read';

    public const UNANSWERED = 'unanswered';

    /** What else is said of one model. None of the four counts against the account. */
    public const NOT_OFFERED = 'not_offered';

    public const OPEN_TO_ALL = 'open_to_all';

    public const READ_ONLY = 'read_only';

    public const NOT_NEEDED = 'not_needed';

    /**
     * Models every user of Odoo may write, whatever their profile.
     *
     * Odoo lets each internal user keep files of their own, and no profile takes that away. The right
     * is shown and does not decide: a check no user can pass is one nobody reads.
     */
    private const OPEN_TO_EVERY_USER = ['ir.attachment'];

    private const CHANGES = ['write', 'create', 'unlink'];

    /** @param  array<string, array{read: ?bool, write: ?bool, create: ?bool, unlink: ?bool, says: string}>  $models */
    private function __construct(public bool $isDemo, public array $models) {}

    /** Ask about every model this platform knows. Up to eight short requests for each. */
    public static function ask(OdooProvider $provider): self
    {
        $models = [];

        foreach (array_keys(ModelRegistry::all()) as $model) {
            $may = ['read' => $provider->checkAccessRights($model, 'read'), 'write' => null, 'create' => null, 'unlink' => null];

            if ($may['read'] !== null) {
                foreach (self::CHANGES as $change) {
                    $may[$change] = $provider->checkAccessRights($model, $change);
                }
            }

            $models[$model] = [...$may, 'says' => self::says($model, $may)];
        }

        return new self($provider->isDemo(), $models);
    }

    /** @param  array{read: ?bool, write: ?bool, create: ?bool, unlink: ?bool}  $may */
    private static function says(string $model, array $may): string
    {
        $changes = array_intersect_key($may, array_flip(self::CHANGES));

        return match (true) {
            $may['read'] === null => ModelRegistry::mayBeAbsent($model) ? self::NOT_OFFERED : self::UNANSWERED,
            in_array(true, $changes, true) => in_array($model, self::OPEN_TO_EVERY_USER, true) ? self::OPEN_TO_ALL : self::MAY_CHANGE,
            in_array(null, $changes, true) => self::UNANSWERED,
            $may['read'] => self::READ_ONLY,
            ! ModelRegistry::isCopied($model) || ModelRegistry::mayBeLeftOut($model) => self::NOT_NEEDED,
            default => self::MAY_NOT_READ,
        };
    }

    /** The worst thing found, and a pass only where there is none. */
    public function outcome(): string
    {
        foreach ([self::MAY_CHANGE, self::MAY_NOT_READ, self::UNANSWERED] as $says) {
            if ($this->of($says) !== []) {
                return $says;
            }
        }

        return self::PASSED;
    }

    /** @return list<string> the models of which this is said */
    public function of(string $says): array
    {
        return array_keys(array_filter($this->models, static fn (array $model): bool => $model['says'] === $says));
    }

    /** @return list<string> which of the three changes the user may make to this model */
    public function changesTo(string $model): array
    {
        return array_values(array_filter(self::CHANGES, fn (string $change): bool => $this->models[$model][$change] === true));
    }

    /** @return list<string> which of the three changes Odoo would not answer about */
    public function unansweredOn(string $model): array
    {
        return array_values(array_filter(self::CHANGES, fn (string $change): bool => $this->models[$model][$change] === null));
    }

    /** @return list<string> each model the user may change, with what they may do to it */
    public function mayChange(): array
    {
        return array_map(fn (string $model): string => $model.': '.implode(', ', $this->changesTo($model)), $this->of(self::MAY_CHANGE));
    }

    /**
     * Keep the answer on the account.
     *
     * The demo dataset is no server, so its answer is not kept. Where some questions stayed open, a
     * whole answer given before still stands, and what stayed open is noted beside it: a server that
     * was busy has not granted a right.
     */
    public function keepOn(OdooConnection $connection): void
    {
        if ($this->isDemo) {
            return;
        }

        $outcome = $this->outcome();
        $now = CarbonImmutable::now();
        $stands = $outcome === self::UNANSWERED && $connection->verified_at !== null;

        $connection->forceFill([
            'verified_at' => match (true) {
                $stands => $connection->verified_at,
                $outcome === self::PASSED => $now,
                default => null,
            },
            // From here on the account has shown everything that a new one has to show.
            ...($outcome === self::PASSED ? ['carried_over_at' => null] : []),
            'server_capabilities' => [
                'read_only_confirmed' => $stands || $outcome === self::PASSED,
                'outcome' => $outcome,
                'checked_at' => $now->toIso8601String(),
                'models_asked' => count($this->models),
                'models_readable' => count(array_filter($this->models, static fn (array $model): bool => $model['read'] === true)),
                self::MAY_CHANGE => $this->mayChange(),
                self::MAY_NOT_READ => $this->of(self::MAY_NOT_READ),
                self::UNANSWERED => $this->of(self::UNANSWERED),
            ],
        ])->save();
    }
}
