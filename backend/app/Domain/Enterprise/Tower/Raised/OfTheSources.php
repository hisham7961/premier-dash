<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Raised;

use App\Domain\Enterprise\Connecting\ConnectedSystem;
use App\Domain\Enterprise\Contracts\RaisesAlerts;
use App\Domain\Enterprise\Tower\Heard;
use App\Domain\Enterprise\Tower\PutOffHere;
use App\Domain\Enterprise\Tower\Signal;
use App\Domain\Enterprise\Tower\SystemsNow;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Said;
use App\Models\User;

/** The connected systems that somebody has to do something about, as the area of the systems tells them. */
final readonly class OfTheSources implements RaisesAlerts
{
    public const KIND = 'enterprise.account';

    /** An account at Odoo has a number of its own row, which can be that of an account elsewhere. */
    public const ODOO = 'enterprise.odoo_account';

    public function __construct(private SystemsNow $systems) {}

    public function from(): string
    {
        return 'sources';
    }

    public function heard(User $reader, array $companies): Heard
    {
        $off = PutOffHere::of($reader, $companies);

        return new Heard(array_values(array_map(static function (ConnectedSystem $one) use ($off): Signal {
            [$what, $id] = explode('-', $one->key);
            [$kind, $company] = [$what === 'odoo' ? self::ODOO : self::KIND, (int) $one->company->id];
            $severity = $one->state === 'failing' ? Severity::HIGH : Severity::MEDIUM;
            $until = $off->until($company, $kind, (int) $id, $severity);
            $two = static fn (?array $some): Said => Said::of('enterprise_tower.as_told', ['what' => ['en' => (string) ($some['en'] ?? ''), 'ar' => (string) ($some['ar'] ?? '')]]);

            return new Signal(
                'sources', $kind, (int) $id, $company, $severity, $until === null ? Signal::OPEN : Signal::PUT_OFF, ($one->until ?? now())->toDateString(),
                static fn (): array => ['title' => $one->why === null ? Said::of('enterprise_tower.sources.needs', ['name' => $one->name]) : Said::of('enterprise_tower.sources.why', ['name' => $one->name, 'why' => $two($one->why)]), 'says' => $two($one->next)],
                $one->link, [($what === 'odoo' ? 'odoo_account:' : 'account:').$id], ['technology'], due: $one->rightEndsAt?->toDateString(), sure: 'high', asOf: now()->toIso8601String(), until: $until,
            );
        }, array_filter($this->systems->of($companies), static fn (ConnectedSystem $one): bool => $one->needsSomebody() && in_array($one->state, ['failing', 'halted', 'degraded', 'healthy', 'unknown'], true)))));
    }
}
