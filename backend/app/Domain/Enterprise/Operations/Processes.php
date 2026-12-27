<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Enterprise\Operations\Cases\Approval;
use App\Domain\Enterprise\Operations\Cases\CloseOfMonth;
use App\Domain\Enterprise\Operations\Cases\EventsTold;
use App\Domain\Enterprise\Operations\Cases\Fulfilment;
use App\Domain\Enterprise\Operations\Cases\ImportToStock;
use App\Domain\Enterprise\Operations\Cases\MakesCases;
use App\Domain\Enterprise\Operations\Cases\OrderInTheBooks;
use App\Domain\Enterprise\Operations\Cases\OrderToCash;
use App\Domain\Enterprise\Operations\Cases\ProcureToPay;
use App\Domain\Enterprise\Operations\Cases\SoftwareDelivery;
use App\Domain\Enterprise\Operations\Cases\SupplierOrders;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseProcess;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;

/**
 * The processes of a company: those its records already show, and those a source tells step by step. One whose records are
 * not there is not named, and nobody has to say which ones there are.
 */
final class Processes
{
    use ForOneRequest;

    /** Before the name a source gave it, so that it is never taken for one of ours. */
    public const TOLD = 'told:';

    /** @var list<class-string<MakesCases>> */
    private const KNOWN = [OrderToCash::class, OrderInTheBooks::class, Fulfilment::class, ProcureToPay::class, SupplierOrders::class, ImportToStock::class, CloseOfMonth::class, SoftwareDelivery::class, Approval::class];

    /** @var array<int, array<string, MakesCases>> */
    private array $found = [];

    /** @var array<int, array<string, EnterpriseProcess>> */
    private array $agreed = [];

    /** @return array<string, MakesCases> by key, the ones money passes through first */
    public function of(LegalEntity $company): array
    {
        if ($this->isAnotherRequest()) {
            [$this->found, $this->agreed] = [[], []];
        }

        return $this->found[(int) $company->id] ??= (function () use ($company): array {
            $known = array_map(static fn (string $one): MakesCases => new $one, self::KNOWN);
            $there = (array) DB::selectOne('select '.implode(', ', array_map(static fn (MakesCases $one): string => $one->isThere($company).' as '.$one->key(), $known)));
            $found = [];

            foreach ($known as $one) {
                $there[$one->key()] && $found[$one->key()] = $one;
            }

            foreach (EventsTold::among((int) $company->id) as $told) {
                $found[self::TOLD.$told] = new EventsTold($told);
            }

            return $found;
        })();
    }

    /** @return array<string, MakesCases> those whose records the reader may see: all where nobody reads and whoever is told is asked there */
    public function openTo(?User $reader, LegalEntity $company): array
    {
        return array_filter($this->of($company), static fn (MakesCases $one): bool => $reader === null || array_all($one->needs(), $reader->hasPermission(...)));
    }

    public function get(LegalEntity $company, string $process): ?MakesCases
    {
        return $this->of($company)[$process] ?? null;
    }

    /** What the company agreed on it, or null while it is only as usual. */
    public function agreed(LegalEntity $company, string $process): ?EnterpriseProcess
    {
        if ($this->isAnotherRequest()) {
            [$this->found, $this->agreed] = [[], []];
        }

        $this->agreed[(int) $company->id] ??= EnterpriseProcess::query()->where('legal_entity_id', $company->id)->where('state', EnterpriseProcess::APPROVED)->get()->keyBy('process')->all();

        return $this->agreed[(int) $company->id][$process] ?? null;
    }

    public function name(LegalEntity $company, string $process): Said
    {
        return self::named($process, $this->agreed($company, $process)?->name);
    }

    public static function named(string $process, ?string $name = null): Said
    {
        return match (true) {
            $name !== null => self::plain($name),
            self::isTold($process) => self::plain(self::words(substr($process, strlen(self::TOLD)))),
            trans()->has('enterprise_ops.processes.'.$process) => Said::of('enterprise_ops.processes.'.$process),
            // One an older request names and this release no longer has.
            default => self::plain(self::words($process)),
        };
    }

    /** What a step is called: ours by our words, one of a source by its own. */
    public static function step(string $process, string $step): Said
    {
        return match (true) {
            preg_match('/^\+\d+$/D', $step) === 1 => Said::of('enterprise_ops.more_steps', ['n' => (int) $step]),
            ! self::isTold($process) && Lang::has('enterprise_ops.steps.'.$step) => Said::of('enterprise_ops.steps.'.$step),
            default => self::plain(self::words($step)),
        };
    }

    public static function isTold(string $process): bool
    {
        return str_starts_with($process, self::TOLD);
    }

    private static function plain(string $words): Said
    {
        return Said::of('enterprise_ops.as_told', ['what' => $words]);
    }

    private static function words(string $code): string
    {
        return trim(str_replace(['_', '-'], ' ', $code));
    }
}
