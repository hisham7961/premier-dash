<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Written;

use App\Domain\Enterprise\Center\NamedCompanies;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;

/** What the views of what a company hangs on and of how things are done there have in common. */
trait ViewOfKeeping
{
    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_keep.'.$what, $with);
    }

    private static function told(string $what): Said
    {
        return self::say('as_told', ['what' => $what]);
    }

    /** @return array<int, LegalEntity> in the order they were asked for */
    private static function companies(Ask $ask): array
    {
        return NamedCompanies::of($ask->companies)->keyBy('id')->all();
    }

    private static function whose(LegalEntity $company): Said
    {
        return self::say('as_told', ['what' => ['en' => $company->displayName('en'), 'ar' => $company->displayName('ar')]]);
    }

    private static function column(string $key, string $type = Column::WORDS, bool $isMain = false): Column
    {
        return new Column($key, self::say('columns.'.$key), $type, $isMain);
    }

    /**
     * @param  list<?Column>  $columns
     * @param  list<array{key: string, cells: array<string, mixed>, link: ?string, tone: ?string}>  $rows
     */
    private static function table(Ask $ask, string $key, array $columns, array $rows, ?Said $says = null): ?Table
    {
        $all = count($rows);

        return $all === 0 ? null : new Table($key, self::say('blocks.'.$key), array_values(array_filter($columns)), array_slice($rows, ($ask->page - 1) * $ask->size, $ask->size), $ask->page, max(1, (int) ceil($all / $ask->size)), $all, says: $says);
    }

    /**
     * @param  array<string, mixed>  $cells
     * @return array{key: string, cells: array<string, mixed>, link: ?string, tone: ?string}
     */
    private static function row(string $key, array $cells, ?string $link = null, ?string $tone = null): array
    {
        return ['key' => $key, 'cells' => $cells, 'link' => $link, 'tone' => $tone];
    }

    /** A page of one company, opened for that company. */
    private static function page(string $path, int $company): string
    {
        return '/enterprise/'.$path.(str_contains($path, '?') ? '&' : '?').'entity='.$company;
    }

    /** @param  array<string, string>  $pages  by the key of their words */
    private static function leads(array $pages): Leads
    {
        return new Leads('leads', self::say('blocks.leads'), array_map(static fn (string $key, string $link): array => ['key' => $key, 'title' => self::say('leads.'.$key), 'says' => self::say('leads.'.$key.'_says'), 'link' => $link], array_keys($pages), array_values($pages)));
    }
}
