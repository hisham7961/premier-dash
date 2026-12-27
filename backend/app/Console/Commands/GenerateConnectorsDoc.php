<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesDownADocument;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ShippedManifests;
use App\Domain\Connect\Registry\Connectors;
use App\Models\ConnectAccount;
use Illuminate\Console\Command;

/**
 * What each connector tells, what it asks for and how far it is proven, out of the manifests the reading goes by.
 *
 * Only what stands between the marks is written. The sentences around them are kept by hand. What an account of an
 * installation has shown is no part of it: the document speaks of what is shipped.
 */
final class GenerateConnectorsDoc extends Command
{
    use WritesDownADocument;

    private const WHERE = 'docs/v7/CONNECTORS.md';

    protected $signature = 'premier:connectors-doc {--output=} {--check : Say whether the document is up to date, and write nothing}';

    protected $description = 'Write what each connector tells, what it asks for, how far back it reads and how far it is proven';

    public function handle(ShippedManifests $shipped, Connectors $connectors): int
    {
        $text = (string) file_get_contents(base_path('../'.self::WHERE));
        $built = array_map(Manifest::of(...), $shipped->all());
        usort($built, static fn (Manifest $one, Manifest $other): int => [$one->area, $one->names['en']] <=> [$other->area, $other->names['en']]);
        $known = array_diff_key($connectors->known(), array_column($built, null, 'key'));
        uasort($known, static fn (array $one, array $other): int => [$one['area'], $one['names']['en']] <=> [$other['area'], $other['names']['en']]);

        foreach (['all of them' => self::inOneTable($connectors, $built), 'not built' => self::notBuilt($known), 'one by one' => self::oneByOne($built)] as $part => $rows) {
            $text = (string) preg_replace_callback(
                "/(<!-- {$part}, written by [^>]+ -->\n).*?(<!-- end -->)/s",
                static fn (array $mark): string => $mark[1]."\n".implode("\n", $rows)."\n\n".$mark[2],
                $text, 1, $found,
            );

            if ($found !== 1) {
                $this->error(self::WHERE." has no place marked for \"{$part}\".");

                return self::FAILURE;
            }
        }

        return $this->writtenDown(self::WHERE, $text);
    }

    /** @param  list<Manifest>  $built  @return list<string> */
    private static function inOneTable(Connectors $connectors, array $built): array
    {
        $rows = ['| Connector | Area | Proven by | What it tells | Interface, and when its documentation was read |', '|---|---|---|---|---|'];

        foreach ($built as $manifest) {
            $answers = $connectors->triedOn(null, ConnectAccount::SHIPPED, $manifest)['answers'] ?? null;
            $rows[] = sprintf(
                '| %s (`%s`) | %s | %s | %s | %s, %s |', $manifest->names['en'], $manifest->key, self::area($manifest->area),
                match (true) {
                    $manifest->whyRetired() !== null => 'no longer used',
                    $answers !== null => "{$answers} invented answers",
                    default => 'nothing yet',
                },
                implode(', ', array_map(static fn (string $dataset): string => "`{$dataset}`", array_keys($manifest->datasets))),
                (string) ($manifest->told['api']['version'] ?? 'no version'), (string) ($manifest->told['api']['read_on'] ?? ''),
            );
        }

        return $rows;
    }

    /** @param  array<string, array{names: array{en: string, ar: string}, area: string, why?: array{en: string, ar: string}, blocked?: array{en: string, ar: string}, by_file?: list<string>}>  $known  @return list<string> */
    private static function notBuilt(array $known): array
    {
        $rows = ['| Provider | Area | Where it stands | What comes in as a file until then | Why |', '|---|---|---|---|---|'];

        foreach ($known as $one) {
            $rows[] = sprintf(
                '| %s | %s | %s | %s | %s |', $one['names']['en'], self::area($one['area']),
                isset($one['blocked']) ? 'waits for somebody outside' : 'known, not built yet',
                implode(', ', array_map(static fn (string $dataset): string => "`{$dataset}`", $one['by_file'] ?? [])) ?: 'nothing',
                str_replace(['|', "\n"], ['\\|', ' '], ($one['blocked'] ?? $one['why'] ?? ['en' => ''])['en']),
            );
        }

        return $rows;
    }

