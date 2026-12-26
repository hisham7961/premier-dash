<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Connect\Files\FileSources;
use App\Domain\Connect\Files\Imports;
use App\Domain\Connect\Files\Shapes\Shape;
use App\Domain\Connect\Files\Takes;
use App\Models\ConnectImport;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;

/** Statements and tables of invented banks and suppliers, brought to invented sources. */
trait FilesWorld
{
    use EnterpriseWorld;

    private function fileSource(LegalEntity $company, string $kind = 'bank_account', string $name = 'Invented account', ?string $currency = 'KWD', string $zone = 'Asia/Kuwait'): ConnectSource
    {
        return $this->inCompany($company, $this->owner, fn (): ConnectSource => app(FileSources::class)->open($company, $this->owner, $kind, $name, $currency, $zone));
    }

    /** @param  array<string, mixed>  $told */
    private function bring(ConnectSource $source, string $name, string $contents, array $told = []): ConnectImport
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'brought');
        file_put_contents($path, $contents);

        try {
            return $this->carried($source, fn (): ConnectImport => app(Imports::class)->bring($source, $this->owner, [
                'name' => $name, 'extension' => mb_strtolower(pathinfo($name, PATHINFO_EXTENSION)), 'bytes' => strlen($contents), 'sha256' => hash('sha256', $contents), 'path' => $path,
            ], $told));
        } finally {
            unlink($path);
        }
    }

    /** @param  array<string, mixed>  $change  @param  array<string, mixed>  $told  what the columns mean, as they were proposed and with what is said otherwise */
    private function readAsProposed(ConnectSource $source, ConnectImport $import, array $change = [], array $told = [], string $name = 'Invented table'): ConnectImport
    {
        return $this->carried($source, fn (): ConnectImport => app(Imports::class)->readBy($import, $this->owner, $name, (string) $import->kind, Shape::of([...$import->found['proposal'], ...$change]), $told, null));
    }

    /** Takes it with every point that is asked confirmed. */
    private function takeFile(ConnectSource $source, ConnectImport $import, ?string $because = 'The bank confirmed it.'): ConnectImport
    {
        return $this->carried($source, fn (): ConnectImport => app(Imports::class)->take($import, $this->owner, (string) $import->looked_digest, array_column($import->found['findings'], 'code'), $because));
    }

    private function undoFile(ConnectSource $source, ConnectImport $import): ConnectImport
    {
        return $this->carried($source, fn (): ConnectImport => app(Imports::class)->undo($import, $this->owner, 'It was the wrong file.'));
    }

    /** @param  callable(): ConnectImport  $ask */
    private function carried(ConnectSource $source, callable $ask): ConnectImport
    {
        return $this->inCompany($this->wholeOf($source), $this->owner, static function () use ($source, $ask): ConnectImport {
            Exceptions::fake()->throwOnReport();
            $import = $ask();
            app(Takes::class)->carryOn((int) $source->legal_entity_id, (int) $import->id);

            return $import->refresh();
        });
    }

    private function wholeOf(ConnectSource $source): LegalEntity
    {
        return collect([$this->ours, $this->ownBooks, $this->theirs])->firstOrFail(static fn (LegalEntity $one): bool => (int) $one->id === (int) $source->legal_entity_id);
    }

    /** @return list<string> */
    private static function codes(ConnectImport $import): array
    {
        return array_column($import->found['findings'] ?? [], 'code');
    }

    /** @return list<object> what stands of a source, in the order of its days */
    private function standing(ConnectSource $source, string $dataset): array
    {
        return DB::table('fabric_'.$dataset)->where('legal_entity_id', $source->legal_entity_id)->where('connect_source_id', $source->id)->whereNull('gone_at')->orderBy('on_day')->orderBy('id')->get()->all();
    }

    /**
     * A statement in the letters of an invented bank.
     *
     * @param  list<array{0: string, 1: string, 2: string}>  $entries  day, amount with its sign, number of the bank
     */
    private static function mt940(string $from, string $opening, string $to, string $closing, array $entries, string $account = '0100200300', string $currency = 'KWD', string $number = '1'): string
    {
        $day = static fn (string $on): string => substr(str_replace('-', '', $on), 2);
        $amount = static fn (string $one): string => str_replace('.', ',', ltrim($one, '-'));
        $side = static fn (string $one): string => str_starts_with($one, '-') ? 'D' : 'C';
        $lines = [':20:INVENTED', ":25:{$account}", ":28C:{$number}/1", ':60F:'.$side($opening).$day($from).$currency.$amount($opening)];

        foreach ($entries as [$on, $moved, $reference]) {
            $lines[] = ':61:'.$day($on).substr($day($on), 2).$side($moved).$amount($moved).'NTRF'.($reference === '' ? 'NONREF' : $reference.'//'.$reference);
            $lines[] = ':86:Invented payment '.$reference;
        }

        return implode("\r\n", [...$lines, ':62F:'.$side($closing).$day($to).$currency.$amount($closing), '-'])."\r\n";
    }
}
