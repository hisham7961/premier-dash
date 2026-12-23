<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesDownADocument;
use App\Domain\Odoo\OdooProtocol;
use App\Domain\Odoo\ReleaseNames;
use App\Domain\Odoo\ServerIdentity;
use Illuminate\Console\Command;

/**
 * The tables by release in the document about compatibility, out of the lists the readings go by.
 *
 * Only what stands between the marks is written. The sentences around them are kept by hand.
 */
final class GenerateOdooReleasesDoc extends Command
{
    use WritesDownADocument;

    private const WHERE = 'docs/v3/ODOO_COMPATIBILITY_MATRIX.md';

    protected $signature = 'premier:odoo-releases-doc {--output=} {--check : Say whether the tables are up to date, and write nothing}';

    protected $description = 'Write which release of Odoo is read over which protocol, how that was tried, and what each release calls by another name';

    public function handle(): int
    {
        $text = (string) file_get_contents(base_path('../'.self::WHERE));

        foreach (['protocols' => self::protocols(), 'names' => self::names()] as $table => $rows) {
            $text = (string) preg_replace_callback(
                "/(<!-- {$table}, written by [^>]+ -->\n).*?(<!-- end -->)/s",
                static fn (array $mark): string => $mark[1]."\n".implode("\n", $rows)."\n\n".$mark[2],
                $text, 1, $found,
            );

            if ($found !== 1) {
                $this->error(self::WHERE." has no place marked for the table \"{$table}\".");

                return self::FAILURE;
            }
        }

        return $this->writtenDown(self::WHERE, $text);
    }

    /** @return list<string> */
    private static function protocols(): array
    {
        $real = ServerIdentity::READ_FOR_REAL;
        $rows = ['| Release | '.implode(' | ', OdooProtocol::NAMES).' |', '|---|---|---|---|'];

        foreach (ReleaseNames::RELEASES as $release) {
            $rows[] = "| {$release} | ".implode(' | ', array_map(static fn (string $protocol): string => match (true) {
                ! OdooProtocol::existsIn($protocol, $release) => 'not in it',
                ! in_array($release, ServerIdentity::VERIFIED[$protocol] ?? [], true) => 'in parts',
                [$protocol, $release] === [$real['transport'], $real['series']] => '**end to end, and with a server**',
                default => 'end to end',
            }, array_keys(OdooProtocol::NAMES))).' |';
        }

        return $rows;
    }

    /** @return list<string> */
    private static function names(): array
    {
        $rows = ['| What | Model | What it is called | What follows |', '|---|---|---|---|'];

        foreach (ReleaseNames::facts() as $fact) {
            $rows[] = sprintf(
                '| %s | `%s` | %s | %s |', $fact['what'][0], $fact['model'],
                implode('; ', array_map(self::called(...), $fact['names'])),
                implode(' ', array_filter([$fact['note'][0] ?? null, $fact['without'][0] ?? null])),
            );
        }

        return $rows;
    }

    /** @param array{names: non-empty-list<string>, from: string, to: ?string} $name */
    private static function called(array $name): string
    {
        return match (true) {
            $name['to'] === null => "from {$name['from']}",
            $name['from'] === $name['to'] => "in {$name['to']}",
            $name['from'] === ReleaseNames::RELEASES[0] => "up to {$name['to']}",
            default => "{$name['from']} to {$name['to']}",
        }.' `'.implode('`, `', $name['names']).'`';
    }
}