    /** @param  list<Manifest>  $built  @return list<string> */
    private static function oneByOne(array $built): array
    {
        $lines = [];

        foreach ($built as $manifest) {
            $auth = $manifest->auth;
            array_push($lines, ...($lines === [] ? [] : ['']), ...["### {$manifest->names['en']} (`{$manifest->key}`)", '']);

            foreach (array_filter([
                $manifest->whyRetired(),
                isset($auth['how']['en']) ? "**To connect it.** {$auth['how']['en']}" : null,
                self::asked($manifest),
                '**What it may read.** '.self::rights($auth),
                isset($auth['wide']) ? '**Its key can do more than read.** '.self::said($auth['wide']).' This platform has no way to use that: it asks what the manifest names and nothing else.' : null,
                '**Where it asks.** '.implode(', ', array_map(static fn (string $host): string => "`{$host}`", $manifest->hosts)).'. '.self::pace($manifest->limits),
                isset($manifest->told['messages']) ? '**It can send word** that something changed. A message is only a hint: what changed is asked for afterwards.' : null,
                $manifest->costs() === null ? null : '**Asking may cost money.** Nothing is asked before a budget for this account was released.',
            ]) as $said) {
                array_push($lines, $said, '');
            }

            array_push($lines, '| It tells | How far back | How it learns what changed | Usually |', '|---|---|---|---|');

            foreach ($manifest->datasets as $dataset => $reads) {
                $told = (array) $manifest->told['datasets'][$dataset];
                $lines[] = sprintf(
                    '| %s (`%s`) | %s | %s | %s |', __('enterprise_facts.datasets.'.$dataset, [], 'en'), $dataset,
                    isset($told['days']['back']) ? "{$told['days']['back']} days" : 'what stands now',
                    self::changes($told), self::often($told),
                );
            }

            $gaps = array_values((array) ($manifest->told['gaps']['en'] ?? []));

            if ($gaps !== []) {
                array_push($lines, '', '**What it does not tell.**', '', ...array_map(static fn (string $gap): string => "- {$gap}", $gaps));
            }

            $pages = array_values(array_unique(array_filter((array) ($manifest->told['api']['documents'] ?? []), is_string(...))));

            if ($pages !== []) {
                array_push($lines, '', '**Read for it:** '.implode(', ', array_map(static fn (string $page): string => "<{$page}>", $pages)).'.');
            }
        }

        return $lines;
    }

    /** @param  array<string, mixed>  $auth */
    private static function rights(array $auth): string
    {
        $these = static fn (string $which): string => implode(', ', array_map(static fn (mixed $one): string => '`'.(is_scalar($one) ? (string) $one : (string) json_encode($one)).'`', (array) ($auth[$which] ?? [])));

        return ($these('reads') === '' ? 'The provider names no rights.' : $these('reads').'.')
            .($these('refuses') === '' ? '' : ' A key that holds one of these is refused: '.$these('refuses').'.');
    }

    /** What a person types beside the key. */
    private static function asked(Manifest $manifest): ?string
    {
        $these = array_map(static fn (array $one): string => $one['names']['en'], [...array_values($manifest->settings), ...array_values((array) ($manifest->auth['secrets'] ?? []))]);

        return $these === [] ? null : '**It asks a person for:** '.implode(', ', $these).'.';
    }

    /** @param  array<string, mixed>  $limits */
    private static function pace(array $limits): string
    {
        $every = (int) ($limits['every_ms'] ?? 0);
        $aDay = (int) ($limits['a_day'] ?? 0);

        return ($every > 0 ? 'At most one question every '.($every % 1000 === 0 ? ($every / 1000).' s' : "{$every} ms") : 'No pace of its own')
            .($aDay > 0 ? " and {$aDay} a day." : '.');
    }

    /** @param  array<string, mixed>  $told */
    private static function changes(array $told): string
    {
        $by = (array) ($told['by'] ?? []);
        $overlap = (int) ($by['overlap_days'] ?? 0);

        return match ($by['kind'] ?? 'none') {
            'changed' => 'what changed since the last time',
            'day' => 'day by day'.($overlap > 0 ? ", and the last {$overlap} days again" : ''),
            'numbers' => 'by the numbers other sources told',
            'none' => 'all of it each time',
            default => 'as it says: '.(string) $by['kind'],
        };
    }

    /** @param  array<string, mixed>  $told */
    private static function often(array $told): string
    {
        $minutes = (int) ($told['every_minutes']['usual'] ?? 0);

        return match (true) {
            $minutes === 0 => 'when asked',
            $minutes % 1440 === 0 => $minutes === 1440 ? 'once a day' : 'every '.($minutes / 1440).' days',
            $minutes % 60 === 0 => $minutes === 60 ? 'every hour' : 'every '.($minutes / 60).' hours',
            default => "every {$minutes} minutes",
        };
    }

    private static function said(mixed $words): string
    {
        return is_array($words) ? (string) ($words['en'] ?? '') : (string) $words;
    }

    private static function area(string $area): string
    {
        return ucfirst(str_replace('_', ' ', $area));
    }
}
