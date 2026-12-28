<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Manifest\Place;
use App\Domain\Connect\Ports\DocumentPage;
use App\Domain\Connect\Ports\ProposesFromPages;
use App\Domain\Fabric\Datasets\Datasets;

/**
 * What public pages of documentation say of an interface, by plain rules: a question is what is written as one, a
 * server what a question or a line about the address of the interface names, a field what stands in an example of an
 * answer. Each line keeps the words it rests on and the address they stand at.
 *
 * The text is material. A page that tells its reader to do something is read like any other: there is nothing here
 * that could do it. What the rules do not find is told as open, and a model may be asked for it where one is allowed;
 * what it hands back counts only as far as the page says it.
 */
final readonly class FromPages
{
    private const A_QUESTION = '~(?<![A-Za-z])(GET|POST|PUT|PATCH|DELETE)\s+(https://[A-Za-z0-9.-]+)?(/[A-Za-z0-9._{}:<>/$-]*)(\?[^\s"\'`]*)?~';

    private const ABOUT_THE_ADDRESS = '~\b(?:base\s*ur[li]|api\s+(?:ur[li]|endpoint|host|address|server)|endpoint\s+ur[li]|production\s+(?:ur[li]|server|host))\b~i';

    private const MOST_TEXT = 1_000_000;

    /** Where a model may propose something. A setting, a cost and what messages do are written by a person. */
    private const MAY_PROPOSE = '/^(?:hosts|auth|limits|datasets\.[a-z_]{2,40}\.(?:ask|pages|rows|by|map\.[a-z_]{1,40}))$/D';

    /** @param  list<DocumentPage>  $pages */
    public static function read(array $pages): Described
    {
        $out = new Described;
        [$questions, $changing] = [[], []];

        foreach ($pages as $page) {
            if ($page->text === null) {
                continue;
            }

            $out->title ??= $page->title;
            // Cut between two letters, and what stands behind the cut is told as not looked at.
            strlen($page->text) <= self::MOST_TEXT || $out->without('too_much');
            $lines = preg_split('/\R/u', mb_scrub(mb_strcut($page->text, 0, self::MOST_TEXT, 'UTF-8'), 'UTF-8'));
            $lines === false && $out->without('not_read');
            $current = null;
            $about = [];

            foreach ($lines ?: [] as $line) {
                $line = trim($line);

                if ($line === '') {
                    continue;
                }

                self::sayings($line, $page->address, $out);

                if (preg_match_all(self::A_QUESTION, $line, $found, PREG_SET_ORDER) > 0) {
                    foreach ($found as $one) {
                        $its = self::question($one, $line, $page->address, $out);
                        $its === null || $questions[$current = $its['method'].' '.$its['path']] ??= $its;
                    }
                }

                $current === null || $about[$current] = ($about[$current] ?? '').$line."\n";
            }

            foreach ($about as $of => $said) {
                if (isset($changing[$of])) {
                    continue;
                }

                // The line itself and what follows it at once: further down the page speaks of something else.
                if ($questions[$of]['method'] === 'POST' && ! Question::mayRead($questions[$of]['path'], mb_substr($said, 0, 400))) {
                    $out->without('changes_something');
                    $changing[$of] = true;

                    continue;
                }

                self::answered($questions[$of], $said);
            }
        }

        foreach (array_diff_key($questions, $changing) as $one) {
            if ($one['host'] !== null) {
                self::host($one['host'], '', $one['says'], $one['source'], $out);

                if (! ManifestCheck::isAName($one['host'])) {
                    continue;
                }
            }

            $out->questions[] = new Question($one['method'], $one['path'], $one['path'], $one['source'], $one['says'], $one['takes'], [], $one['rows'], $one['fields'], $one['around'], array_keys($out->rights), $one['host']);
        }

        return $out;
    }

    /** What a line says beside a question: an address, a way to sign in, a right, a pace. */
    private static function sayings(string $line, string $address, Described $out): void
    {
        $said = mb_substr($line, 0, 300);

        if (preg_match(self::ABOUT_THE_ADDRESS, $line) === 1 && preg_match('~https://([A-Za-z0-9.-]+)((?:/[A-Za-z0-9._-]+)*)~', $line, $found) === 1) {
            self::host($found[1], $found[2], $said, $address, $out);
        }

        $key = [['key' => 'token', 'names' => ['en' => 'Reading key', 'ar' => 'مفتاح القراءة']]];
        $auth = match (true) {
            preg_match('/\bAuthorization\s*:\s*["\']?Bearer\b/i', $line) === 1 => ['kind' => 'bearer', 'secrets' => $key],
            preg_match('/\bAuthorization\s*:\s*["\']?Basic\b/i', $line) === 1 => ['kind' => 'basic', 'secrets' => [['key' => 'user', 'names' => ['en' => 'User name', 'ar' => 'اسم المستخدم']], ['key' => 'pass', 'names' => ['en' => 'Password of the interface', 'ar' => 'كلمة مرور الواجهة']]]],
            preg_match('/(?<![A-Za-z-])((?:X-)?[A-Za-z][A-Za-z-]{0,40}(?:Api-?Key|Access-?Token|Auth-?Token|-Token|-Key))\s*:/i', $line, $found) === 1 => ['kind' => 'header', 'name' => $found[1], 'secrets' => $key],
            default => null,
        };

        if ($auth !== null && ! array_any($out->signsIn, static fn (array $one): bool => $one['auth'] === $auth)) {
            $out->signsIn[] = ['auth' => $auth, 'says' => LooksLikeAKey::inText($line) ? null : $said, 'source' => $address];
        }

        if (preg_match('/\b(?:scopes?|permissions?)\b/i', $line) === 1 && preg_match_all('/(?<![A-Za-z0-9_:.])(?:read[_:.][a-z_]{2,40}|[a-z_]{2,40}[:.]read(?:only)?|[a-z_]{2,40}_read(?:only)?)(?![A-Za-z0-9_:])/', $line, $found) > 0) {
            foreach ($found[0] as $right) {
                $out->rights[rtrim($right, '.:')] ??= $address;
            }
        }

        if ($out->pace === null && preg_match('~\b(\d{1,6})\s+(?:api\s+)?(?:requests?|calls?)\s*(?:per|/|a|each|every)\s*(second|minute|hour)\b~i', $line, $found) === 1 && (int) $found[1] > 0) {
            $out->pace = ['ms' => (int) ceil(['second' => 1_000, 'minute' => 60_000, 'hour' => 3_600_000][strtolower($found[2])] / (int) $found[1]), 'says' => $said, 'source' => $address];
        }
    }

    private static function host(string $host, string $base, string $says, string $address, Described $out): void
    {
        $host = strtolower(rtrim($host, '.'));

        if (! ManifestCheck::isAName($host)) {
            $out->without('host_not_public');

            return;
        }

        array_any($out->hosts, static fn (array $one): bool => $one['host'] === $host) || $out->hosts[] = ['host' => $host, 'base' => rtrim($base, '/'), 'says' => $says, 'source' => $address];
    }

    /** @param  array<int, string>  $found  @return array<string, mixed>|null */
    private static function question(array $found, string $line, string $address, Described $out): ?array
    {
        [, $method, $server, $path] = $found;
        // A part to fill in is written in several ways: `:id`, `<id>`, `{id}`.
        $path = rtrim((string) preg_replace(['~:([A-Za-z_]\w*)~', '~<([A-Za-z_]\w*)>~'], '{$1}', $path), '/.');

        if ($path === '' || preg_match('~^/[A-Za-z0-9._{}/$-]*$~D', $path) !== 1 || str_contains($path, '..')) {
            $out->without('not_read');

            return null;
        }

        if (! in_array($method, ['GET', 'POST'], true) || ManifestCheck::isADeed($path)) {
            $out->without($method === 'GET' ? 'says_it_changes' : 'changes_something');

            return null;
        }

        $host = $server === '' ? null : strtolower(rtrim(substr($server, 8), '.'));

        $takes = [];
        parse_str(ltrim($found[4] ?? '', '?'), $asked);

        foreach ($asked as $name => $value) {
            $takes[(string) $name] = ['required' => false, 'kind' => is_string($value) ? Leaves::kindOf($value) : null, 'example' => is_string($value) ? $value : null, 'words' => []];
        }

        return ['method' => $method, 'path' => $path, 'says' => mb_substr($line, 0, 300), 'source' => $address, 'takes' => $takes, 'rows' => null, 'fields' => [], 'around' => [], 'host' => $host];
    }

    /** What stands under a question until the next one: what it takes, and an example of its answer. @param array<string, mixed> $question */
    private static function answered(array &$question, string $said): void
    {
        // The names pages and days go by, where the text names them as a word of their own.
        foreach (['limit', 'per_page', 'page_size', 'page', 'offset', 'cursor', 'page_token', 'updated_since', 'updated_at_min', 'modified_since', 'since', 'start_date', 'end_date', 'from', 'to'] as $name) {
            if (! isset($question['takes'][$name]) && preg_match('/^[`"\'*\s-]*'.$name.'[`"\']?(?:\s|:|$)/mi', $said) === 1) {
                $question['takes'][$name] = ['required' => false, 'kind' => null, 'example' => null, 'words' => []];
            }
        }

        foreach (self::examples($said) as [$answer, $its]) {
            $rows = Leaves::rowsIn($answer);

            if ($rows === null) {
                continue;
            }

            $list = $rows === '' ? $answer : (Place::read($rows)->in($answer)[1] ?? []);
            $beside = is_array($answer) && ! array_is_list($answer) ? array_filter($answer, static fn (mixed $one): bool => ! is_array($one) || ! array_is_list($one)) : [];
            $source = $question['source'];
            [$question['rows'], $question['fields'], $question['around']] = [$rows, array_map(static fn (Leaf $one): Leaf => new Leaf($one->place, $one->kind, $one->example, $one->words, $source, self::passageOf($one, $its)), Leaves::of(is_array($list) ? array_values($list) : [])), array_map(static fn (Leaf $one): string => $one->kind, Leaves::of([$beside]))];

            return;
        }
    }

    /** What is JSON in a text, read and as it stands there. @return list<array{0: mixed, 1: string}> */
    private static function examples(string $text): array
    {
        $found = [];

        for ($at = 0, $tries = 0; $tries < 20 && preg_match('/[{\[]\s*(?:["{\[])/', $text, $begins, PREG_OFFSET_CAPTURE, $at) === 1; $tries++) {
            [$from, $depth, $isText, $end] = [$begins[0][1], 0, false, null];

            for ($nth = $from, $most = min(strlen($text), $from + 200_000); $nth < $most; $nth++) {
                $sign = $text[$nth];

                if ($isText) {
                    $sign === '\\' ? $nth++ : ($sign === '"' && $isText = false);
                } elseif ($sign === '"') {
                    $isText = true;
                } elseif ($sign === '{' || $sign === '[') {
                    $depth++;
                } elseif (($sign === '}' || $sign === ']') && --$depth === 0) {
                    $end = $nth + 1;

                    break;
                }
            }

            if ($end === null) {
                $at = $from + 1;

                continue;
            }

            $its = substr($text, $from, $end - $from);

            try {
                LooksLikeAKey::inText($its) || $found[] = [Steps::json($its), $its];
                $at = $end;
            } catch (NotBuilt) {
                $at = $from + 1;
            }
        }

        return $found;
    }

    /** The words of an example in which a place stands. */
    private static function passageOf(Leaf $leaf, string $example): ?string
    {
        $at = strpos($example, '"'.$leaf->name().'"');

        return $at === false ? null : trim(self::plain(mb_strcut($example, $at, 120, 'UTF-8')));
    }

    /**
     * What a model proposed, held against the pages it was given. A line stays only if its words stand on the page it
     * names, if what it says is in those words, and if the contract has nothing against it.
     *
     * @param  list<DocumentPage>  $pages
     * @param  array<string, mixed>  $told  the description as it stands
     * @return array{lines: list<array<string, mixed>>, thrown: int, was_asked: bool}
     */
    public static function proposed(?ProposesFromPages $model, int $company, array $pages, array $told): array
    {
        $read = array_values(array_filter($pages, static fn (DocumentPage $one): bool => $one->text !== null));
        $proposed = $model === null || $read === [] ? null : $model->propose($company, $read, ['hosts', 'auth', 'limits', 'datasets.<dataset>.ask', 'datasets.<dataset>.pages', 'datasets.<dataset>.rows', 'datasets.<dataset>.by', 'datasets.<dataset>.map.<field>']);

        if ($proposed === null) {
            return ['lines' => [], 'thrown' => 0, 'was_asked' => false];
        }

        $texts = array_column(array_map(static fn (DocumentPage $one): array => [$one->address, self::plain((string) $one->text)], $read), 1, 0);
        [$lines, $thrown] = [[], 0];

        foreach (array_slice($proposed, 0, 400) as $one) {
            $at = is_string($one['at'] ?? null) ? $one['at'] : '';

            // That a question changes nothing is the word of a person, and no proposal brings it along.
            if (str_ends_with($at, '.ask') && is_array($one['value'] ?? null)) {
                unset($one['value']['reading']);
            }

            $says = is_string($one['passage'] ?? null) ? self::plain($one['passage']) : '';
            $stands = mb_strlen($says) >= 4 && isset($texts[$one['address'] ?? '']) && str_contains($texts[$one['address']], $says);

            if (! $stands || preg_match(self::MAY_PROPOSE, $at) !== 1 || ! self::isSaidBy($at, $one['value'] ?? null, $says) || LooksLikeAKey::in([$at => $one['value'] ?? null, 'text' => $says]) !== null || ! self::holds($told, $at, $one['value'] ?? null)) {
                $thrown++;

                continue;
            }

            [, $dataset, , $field] = [...explode('.', $at), null, null, null, null];
            $line = Lines::line($at, $one['value'], 'told_there', Lines::GUESSED, 'model', $one['passage'], $one['address'], $field === null ? null : (Datasets::all()[$dataset]->fields[$field]->type ?? 'key'));
            // Nothing of a model stands in a description before somebody looked at it.
            $lines[] = ['needs' => true, 'state' => Lines::WAITING] + $line;
        }

        return ['lines' => $lines, 'thrown' => $thrown, 'was_asked' => true];
    }

    /** Whether the words carry what is made of them: the server, the path, the name of a field, the right. */
    private static function isSaidBy(string $at, mixed $value, string $says): bool
    {
        $words = match (true) {
            $at === 'hosts' => is_array($value) ? $value : [null],
            $at === 'auth' => is_array($value) ? [...array_filter([$value['name'] ?? null, $value['ask']['path'] ?? null, $value['ask']['host'] ?? null, $value['consent']['address'] ?? null]), ...(array) ($value['reads'] ?? []), ...(($value['kind'] ?? null) === 'bearer' ? ['bearer'] : []), ...(($value['kind'] ?? null) === 'basic' ? ['basic'] : [])] : [null],
            str_ends_with($at, '.ask') => is_array($value) ? [$value['path'] ?? null, ...array_keys((array) ($value['query'] ?? []))] : [null],
            str_ends_with($at, '.pages') => is_array($value) ? array_filter([$value['param'] ?? null, isset($value['next']) ? self::last($value['next']) : null]) : [null],
            str_contains($at, '.map.') => array_map(self::last(...), array_filter([is_array($value) ? ($value[0] ?? null) : $value])),
            str_ends_with($at, '.rows') => $value === '' ? [] : [self::last($value)],
            default => [],
        };

        return array_all($words, static fn (mixed $one): bool => is_scalar($one) && str_contains(mb_strtolower($says), mb_strtolower((string) $one)))
            && ($at !== 'limits' || (is_array($value) && array_diff_key($value, ['every_ms' => 1, 'a_day' => 1, 'again_after' => 1]) === [] && preg_match('/\d/', $says) === 1));
    }

    private static function last(mixed $place): ?string
    {
        return is_string($place) ? trim((string) preg_replace('/\[[^\]]*\]/', '', (string) array_last(explode('.', $place))), '"') : null;
    }

    /** @param  array<string, mixed>  $told */
    private static function holds(array $told, string $at, mixed $value): bool
    {
        $faults = static fn (array $its): array => array_filter(Steps::problems($its), static fn (array $one): bool => str_starts_with($one['at'], $at) && ! in_array($one['why'], ['missing', 'required_field', 'since_nowhere', 'end_unknown', 'moves_unseen', 'currency_nowhere', 'blank_unknown', 'words_missing', 'post_without_proof'], true));

        try {
            $its = Lines::put($told, ['at' => $at, 'value' => $value]);
            Steps::hold($its);

            return $faults($its) === [];
        } catch (NotBuilt|\TypeError|\ErrorException) {
            return false;
        }
    }

    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
