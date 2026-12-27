<?php

declare(strict_types=1);

namespace App\Domain\Connect\Manifest;

use App\Domain\Connect\Contracts\Refused;
use InvalidArgumentException;

/**
 * A connector as data, read once. Only one that {@see ManifestCheck} finds nothing against becomes a manifest, so
 * whoever holds one need not ask again.
 */
final readonly class Manifest
{
    /** Written for `gives.token` where the right does not stand in the answer: what the answer sets goes back as it came. */
    public const COOKIES = 'cookies';

    /**
     * @param  array{en: string, ar: string}  $names
     * @param  list<string>  $hosts
     * @param  array<string, array<string, mixed>>  $settings  by key
     * @param  array<string, mixed>  $auth
     * @param  array<string, mixed>  $limits
     * @param  array<string, mixed>  $errors
     * @param  array<string, Reads>  $datasets
     * @param  array<string, Asked>  $asks  every question it names, by the key a call carries
     * @param  array<string, mixed>  $told  as it was written
     */
    private function __construct(
        public string $key,
        public int $version,
        public array $names,
        public string $area,
        public array $hosts,
        public array $settings,
        public array $auth,
        public array $limits,
        public array $errors,
        public array $datasets,
        public array $asks,
        public array $told,
    ) {}

    /** @param  array<string, mixed>  $told */
    public static function of(array $told): self
    {
        $problems = ManifestCheck::problems($told);

        if ($problems !== []) {
            throw new InvalidArgumentException('The manifest '.(is_string($told['key'] ?? null) ? $told['key'] : '?').' is not one: '.$problems[0]['at'].' '.$problems[0]['why'].'.');
        }

        $datasets = array_combine(array_keys($told['datasets']), array_map(Reads::read(...), array_keys($told['datasets']), array_values($told['datasets'])));

        return new self(
            $told['key'], $told['version'], $told['names'], $told['area'], array_values($told['hosts']),
            array_column($told['settings'] ?? [], null, 'key'), $told['auth'], (array) ($told['limits'] ?? []), (array) ($told['errors'] ?? []),
            $datasets, self::asksOf($told, $datasets), $told,
        );
    }

    /**
     * @param  array<string, mixed>  $told
     * @param  array<string, Reads>  $datasets
     * @return array<string, Asked>
     */
    private static function asksOf(array $told, array $datasets): array
    {
        $asks = ['probe' => Asked::read('probe', $told['probe'], $told['probe'])];

        if (isset($told['auth']['granted'])) {
            $asks['granted'] = Asked::read('granted', $told['auth']['granted'], $told['auth']['granted']);
        }

        if (isset($told['sources']['list'])) {
            $asks['sources'] = Asked::read('sources', $told['sources']['list']['ask'], $told['sources']['list']);
        }

        foreach ($datasets as $key => $reads) {
            $asks[$key] = $reads->ask;

            if ($reads->one !== null) {
                $asks["{$key}.one"] = $reads->one;
            }

            foreach ($reads->then as $name => $one) {
                $asks["{$key}.{$name}"] = $one['ask'];
            }

            foreach ($reads->beside as $name => $one) {
                $asks["{$key}.{$name}"] = $one['ask'];
            }

            foreach ($reads->parts as $part) {
                $asks[$part->ask->of] = $part->ask;
            }

            if ($reads->made !== null) {
                $asks[$reads->made->asks->of] = $reads->made->asks;
                $asks[$reads->made->waits->of] = $reads->made->waits;
            }

            foreach ((array) ($told['datasets'][$key]['report']['asks'] ?? []) as $name => $one) {
                $asks["{$key}.{$name}"] = Asked::read("{$key}.{$name}", (array) $one, (array) $one);
            }
        }

        return $asks;
    }

    public function ask(string $of): Asked
    {
        return $this->asks[$of] ?? throw new Refused(Refused::NOT_ASKED, 'question_not_named');
    }

    /**
     * Whether an answer proves which account a source is: its number stands in the answer, or in the path that was asked,
     * where another right is refused. Else the number is only what a person typed, and any right at all answers under it.
     * In a list, a name that is one of its kind only under a setting (`under`) stands for something else under another.
     */
    public function tellsWhoseItIs(): bool
    {
        $sources = $this->told['sources'];
        $key = ($sources['one'] ?? $sources['list'])['key'];

        return isset($sources['list']['under']) ? false : is_string($key) || (isset($key['setting']) && isset($sources['one']) && str_contains((string) $this->told['probe']['path'], '{'.$key['setting'].'}'));
    }

    public function dataset(string $key): Reads
    {
        return $this->datasets[$key] ?? throw new Refused(Refused::NOT_ASKED, 'dataset_not_named');
    }

    /**
     * The hosts of one account.
     *
     * @param  array<string, string>  $settings
     * @return array<string, string> the name as it is asked, by how the manifest writes it
     */
    public function hostsFor(array $settings): array
    {
        $hosts = [];

        foreach ($this->hosts as $written) {
            $own = self::ownHost($written);
            $region = self::regionOf($written);
            $hosts[$written] = match (true) {
                $own !== null => strtolower($settings[$own] ?? ''),
                // Only a name the manifest itself holds.
                $region !== null => in_array($settings[$region] ?? null, (array) ($this->settings[$region]['one_of'] ?? []), true) ? $settings[$region] : throw new Refused(Refused::NOT_ASKED, 'setting_unfit'),
                default => Blanks::host($written, $settings),
            };
        }

        return $hosts;
    }

    /** The setting that holds a whole name of a system somebody runs for themselves, or null. */
    public static function ownHost(string $written): ?string
    {
        return preg_match('/^\{own:([a-z][a-z0-9_]*)\}$/D', $written, $met) === 1 ? $met[1] : null;
    }

    /** The setting that chooses one of the whole names the manifest holds, or null. */
    public static function regionOf(string $written): ?string
    {
        return preg_match('/^\{([a-z][a-z0-9_]*)\}$/D', $written, $met) === 1 ? $met[1] : null;
    }

    /** @return list<string> the secrets a person gives */
    public function secrets(): array
    {
        return array_values(array_column((array) ($this->auth['secrets'] ?? []), 'key'));
    }

    /** What it is made of, in one number: another one is another manifest. */
    public function digest(): string
    {
        return hash('sha256', (string) json_encode($this->told, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function whyRetired(): ?string
    {
        $retired = $this->told['retired'] ?? null;

        return $retired === null ? null : (string) (is_array($retired) ? $retired['en'] : $retired);
    }

    /** The connector whose accounts tell the same, where this one is retired and there is one. */
    public function leadsTo(): ?string
    {
        return $this->told['retired']['to'] ?? null;
    }

    /**
     * Whether the key of a source is that of one thing at the provider whoever asks. Null is not said, and then nobody
     * may take two of them for one or for two without a person.
     */
    public function isOneEverywhere(): ?bool
    {
        return $this->told['sources']['is_one_everywhere'] ?? null;
    }

    /**
     * What it says of the cost of one question: words, and the price of it where the connector knows it.
     *
     * @return array{en: string, ar: string, each?: array{amount: string, currency: string}}|null null where asking is free
     */
    public function costsOf(string $question): ?array
    {
        return $this->told['datasets'][explode('.', $question)[0]]['costs'] ?? $this->told['costs'] ?? null;
    }

    /** @return array{en: string, ar: string, each?: array{amount: string, currency: string}}|null what costs anything at all of it */
    public function costs(): ?array
    {
        return $this->told['costs'] ?? array_find(array_column($this->told['datasets'], 'costs'), static fn (mixed $one): bool => $one !== null);
    }
}
